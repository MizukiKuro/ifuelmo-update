"""
iFuelMo Machine Learning API (FastAPI) — Ready for Render Free Tier

Models implemented:
  1. Random Forest Regressor  -> POST /predict/consumption
  2. Isolation Forest         -> POST /detect/anomaly
  3. ARIMA (+ online market)  -> POST /predict/price-trend
"""

from __future__ import annotations

import hmac
import logging
import os
import time
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone
from typing import Any, List, Optional, Tuple

import requests
from fastapi import Depends, FastAPI, Header, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel, Field

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger("ifuelmo-ml-api")

ML_API_KEY = os.getenv("ML_API_KEY", "").strip()

app = FastAPI(
    title="iFuelMo ML API",
    version="1.0.0",
    description="Random Forest, Isolation Forest, and ARIMA endpoints for iFuelMo",
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["GET", "POST"],
    allow_headers=["*"],
)


def verify_api_key(x_api_key: Optional[str] = Header(default=None)) -> None:
    """Require X-API-Key when ML_API_KEY env var is configured."""
    if not ML_API_KEY:
        return
    if not x_api_key or not hmac.compare_digest(x_api_key.strip(), ML_API_KEY):
        raise HTTPException(status_code=401, detail="Invalid or missing X-API-Key")


# ------------------------------------------------------------
# Schemas
# ------------------------------------------------------------
class ConsumptionSample(BaseModel):
    fuel_percentage: float = Field(..., ge=0.0, le=100.0)
    distance_km: float = Field(..., ge=0.0)
    average_speed_kmh: float = Field(default=30.0, ge=0.0, le=200.0)
    stop_count: int = Field(default=0, ge=0, le=500)
    consumption_rate: float = Field(..., gt=0.0, le=1.0)
    source: Optional[str] = Field(default=None)


class ConsumptionPredictRequest(BaseModel):
    current_fuel_liters: float = Field(..., ge=0.0, le=100.0)
    tank_liters: float = Field(default=4.2, gt=0.0, le=100.0)
    current_fuel_pct: float = Field(default=50.0, ge=0.0, le=100.0)
    recent_distance_km: float = Field(default=5.0, ge=0.0)
    recent_speed_kmh: float = Field(default=30.0, ge=0.0, le=200.0)
    recent_stop_count: int = Field(default=1, ge=0, le=500)
    training_rows: List[ConsumptionSample] = Field(default_factory=list)


class SegmentReading(BaseModel):
    fuel_drop_pct: float
    distance_km: float = Field(..., ge=0.0)
    speed_kmh: float = Field(default=0.0, ge=0.0)
    consumption_pct_per_km: float = Field(default=0.0, ge=0.0)
    dt_seconds: float = Field(default=30.0, ge=1.0)


class AnomalyDetectRequest(BaseModel):
    history: List[SegmentReading] = Field(default_factory=list)
    current: SegmentReading


class PriceForecastRequest(BaseModel):
    gasoline_base_price: float = Field(default=65.0, gt=0.0)
    diesel_base_price: float = Field(default=58.0, gt=0.0)
    kerosene_base_price: float = Field(default=75.0, gt=0.0)
    local_history_prices: List[float] = Field(default_factory=list)


class MarketPricesRequest(BaseModel):
    local_averages: dict = Field(default_factory=dict)


# ------------------------------------------------------------
# Root & Health check
# ------------------------------------------------------------
@app.api_route("/", methods=["GET", "HEAD"])
def root() -> dict:
    return {
        "status": "ok",
        "service": "ifuelmo-ml-api",
        "docs": "/docs",
        "health": "/health",
        "endpoints": [
            "POST /predict/consumption",
            "POST /detect/anomaly",
            "POST /predict/price-trend",
        ],
    }


@app.api_route("/health", methods=["GET", "HEAD"])
def health() -> dict:
    return {
        "status": "ok",
        "service": "ifuelmo-ml-api",
        "timestamp_utc": datetime.now(timezone.utc).isoformat(),
    }


# ------------------------------------------------------------
# 1. Random Forest Regressor — Fuel Consumption Prediction
# ------------------------------------------------------------
@app.post("/predict/consumption", dependencies=[Depends(verify_api_key)])
def predict_consumption(req: ConsumptionPredictRequest) -> dict:
    import numpy as np

    # Keep only realistic motorcycle consumption samples (12.5 - 100 km/L, >= 50m hop with valid rate)
    rows = [
        r for r in req.training_rows
        if r.distance_km >= 0.05 and 0.010 <= r.consumption_rate <= 0.080
    ]
    sensor_rows = [r for r in rows if (r.source or "").upper() == "SENSOR"]
    train_rows = sensor_rows if len(sensor_rows) >= 10 else rows

    if len(train_rows) >= 10:
        from sklearn.ensemble import RandomForestRegressor

        X = np.asarray(
            [
                [r.fuel_percentage, r.distance_km, r.average_speed_kmh, r.stop_count]
                for r in train_rows
            ],
            dtype=float,
        )
        y = np.asarray([r.consumption_rate for r in train_rows], dtype=float)

        model = RandomForestRegressor(
            n_estimators=50,
            max_depth=8,
            min_samples_leaf=2,
            random_state=42,
            n_jobs=1,
        )
        model.fit(X, y)

        x_pred = np.array([[
            req.current_fuel_pct,
            max(req.recent_distance_km, 0.5),
            req.recent_speed_kmh,
            req.recent_stop_count,
        ]])
        rate = float(model.predict(x_pred)[0])
        mode = "random_forest"
        model_name = "Random Forest Regression"
    elif len(train_rows) > 0:
        sample_mean = float(np.mean([r.consumption_rate for r in train_rows]))
        # Blend small sample sizes with 0.025 L/km (~40 km/L) motorcycle baseline
        weight = len(train_rows) / 10.0
        rate = (weight * sample_mean) + ((1.0 - weight) * 0.025)
        mode = "blended_warmup"
        model_name = "Random Forest Regression (Warmup)"
    else:
        rate = 0.025  # ~40 km/L motorcycle baseline
        mode = "baseline_fallback"
        model_name = "Random Forest Regression (Baseline)"

    rate = float(np.clip(rate, 0.012, 0.075))
    est_range_km = round(req.current_fuel_liters / rate, 2) if req.current_fuel_liters > 0 else 0.0

    return {
        "success": True,
        "mode": mode,
        "model_name": model_name,
        "training_samples": len(train_rows),
        "sensor_samples": len(sensor_rows),
        "predicted_consumption_rate": round(rate, 5),
        "estimated_km_per_liter": round(1.0 / rate, 2),
        "current_fuel_liters": round(req.current_fuel_liters, 3),
        "estimated_range_km": est_range_km,
    }


# ------------------------------------------------------------
# 2. Isolation Forest — Unusual Fuel Reading Detection
# ------------------------------------------------------------
@app.post("/detect/anomaly", dependencies=[Depends(verify_api_key)])
def detect_anomaly(req: AnomalyDetectRequest) -> dict:
    cur = req.current

    # Immediate physical guard: large drop while stationary (leak / siphon / sensor glitch)
    if cur.distance_km < 0.02 and cur.fuel_drop_pct >= 3.0:
        return {
            "success": True,
            "mode": "physical_rule",
            "is_anomaly": True,
            "anomaly_type": "CONSUMPTION_HIGH",
            "reason": "stationary_fuel_drop",
            "anomaly_score": -1.0,
            "message": f"Fuel dropped {cur.fuel_drop_pct:.1f}% while stationary ({cur.distance_km:.3f} km).",
        }

    def to_vec(s: SegmentReading) -> List[float]:
        return [
            s.fuel_drop_pct,
            s.distance_km,
            s.speed_kmh,
            s.consumption_pct_per_km,
            s.dt_seconds,
        ]

    # Keep only valid within-trip history segments (<= 30 min gap) so multi-day gaps do not skew Isolation Forest
    valid_history = [
        s for s in req.history
        if 1.0 <= s.dt_seconds <= 1800.0 and s.distance_km > 0.0 and s.speed_kmh <= 140.0
    ]

    if len(valid_history) >= 15:
        import numpy as np
        from sklearn.ensemble import IsolationForest

        X_hist = np.array([to_vec(s) for s in valid_history], dtype=float)
        clf = IsolationForest(
            n_estimators=100,
            contamination=0.05,
            random_state=42,
        )
        clf.fit(X_hist)

        x_cur = np.array([to_vec(cur)], dtype=float)
        pred = int(clf.predict(x_cur)[0])        # -1 = anomaly, 1 = normal
        score = float(clf.decision_function(x_cur)[0])
        is_anomaly = pred == -1

        median_rate = float(np.median([s.consumption_pct_per_km for s in valid_history if s.consumption_pct_per_km > 0] or [0.0]))
        has_fuel_signal = (cur.consumption_pct_per_km > 0.0) or (cur.fuel_drop_pct >= 0.5)

        if is_anomaly and not has_fuel_signal:
            # Outlier driven purely by speed/duration variance with no fuel drop — do not raise a false fuel alert
            return {
                "success": True,
                "mode": "isolation_forest",
                "is_anomaly": False,
                "anomaly_type": None,
                "reason": "non_fuel_segment_variance",
                "anomaly_score": round(score, 4),
                "baseline_median_pct_per_km": round(median_rate, 3),
                "message": "Speed/duration varied, but fuel drop is normal.",
            }

        if cur.consumption_pct_per_km > 0 and cur.consumption_pct_per_km >= median_rate:
            atype = "CONSUMPTION_HIGH"
            direction = "higher"
        elif cur.consumption_pct_per_km <= 0 and cur.fuel_drop_pct >= 0.5:
            atype = "CONSUMPTION_HIGH"
            direction = "higher"
        else:
            atype = "CONSUMPTION_LOW"
            direction = "lower"

        msg = (
            f"Isolation Forest flagged an unusual reading ({cur.consumption_pct_per_km:.2f}%/km vs "
            f"median {median_rate:.2f}%/km, {direction} than normal)."
            if is_anomaly
            else "Reading within normal Isolation Forest bounds."
        )

        return {
            "success": True,
            "mode": "isolation_forest",
            "is_anomaly": is_anomaly,
            "anomaly_type": atype if is_anomaly else None,
            "reason": "isolation_forest_outlier" if is_anomaly else "normal",
            "anomaly_score": round(score, 4),
            "baseline_median_pct_per_km": round(median_rate, 3),
            "message": msg,
        }

    # Warmup fallback (< 15 historical segments)
    valid_rates = [s.consumption_pct_per_km for s in valid_history if s.consumption_pct_per_km > 0]
    if len(valid_rates) >= 5 and cur.consumption_pct_per_km > 0:
        import numpy as np

        avg_rate = float(np.mean(valid_rates))
        dev_pct = ((cur.consumption_pct_per_km - avg_rate) / avg_rate) * 100.0
        if abs(dev_pct) >= 30.0:
            atype = "CONSUMPTION_HIGH" if dev_pct > 0 else "CONSUMPTION_LOW"
            return {
                "success": True,
                "mode": "threshold_fallback",
                "is_anomaly": True,
                "anomaly_type": atype,
                "reason": "deviation_threshold",
                "anomaly_score": round(-abs(dev_pct) / 100.0, 4),
                "baseline_median_pct_per_km": round(avg_rate, 3),
                "message": f"Consumption deviated {abs(dev_pct):.1f}% from recent baseline ({avg_rate:.2f}%/km).",
            }

    return {
        "success": True,
        "mode": "warmup",
        "is_anomaly": False,
        "anomaly_type": None,
        "reason": "insufficient_history",
        "anomaly_score": 0.0,
        "message": "Collecting baseline segments.",
    }


# ------------------------------------------------------------
# 3. ARIMA — Fuel Price Trend Prediction (Internet Data + Local History)
# ------------------------------------------------------------
_EXTERNAL_CACHE: dict[str, Tuple[float, object, float]] = {}
_CACHE_TTL_SECONDS = 1800  # 30 minutes for successful fetches
_NEG_CACHE_TTL_SECONDS = 300  # 5 minutes for failed fetches so retries don't stall


def _cache_get(key: str) -> Tuple[bool, object]:
    item = _EXTERNAL_CACHE.get(key)
    if item and (time.time() - item[0]) < item[2]:
        return True, item[1]
    return False, None


def _cache_set(key: str, value: object, ttl: float = _CACHE_TTL_SECONDS) -> None:
    _EXTERNAL_CACHE[key] = (time.time(), value, ttl)


def fetch_yahoo_series(symbol: str, range_str: str = "3mo", interval: str = "1d") -> Optional[Any]:
    """Fetch OHLC close prices from Yahoo Finance chart endpoint (cached)."""
    cache_key = f"yahoo:{symbol}:{range_str}:{interval}"
    hit, cached = _cache_get(cache_key)
    if hit:
        return cached

    url = f"https://query1.finance.yahoo.com/v8/finance/chart/{symbol}?range={range_str}&interval={interval}"
    headers = {"User-Agent": "iFuelMo-ML/1.0"}
    try:
        res = requests.get(url, headers=headers, timeout=6)
        if res.status_code != 200:
            _cache_set(cache_key, None, _NEG_CACHE_TTL_SECONDS)
            return None
        import pandas as pd

        payload = res.json()
        result = payload["chart"]["result"][0]
        timestamps = result["timestamp"]
        closes = result["indicators"]["quote"][0]["close"]
        pairs = [
            (pd.to_datetime(ts, unit="s", utc=True).normalize(), float(c))
            for ts, c in zip(timestamps, closes)
            if c is not None
        ]
        if len(pairs) < 10:
            _cache_set(cache_key, None, _NEG_CACHE_TTL_SECONDS)
            return None
        idx, vals = zip(*pairs)
        s = pd.Series(vals, index=pd.DatetimeIndex(idx)).sort_index()
        s = s[~s.index.duplicated(keep="last")]
        _cache_set(cache_key, s, _CACHE_TTL_SECONDS)
        return s
    except Exception as exc:
        logger.warning("Failed fetching %s: %s", symbol, exc)
        _cache_set(cache_key, None, _NEG_CACHE_TTL_SECONDS)
        return None


def fetch_yahoo_weekly_close(symbol: str) -> Optional[Any]:
    """Compatibility wrapper for 1y weekly Yahoo Finance fetch."""
    return fetch_yahoo_series(symbol, range_str="1y", interval="1wk")


def forecast_series_next_steps(series: Any, steps: int = 5) -> Optional[list[float]]:
    """Fit ARIMA(p, 1, q) on log-price levels to forecast the next trading steps."""
    import warnings
    import numpy as np
    from statsmodels.tsa.arima.model import ARIMA

    clean = series.dropna().astype(float)
    clean = clean[clean > 0]
    if len(clean) < 15 or steps <= 0:
        return None

    log_vals = np.log(clean.values)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        for order in [(1, 1, 1), (1, 1, 0), (0, 1, 1)]:
            try:
                model = ARIMA(log_vals, order=order)
                fitted = model.fit()
                fc_log = fitted.forecast(steps=steps)
                fc = np.exp(fc_log)
                if np.all(np.isfinite(fc)) and np.all(fc > 0):
                    return [float(x) for x in fc]
            except Exception:
                continue
    return None


def compute_weekly_arima_pct(series: Any) -> Tuple[float, str]:
    """
    Compute expected week-over-week % change aligned with Philippines Tuesday fuel cycles.
    Groups daily trading bars into Mon-Fri MOPS-equivalent weeks, uses ARIMA(1,1,1) to
    complete unfinished weekdays, and prevents long-run ARMA mean reversion from shrinking swings.
    """
    import numpy as np

    clean = series.dropna().astype(float)
    clean = clean[clean > 0].sort_index()
    if len(clean) < 10:
        return 0.0, "insufficient"

    manila_wd = datetime.now(timezone(timedelta(hours=8))).weekday()  # Mon=0, Tue=1..Sun=6
    iso = clean.index.isocalendar()
    week_ids = list(zip(iso.year.astype(int), iso.week.astype(int)))
    ordered_weeks: list[Tuple[int, int]] = []
    for wk in week_ids:
        if not ordered_weeks or ordered_weeks[-1] != wk:
            ordered_weeks.append(wk)

    if len(ordered_weeks) >= 2:
        last_wk = ordered_weeks[-1]
        prev_wk = ordered_weeks[-2]
        last_vals = [float(v) for v, wk in zip(clean.values, week_ids) if wk == last_wk]
        prev_vals = [float(v) for v, wk in zip(clean.values, week_ids) if wk == prev_wk]

        if manila_wd in (5, 6, 0) and len(last_vals) <= 1 and len(ordered_weeks) >= 3:
            target_wk = ordered_weeks[-2]
            base_wk = ordered_weeks[-3]
            curr_vals = [float(v) for v, wk in zip(clean.values, week_ids) if wk == target_wk]
            prev_vals = [float(v) for v, wk in zip(clean.values, week_ids) if wk == base_wk]
        else:
            curr_vals = last_vals

        if len(curr_vals) >= 1 and len(prev_vals) >= 3:
            remaining = max(0, 5 - len(curr_vals))
            if remaining > 0:
                fc = forecast_series_next_steps(clean, steps=remaining)
                projected_week = curr_vals + (fc if fc else [curr_vals[-1]] * remaining)
                method = "mops_week_arima_111"
            else:
                projected_week = curr_vals
                method = "mops_completed_week"
            curr_avg = float(np.mean(projected_week))
            prev_avg = float(np.mean(prev_vals))
            if prev_avg > 0:
                pct = (curr_avg - prev_avg) / prev_avg
                return float(np.clip(pct, -0.22, 0.22)), method

    fc = forecast_series_next_steps(clean, steps=5)
    prev_5 = float(np.mean(clean.iloc[-10:-5])) if len(clean) >= 10 else float(np.mean(clean.iloc[-5:]))
    curr_5 = float(np.mean(fc)) if fc else float(np.mean(clean.iloc[-5:]))
    if prev_5 > 0:
        return float(np.clip((curr_5 - prev_5) / prev_5, -0.22, 0.22)), "daily_arima_111"
    return 0.0, "stable_fallback"


def fit_arima_pct_change(series: Any) -> float:
    """Fit ARIMA on log-returns (or price levels with drift fallback) and return next-step % change."""
    import numpy as np
    from statsmodels.tsa.arima.model import ARIMA

    clean = series.dropna().astype(float)
    clean = clean[clean > 0]
    if len(clean) < 10:
        return 0.0

    log_returns = np.diff(np.log(clean.values))
    if len(log_returns) >= 10:
        for order in [(1, 0, 1), (1, 0, 0), (0, 0, 1)]:
            try:
                model = ARIMA(log_returns, order=order, trend="c")
                fitted = model.fit()
                next_log_ret = float(fitted.forecast(steps=1)[0])
                if np.isfinite(next_log_ret):
                    pct = float(np.expm1(next_log_ret))
                    return float(np.clip(pct, -0.20, 0.20))
            except Exception:
                continue

    for order in [(1, 1, 1), (1, 1, 0), (0, 1, 1)]:
        try:
            model = ARIMA(clean.values, order=order)
            fitted = model.fit()
            next_val = float(fitted.forecast(steps=1)[0])
            last_val = float(clean.iloc[-1])
            if last_val > 0 and np.isfinite(next_val):
                return float(np.clip((next_val - last_val) / last_val, -0.20, 0.20))
        except Exception:
            continue
    return 0.0


def next_tuesday_iso() -> str:
    """Philippines fuel price adjustments typically take effect on Tuesdays."""
    today = datetime.now(timezone(timedelta(hours=8))).date()
    days_ahead = (1 - today.weekday()) % 7  # Tuesday == 1
    if days_ahead == 0:
        days_ahead = 7
    return (today + timedelta(days=days_ahead)).isoformat()


@app.post("/predict/price-trend", dependencies=[Depends(verify_api_key)])
def predict_price_trend(req: PriceForecastRequest) -> dict:
    import pandas as pd

    with ThreadPoolExecutor(max_workers=4) as pool:
        f_rb = pool.submit(fetch_yahoo_series, "RB=F", "3mo", "1d")
        f_ho = pool.submit(fetch_yahoo_series, "HO=F", "3mo", "1d")
        f_bz = pool.submit(fetch_yahoo_series, "BZ=F", "3mo", "1d")
        f_fx = pool.submit(fetch_yahoo_series, "PHP=X", "3mo", "1d")
        rbob = f_rb.result()
        ulsd = f_ho.result()
        brent = f_bz.result()
        usd_php = f_fx.result()

    def build_php_series(commodity: Any) -> Optional[Any]:
        if commodity is None:
            return None
        comm = commodity.sort_index()
        if usd_php is not None:
            fx = usd_php.sort_index().reindex(comm.index, method="ffill").bfill()
            joined = (comm * fx).dropna().sort_index()
            if len(joined) >= 12:
                return joined
        return comm

    def normalized_blend_pct(primary: Any, secondary: Any, w_primary: float) -> Tuple[Optional[float], str]:
        s1 = build_php_series(primary)
        s2 = build_php_series(secondary)
        if s1 is not None and s2 is not None:
            s2_aligned = s2.reindex(s1.index, method="ffill").bfill()
            df = pd.concat({"p": s1, "s": s2_aligned}, axis=1, sort=True).dropna().sort_index()
            if len(df) >= 12 and float(df["p"].iloc[0]) > 0 and float(df["s"].iloc[0]) > 0:
                idx = w_primary * (df["p"] / float(df["p"].iloc[0])) + (1.0 - w_primary) * (df["s"] / float(df["s"].iloc[0]))
                pct, method = compute_weekly_arima_pct(idx)
                return pct, method
        if s1 is not None:
            return compute_weekly_arima_pct(s1)
        if s2 is not None:
            return compute_weekly_arima_pct(s2)
        return None, "unavailable"

    local_pct: Optional[float] = None
    if len(req.local_history_prices) >= 10:
        local_pct = fit_arima_pct_change(pd.Series(req.local_history_prices))

    # Fuel-specific market benchmarks + PH retail pass-through share (net of fixed excise tax & margin)
    gas_pct, gas_method = normalized_blend_pct(rbob, brent, 0.55)
    dsl_pct, dsl_method = normalized_blend_pct(ulsd, brent, 0.80)
    kero_pct, kero_method = normalized_blend_pct(ulsd, brent, 0.80)

    if gas_pct is not None and dsl_pct is not None:
        source = "internet_refined_fx_mops_arima"
    elif gas_pct is not None or brent is not None:
        source = "internet_brent_fx_arima"
    elif local_pct is not None:
        source = "local_history_arima"
    else:
        source = "insufficient_data_stable"

    if gas_pct is None:
        gas_pct = local_pct if local_pct is not None else 0.0
    if dsl_pct is None:
        dsl_pct = local_pct if local_pct is not None else 0.0
    if kero_pct is None:
        kero_pct = local_pct if local_pct is not None else 0.0

    effective_date = next_tuesday_iso()

    def build_group(group_key: str, base_price: float, raw_pct: float, passthrough: float) -> dict:
        raw_delta = base_price * raw_pct * passthrough
        if abs(raw_delta) < 0.15:
            trend = "STABLE"
            amount = 0.0
        elif raw_delta > 0:
            trend = "INCREASE"
            amount = round(abs(raw_delta), 2)
        else:
            trend = "DECREASE"
            amount = round(abs(raw_delta), 2)

        predicted_price = round(
            base_price + (amount if trend == "INCREASE" else (-amount if trend == "DECREASE" else 0.0)),
            2,
        )
        return {
            "fuel_group": group_key,
            "trend": trend,
            "amount": amount,
            "predicted_price": predicted_price,
            "market_pct_change": round(raw_pct * 100.0, 3),
            "effective_date": effective_date,
            "is_active": 1,
        }

    forecasts = [
        build_group("gasoline", req.gasoline_base_price, gas_pct, 0.55),
        build_group("diesel", req.diesel_base_price, dsl_pct, 0.68),
        build_group("kerosene", req.kerosene_base_price, kero_pct, 0.72),
    ]

    return {
        "success": True,
        "algorithm": f"ARIMA(1,1,1) ({gas_method})",
        "data_source": source,
        "market_pct_change": round(((gas_pct + dsl_pct) / 2.0) * 100.0, 3),
        "effective_date": effective_date,
        "forecasts": forecasts,
    }


def fetch_globalpetrolprices_php(slug: str) -> Optional[float]:
    """Fetch Philippines retail price in PHP/L from GlobalPetrolPrices public pages (cached)."""
    import html as html_mod
    import re

    hit, cached = _cache_get(f"gpp:{slug}")
    if hit:
        return float(cached) if cached is not None else None

    url = f"https://www.globalpetrolprices.com/Philippines/{slug}/"
    headers = {
        "User-Agent": (
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
            "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36"
        ),
        "Accept-Language": "en-US,en;q=0.9",
    }
    try:
        resp = requests.get(url, headers=headers, timeout=5)
        if resp.status_code != 200 or not resp.text:
            _cache_set(f"gpp:{slug}", None, _NEG_CACHE_TTL_SECONDS)
            return None
        text = html_mod.unescape(resp.text)
        patterns = [
            r"is\s+(\d{2,3}\.\d{2})\s+(?:Philippine Peso|PHP)\b",
            r"(\d{2,3}\.\d{2})\s+(?:Philippine Peso|PHP)\s+per\s+liter",
            r"Philippines[^\d]{0,120}?(\d{2,3}\.\d{2})",
        ]
        for pat in patterns:
            m = re.search(pat, text, flags=re.IGNORECASE | re.DOTALL)
            if m:
                val = float(m.group(1))
                if 30.0 <= val <= 150.0:
                    rounded = round(val, 2)
                    _cache_set(f"gpp:{slug}", rounded, _CACHE_TTL_SECONDS)
                    return rounded
    except Exception:
        _cache_set(f"gpp:{slug}", None, _NEG_CACHE_TTL_SECONDS)
        return None
    _cache_set(f"gpp:{slug}", None, _NEG_CACHE_TTL_SECONDS)
    return None


@app.post("/market/ph-prices", dependencies=[Depends(verify_api_key)])
def fetch_ph_market_prices(req: MarketPricesRequest) -> dict:
    """
    Fetch online Philippines benchmark fuel prices (PHP/liter).
    Primary: GlobalPetrolPrices.com Philippines (Octane-95 gasoline, diesel, kerosene).
    Fallback: Yahoo Finance Brent Crude (BZ=F) & USD/PHP (PHP=X) weekly % delta applied to local Cebu averages.
    """
    fetched_at = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    with ThreadPoolExecutor(max_workers=3) as pool:
        f_gas = pool.submit(fetch_globalpetrolprices_php, "gasoline_prices")
        f_dsl = pool.submit(fetch_globalpetrolprices_php, "diesel_prices")
        f_ker = pool.submit(fetch_globalpetrolprices_php, "kerosene_prices")
        gpp_gas95 = f_gas.result()
        gpp_diesel = f_dsl.result()
        gpp_kero = f_ker.result()

    if gpp_gas95 is not None or gpp_diesel is not None or gpp_kero is not None:
        prices = {}
        if gpp_gas95 is not None:
            prices["premium"] = round(gpp_gas95, 2)
            prices["regular"] = round(max(30.0, gpp_gas95 - 1.50), 2)
        if gpp_diesel is not None:
            prices["diesel"] = round(gpp_diesel, 2)
        if gpp_kero is not None:
            prices["kerosene"] = round(gpp_kero, 2)
        return {
            "success": True,
            "online_available": True,
            "source": "globalpetrolprices.com/Philippines (Octane-95 derived Regular -1.50)",
            "fetched_at_utc": fetched_at,
            "market_pct_change": None,
            "prices": prices,
        }

    # Transparent fallback: Yahoo Finance BZ=F * PHP=X weekly delta over local Cebu DB averages
    local_avgs = req.local_averages or {}
    with ThreadPoolExecutor(max_workers=2) as pool:
        f_brent = pool.submit(fetch_yahoo_weekly_close, "BZ=F")
        f_fx = pool.submit(fetch_yahoo_weekly_close, "PHP=X")
        brent = f_brent.result()
        usdx = f_fx.result()
    pct_change = None
    if brent is not None and usdx is not None and len(brent) >= 4 and len(usdx) >= 4:
        b_sorted = brent.sort_index()
        fx_aligned = usdx.sort_index().reindex(b_sorted.index, method="ffill").bfill()
        brent_php = (b_sorted * fx_aligned).dropna().sort_index()
        if len(brent_php) >= 4:
            pct_change = fit_arima_pct_change(brent_php)
        elif len(brent) >= 4:
            pct_change = fit_arima_pct_change(b_sorted)
    elif brent is not None and len(brent) >= 4:
        pct_change = fit_arima_pct_change(brent.sort_index())

    if pct_change is not None and local_avgs:
        prices = {}
        for key in ("regular", "premium", "diesel", "kerosene"):
            raw = local_avgs.get(key)
            if raw is not None:
                try:
                    base = float(raw)
                    if base > 0:
                        prices[key] = round(base * (1.0 + pct_change), 2)
                except (TypeError, ValueError):
                    pass
        if prices:
            return {
                "success": True,
                "online_available": True,
                "source": "yahoo_finance_brent_php_delta",
                "fetched_at_utc": fetched_at,
                "market_pct_change": round(pct_change * 100.0, 3),
                "prices": prices,
            }

    return {
        "success": False,
        "online_available": False,
        "source": "unavailable",
        "fetched_at_utc": fetched_at,
        "market_pct_change": None,
        "prices": {},
    }

# iFuelMo ML API (FastAPI on Render)

Standalone Python microservice providing:
- `GET /health`
- `POST /predict/consumption` (Random Forest Regressor)
- `POST /detect/anomaly` (Isolation Forest)
- `POST /predict/price-trend` (ARIMA using online Brent Crude + USD/PHP data)

## Render Settings
- **Root Directory:** `Machine Learning` (if deploying from the full repo) or repo root (if pushed separately)
- **Build Command:** `pip install -r requirements.txt`
- **Start Command:** `uvicorn main:app --host 0.0.0.0 --port $PORT`
- **Health Check Path:** `/health`
- **Environment Variable:** `ML_API_KEY` (same key must be set in `BackEnd/config.php` on InfinityFree)

Also exposes `POST /market/ph-prices` for online Philippines benchmark fuel prices.

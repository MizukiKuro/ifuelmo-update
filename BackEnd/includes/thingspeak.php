<?php
// ============================================================
// File: BackEnd/includes/thingspeak.php
// Shared ThingSpeak HTTP/cURL helper (prefers cURL on InfinityFree).
// ============================================================

/**
 * Fetches latest feed entry from a ThingSpeak channel using cURL (with stream fallback).
 * Returns decoded associative array on HTTP 200 valid JSON, or null on failure.
 */
function thingspeak_fetch_last(string $channelId, string $readKey, int $timeoutSec = 5, bool $field1Only = true): ?array
{
    $chId = trim($channelId);
    $rKey = trim($readKey);
    if ($chId === '' || $rKey === '') {
        return null;
    }

    $endpoint = $field1Only ? '/fields/1/last.json' : '/feeds/last.json';
    $url = 'https://api.thingspeak.com/channels/' . rawurlencode($chId)
         . $endpoint . '?api_key=' . rawurlencode($rKey);

    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeoutSec),
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res !== false && $code === 200) {
            $raw = $res;
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => $timeoutSec]]);
        $raw = @file_get_contents($url, false, $ctx);
    }

    if (!$raw) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

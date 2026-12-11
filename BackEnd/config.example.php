<?php
// File: BackEnd/config.example.php
// Copy to BackEnd/config.php on InfinityFree and fill in your real keys.

define('CHANNEL_ID', 'YOUR_THINGSPEAK_DATA_CHANNEL_ID');
define('READ_API_KEY', 'YOUR_THINGSPEAK_READ_KEY');
define('WRITE_API_KEY', 'YOUR_THINGSPEAK_WRITE_KEY');

define('CONTROL_CHANNEL_ID', 'YOUR_THINGSPEAK_CONTROL_CHANNEL_ID');
define('CONTROL_READ_API_KEY', 'YOUR_THINGSPEAK_CONTROL_READ_KEY');
define('CONTROL_WRITE_API_KEY', 'YOUR_THINGSPEAK_CONTROL_WRITE_KEY');

define('FUEL_FIELD', 'field1');

// Render FastAPI ML Service Configuration (no trailing slash)
define('ML_API_URL', 'https://your-service.onrender.com');
define('ML_API_KEY', 'YOUR_ML_API_KEY');

#include <WiFi.h>
#include <WebServer.h>
#include <DNSServer.h>
#include <Preferences.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <math.h>

// =================================
// IFUEL-MO WIFI PORTAL
// =================================

WebServer server(80);
DNSServer dnsServer;
Preferences preferences;

const char* AP_SSID = "IFUELMO-Setup-001";

IPAddress apIP(192, 168, 4, 1);
IPAddress gateway(192, 168, 4, 1);
IPAddress subnet(255, 255, 255, 0);

bool setupMode = false;

// =================================
// THINGSPEAK SETTINGS (Matches config.php / Device DB)
// Data Channel ID    : 3564649
// Control Channel ID : 3564676
// =================================

const char* WRITE_API_KEY = "2K08O2XAUUYXU5W8";
const char* SERVER = "http://api.thingspeak.com/update";

const char* CONTROL_CHANNEL_ID = "3564676";
const char* CONTROL_READ_API_KEY = "5GPG6HX7I2JOGVBA";

// =================================
// FUEL SENSOR SETTINGS (Honda Beat / GPIO 34 - INVERTED SENDER)
// Multimeter + engine-on GPIO 34 measurements (3x 10k top, 1.37k eff. to GND, 10uF cap):
//   Full  (8.2 ohms)           : ~232 mV  -> 100%
//   5 bars (35.2 ohms)         : ~312 mV  -> ~86%
//   4 bars (69.6 ohms)         :  395 mV  -> ~72% (measured on multimeter)
//   2 bars (172.6 ohms)        :  565 mV  -> ~42% (~527-591 raw ADC)
//   1 bar blinking (393.8 ohm) :  750 mV  -> ~10% (783 raw ADC, 0.75 V engine on)
// Inverted linear calibration in millivolts (analogReadMilliVolts matches multimeter):
//   Dry Empty (0%)  = 810.0 mV (0.810 V) — keeps blinking reserve around ~10%
//   Full     (100%) = 232.0 mV (0.232 V)
// Update EMPTY_MV and FULL_MV if you later measure exact Full (8.2 ohm) mV on bike.
// =================================

const int FUEL_SENSOR_PIN = 34;
const int FUEL_SAMPLES = 64;

const float EMPTY_MV = 810.0f;
const float FULL_MV  = 232.0f;

// Strong filtering + multi-cycle confirmation hysteresis (prevents +/-3% flip-flop)
const int MEDIAN_WINDOW = 15;
float medianBuffer[MEDIAN_WINDOW];
int medianCount = 0;
int medianIndex = 0;

const float EMA_ALPHA = 0.06f;
const float REPORT_DEADBAND_PCT = 3.0f;  // Ignore drift smaller than 3%
const float REFUEL_SNAP_PCT     = 8.0f;  // Snap quickly ONLY on upward refuel >= 8%
const int   CONFIRM_CYCLES      = 3;     // Upward drift confirmation cycles (~48s)
const int   DROP_CONFIRM_CYCLES = 4;     // Downward drop requires 4 steady cycles (~64s) to reject tilt/slosh
int   pendingChangeCycles = 0;
int   pendingDirection    = 0;           // +1 up, -1 down, 0 none
bool  hasSmoothedReading  = false;
float smoothedFuelPct     = 0.0f;
float lastReportedFuelPct = -1.0f;

// Live fuel state variables
float fuelAdcRaw = 0.0f;
float fuelVoltage = 0.0f;
float fuelPercentage = 0.0f;

// =================================
// TIMING
// =================================

unsigned long previousSampleMillis = 0;
const unsigned long sampleInterval = 500; // Sample every 0.5s for rolling median

// ThingSpeak free tier requires >= 15s between updates; dashboard marks Offline after 25s.
// 16 seconds keeps ThingSpeak happy and the dashboard Online ("Live").
unsigned long previousUploadMillis = 0;
const unsigned long uploadInterval = 16000;

unsigned long previousControlMillis = 0;
const unsigned long controlInterval = 10000;

// =================================
// DEVICE CONTROL STATE
// =================================

long lastSeenControlEntryId = 0;
bool controlReady = false;

// =================================
// HTML ESCAPE
// =================================

String htmlEscape(String value) {
  value.replace("&", "&amp;");
  value.replace("<", "&lt;");
  value.replace(">", "&gt;");
  value.replace("\"", "&quot;");
  value.replace("'", "&#39;");
  return value;
}

// =================================
// SETUP WEBPAGE
// =================================

void showSetupPage() {
  String html = R"rawliteral(
  <!DOCTYPE html>
  <html>
  <head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>IFUEL-MO Setup</title>
    <style>
      body { font-family: Arial, sans-serif; background: #f2f5f7; padding: 20px; text-align: center; }
      .container { background: white; max-width: 380px; margin: 35px auto; padding: 25px; border-radius: 12px; box-shadow: 0 2px 10px #ccc; }
      input, select { box-sizing: border-box; width: 100%; padding: 13px; margin: 10px 0; border: 1px solid #ccc; border-radius: 6px; }
      button { width: 100%; padding: 14px; background: #16834a; color: white; border: none; border-radius: 6px; font-size: 16px; cursor: pointer; }
      h2 { color: #16834a; }
      p { color: #666; }
    </style>
  </head>
  <body>
    <div class="container">
      <h2>IFUEL-MO</h2>
      <p>DEVICE WIFI CONFIGURATION</p>
      <h3>Connect your device to Wi-Fi</h3>
      <form action="/save" method="POST">
        <select name="ssid" required>
          <option value="">Select Wi-Fi Network</option>
  )rawliteral";

  int networkCount = WiFi.scanNetworks();
  for (int i = 0; i < networkCount; i++) {
    String networkName = WiFi.SSID(i);
    if (networkName.length() > 0) {
      html += "<option value=\"" + htmlEscape(networkName) + "\">" +
              htmlEscape(networkName) + " (" + String(WiFi.RSSI(i)) +
              " dBm)</option>";
    }
  }
  WiFi.scanDelete();

  html += R"rawliteral(
        </select>
        <input type="password" name="password" placeholder="Wi-Fi Password">
        <button type="submit">CONNECT DEVICE</button>
      </form>
      <p>Enter the Wi-Fi details to connect your IFUEL-MO device.</p>
    </div>
  </body>
  </html>
  )rawliteral";

  server.send(200, "text/html", html);
}

// =================================
// SAVE WIFI CREDENTIALS
// =================================

void saveWiFiCredentials() {
  String newSSID = server.arg("ssid");
  String newPassword = server.arg("password");

  if (newSSID.length() == 0) {
    server.send(400, "text/plain", "Please select a Wi-Fi network.");
    return;
  }

  preferences.begin("ifuelmo", false);
  preferences.putString("ssid", newSSID);
  preferences.putString("password", newPassword);
  preferences.end();

  Serial.println();
  Serial.println("New Wi-Fi credentials saved.");
  Serial.println("Restarting ESP32...");

  server.send(200, "text/html", R"rawliteral(
    <!DOCTYPE html>
    <html>
    <head><meta name="viewport" content="width=device-width, initial-scale=1"></head>
    <body style="font-family:Arial;text-align:center;padding:30px;">
      <h2>IFUEL-MO</h2>
      <h3>Wi-Fi Details Saved!</h3>
      <p>Your device is restarting and connecting to your Wi-Fi.</p>
      <p>You may close this page.</p>
    </body>
    </html>
  )rawliteral");

  delay(2000);
  ESP.restart();
}

// =================================
// START CAPTIVE PORTAL
// =================================

void startAccessPoint() {
  setupMode = true;

  WiFi.disconnect();
  WiFi.mode(WIFI_AP);
  WiFi.softAPConfig(apIP, gateway, subnet);

  bool apStarted = WiFi.softAP(AP_SSID);
  if (!apStarted) {
    Serial.println("Failed to start setup hotspot.");
    ESP.restart();
  }

  dnsServer.start(53, "*", apIP);

  server.on("/", HTTP_GET, showSetupPage);
  server.on("/save", HTTP_POST, saveWiFiCredentials);
  server.on("/generate_204", HTTP_GET, showSetupPage);
  server.on("/hotspot-detect.html", HTTP_GET, showSetupPage);
  server.on("/connecttest.txt", HTTP_GET, showSetupPage);
  server.on("/fwlink", HTTP_GET, showSetupPage);

  server.onNotFound([]() {
    server.sendHeader("Location", "http://192.168.4.1/", true);
    server.send(302, "text/plain", "");
  });

  server.begin();

  Serial.println();
  Serial.println("===== IFUEL-MO SETUP MODE =====");
  Serial.println("Setup hotspot started!");
  Serial.print("Network: ");
  Serial.println(AP_SSID);
  Serial.print("Setup webpage: http://");
  Serial.println(WiFi.softAPIP());
  Serial.println("===============================");
}

// =================================
// CONNECT TO SAVED WIFI
// =================================

bool connectSavedWiFi() {
  preferences.begin("ifuelmo", true);
  String savedSSID = preferences.getString("ssid", "");
  String savedPassword = preferences.getString("password", "");
  preferences.end();

  if (savedSSID.length() == 0) {
    Serial.println("No saved Wi-Fi credentials.");
    return false;
  }

  Serial.print("Connecting to: ");
  Serial.println(savedSSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(savedSSID.c_str(), savedPassword.c_str());

  unsigned long startTime = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startTime < 20000) {
    delay(500);
    Serial.print(".");
  }
  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    setupMode = false;
    Serial.println("Wi-Fi Connected!");
    Serial.print("Device IP: ");
    Serial.println(WiFi.localIP());
    return true;
  }

  Serial.println("Wi-Fi connection failed.");
  return false;
}

// =================================
// COMPLETE WIFI RESET
// =================================

void resetWiFiConfiguration() {
  Serial.println();
  Serial.println("===== WIFI RESET REQUESTED =====");

  server.stop();
  dnsServer.stop();

  WiFi.disconnect(true, true);
  delay(1000);

  preferences.begin("ifuelmo", false);
  preferences.remove("ssid");
  preferences.remove("password");
  preferences.end();

  Serial.println("Saved Wi-Fi credentials erased.");
  Serial.println("Starting setup hotspot...");

  controlReady = false;
  lastSeenControlEntryId = 0;

  startAccessPoint();

  previousControlMillis = millis();
  previousUploadMillis = millis();
}

// =================================
// DEVICE CONTROL
// =================================

void checkDeviceControl() {
  if (WiFi.status() != WL_CONNECTED) return;

  WiFiClientSecure client;
  client.setInsecure();

  HTTPClient http;
  String url = "https://api.thingspeak.com/channels/" +
               String(CONTROL_CHANNEL_ID) +
               "/feeds/last.json?api_key=" +
               String(CONTROL_READ_API_KEY);

  if (!http.begin(client, url)) {
    Serial.println("Device Control connection init failed.");
    return;
  }
  int responseCode = http.GET();

  if (responseCode != 200) {
    http.end();
    Serial.print("Device Control read failed (HTTP ");
    Serial.print(responseCode);
    Serial.println(").");
    return;
  }

  String response = http.getString();
  http.end();

  int entryStart = response.indexOf("\"entry_id\":");
  if (entryStart < 0) return;
  entryStart += 11;

  int entryEnd = response.indexOf(",", entryStart);
  if (entryEnd < 0) return;

  long entryID = response.substring(entryStart, entryEnd).toInt();

  int fieldStart = response.indexOf("\"field1\":");
  if (fieldStart < 0) return;
  fieldStart += 9;

  while (fieldStart < response.length() &&
         (response[fieldStart] == ' ' || response[fieldStart] == '\t')) {
    fieldStart++;
  }

  int command = -1;

  if (response.substring(fieldStart, fieldStart + 4) == "null") {
    command = -1;
  } else if (response[fieldStart] == '"') {
    fieldStart++;
    int fieldEnd = response.indexOf("\"", fieldStart);
    if (fieldEnd < 0) return;
    command = response.substring(fieldStart, fieldEnd).toInt();
  } else {
    int fieldEnd = response.indexOf(",", fieldStart);
    if (fieldEnd < 0) fieldEnd = response.indexOf("}", fieldStart);
    if (fieldEnd < 0) return;
    command = response.substring(fieldStart, fieldEnd).toInt();
  }

  if (!controlReady) {
    lastSeenControlEntryId = entryID;
    controlReady = true;
    Serial.println("Device Control initialized.");
    return;
  }

  if (entryID <= lastSeenControlEntryId) return;
  lastSeenControlEntryId = entryID;

  Serial.print("New Device Control command: ");
  Serial.println(command);

  if (command == 1 || command == 2) {
    Serial.println("Executing Wi-Fi reset...");
    resetWiFiConfiguration();
  }
}

// =================================
// FUEL CALCULATION (Burst ADC + Rolling Median + EMA + Deadband)
// =================================

float computeMedianPct(const float* buf, int count) {
  float sorted[MEDIAN_WINDOW];
  for (int i = 0; i < count; i++) sorted[i] = buf[i];
  for (int i = 1; i < count; i++) {
    float key = sorted[i];
    int j = i - 1;
    while (j >= 0 && sorted[j] > key) {
      sorted[j + 1] = sorted[j];
      j--;
    }
    sorted[j + 1] = key;
  }
  return sorted[count / 2];
}

void sortIntArray(int* arr, int count) {
  for (int i = 1; i < count; i++) {
    int key = arr[i];
    int j = i - 1;
    while (j >= 0 && arr[j] > key) {
      arr[j + 1] = arr[j];
      j--;
    }
    arr[j + 1] = key;
  }
}

void sampleFuelSensor() {
  int rawSamples[FUEL_SAMPLES];
  int mvSamples[FUEL_SAMPLES];

  for (int i = 0; i < FUEL_SAMPLES; i++) {
    rawSamples[i] = analogRead(FUEL_SENSOR_PIN);
    mvSamples[i]  = (int)analogReadMilliVolts(FUEL_SENSOR_PIN);
    delay(2);
  }

  // Interquartile trimmed mean on both raw ADC and calibrated mV
  sortIntArray(rawSamples, FUEL_SAMPLES);
  sortIntArray(mvSamples, FUEL_SAMPLES);
  int trimStart = FUEL_SAMPLES / 4;
  int trimEnd = FUEL_SAMPLES - trimStart;
  long trimmedRawSum = 0;
  long trimmedMvSum  = 0;
  for (int i = trimStart; i < trimEnd; i++) {
    trimmedRawSum += rawSamples[i];
    trimmedMvSum  += mvSamples[i];
  }

  float count = (float)(trimEnd - trimStart);
  fuelAdcRaw  = (float)trimmedRawSum / count;
  float fuelMv = (float)trimmedMvSum / count;
  fuelVoltage = fuelMv / 1000.0f;

  // Works for both inverted (FULL_MV < EMPTY_MV) and normal (FULL_MV > EMPTY_MV) senders
  float span = FULL_MV - EMPTY_MV;
  if (fabsf(span) < 1.0f) return;

  float rawPct = ((fuelMv - EMPTY_MV) / span) * 100.0f;
  if (rawPct < 0.0f) rawPct = 0.0f;
  if (rawPct > 100.0f) rawPct = 100.0f;

  medianBuffer[medianIndex] = rawPct;
  medianIndex = (medianIndex + 1) % MEDIAN_WINDOW;
  if (medianCount < MEDIAN_WINDOW) medianCount++;

  float medPct = computeMedianPct(medianBuffer, medianCount);

  if (!hasSmoothedReading) {
    smoothedFuelPct = medPct;
    hasSmoothedReading = true;
  } else {
    smoothedFuelPct = (EMA_ALPHA * medPct) + ((1.0f - EMA_ALPHA) * smoothedFuelPct);
  }
}

void warmUpFuelSensor() {
  Serial.println("Warming up fuel sensor (waiting for startup voltage to settle)...");
  // Discard first ~4 seconds of startup transient so early low readings (e.g. 34%) are not locked in
  unsigned long startMs = millis();
  while (millis() - startMs < 4000) {
    sampleFuelSensor();
    delay(100);
  }

  // Reset filter state and seed cleanly with settled readings (~2.5s)
  medianCount = 0;
  medianIndex = 0;
  hasSmoothedReading = false;
  lastReportedFuelPct = -1.0f;
  pendingChangeCycles = 0;
  pendingDirection = 0;

  for (int i = 0; i < MEDIAN_WINDOW; i++) {
    sampleFuelSensor();
    delay(40);
  }
}

float readStabilizedFuelPercent() {
  if (!hasSmoothedReading) {
    warmUpFuelSensor();
  }

  if (lastReportedFuelPct < 0.0f) {
    lastReportedFuelPct = roundf(smoothedFuelPct);
    pendingChangeCycles = 0;
    pendingDirection = 0;
    return lastReportedFuelPct;
  }

  float diff = smoothedFuelPct - lastReportedFuelPct;
  float absDiff = fabsf(diff);

  // Refueling only (upward jump >= REFUEL_SNAP_PCT): snap quickly.
  // Large downward dips (tilt/braking/slosh) MUST wait for DROP_CONFIRM_CYCLES so slosh never locks in.
  if (diff >= REFUEL_SNAP_PCT) {
    lastReportedFuelPct = roundf(smoothedFuelPct);
    pendingChangeCycles = 0;
    pendingDirection = 0;
    return lastReportedFuelPct;
  }

  // Normal change >= deadband: require sustained consecutive cycles in same direction
  if (absDiff >= REPORT_DEADBAND_PCT) {
    int dir = (diff > 0.0f) ? 1 : -1;
    int requiredCycles = (dir < 0) ? DROP_CONFIRM_CYCLES : CONFIRM_CYCLES;
    if (dir == pendingDirection) {
      pendingChangeCycles++;
    } else {
      pendingDirection = dir;
      pendingChangeCycles = 1;
    }

    if (pendingChangeCycles >= requiredCycles) {
      lastReportedFuelPct = roundf(smoothedFuelPct);
      pendingChangeCycles = 0;
      pendingDirection = 0;
    }
  } else {
    pendingChangeCycles = 0;
    pendingDirection = 0;
  }

  return lastReportedFuelPct;
}

// =================================
// THINGSPEAK LIVE UPLOAD
// =================================

void sendToThingSpeak() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("Wi-Fi disconnected. Checking saved network...");
    if (!connectSavedWiFi()) {
      startAccessPoint();
      return;
    }
  }

  fuelPercentage = readStabilizedFuelPercent();

  HTTPClient http;
  String url = String(SERVER) + "?api_key=" + WRITE_API_KEY +
               "&field1=" + String(fuelPercentage, 1);

  Serial.println();
  Serial.println("Uploading IFUEL-MO fuel data...");

  http.begin(url);
  int responseCode = http.GET();

  if (responseCode > 0) {
    String response = http.getString();
    Serial.print("ThingSpeak Response: ");
    Serial.println(response);

    if (response.toInt() > 0) {
      Serial.println("Fuel data successfully uploaded!");
    } else {
      Serial.println("Upload rejected. Check API key or 15s update interval.");
    }
  } else {
    Serial.print("HTTP Error: ");
    Serial.println(responseCode);
  }

  http.end();

  Serial.println();
  Serial.println("===== IFUEL-MO FUEL MONITOR (LIVE) =====");
  Serial.print("ADC Raw      : ");
  Serial.println(fuelAdcRaw, 0);
  Serial.print("Fuel Voltage : ");
  Serial.print(fuelVoltage, 3);
  Serial.println(" V");
  Serial.print("Fuel Level   : ");
  Serial.print(fuelPercentage, 1);
  Serial.println(" %");
  Serial.println("========================================");
}

// =================================
// SETUP
// =================================

void setup() {
  Serial.begin(115200);

  analogReadResolution(12);
  analogSetPinAttenuation(FUEL_SENSOR_PIN, ADC_11db);
  pinMode(FUEL_SENSOR_PIN, INPUT);

  Serial.println();
  Serial.println("Starting IFUEL-MO LIVE MODE...");

  if (!connectSavedWiFi()) {
    startAccessPoint();
  } else {
    warmUpFuelSensor();
    sendToThingSpeak();
  }

  previousControlMillis = millis();
  previousUploadMillis = millis();
  previousSampleMillis = millis();
}

// =================================
// MAIN LOOP - LIVE MODE
// =================================

void loop() {
  unsigned long currentMillis = millis();

  if (setupMode) {
    dnsServer.processNextRequest();
    server.handleClient();
    return;
  }

  // Continuously sample ADC every 0.5s to build a stable rolling median + EMA
  if (currentMillis - previousSampleMillis >= sampleInterval) {
    previousSampleMillis = currentMillis;
    sampleFuelSensor();
  }

  // Upload fuel percentage to ThingSpeak every 16 seconds
  if (currentMillis - previousUploadMillis >= uploadInterval) {
    previousUploadMillis = currentMillis;
    sendToThingSpeak();
  }

  // Check remote Wi-Fi reset command every 10 seconds
  if (currentMillis - previousControlMillis >= controlInterval) {
    previousControlMillis = currentMillis;
    checkDeviceControl();
  }
}

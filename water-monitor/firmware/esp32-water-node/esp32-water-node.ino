// ---------------------------------------------------------------------------
// Smart Water Monitor — ESP32 node firmware
//
// Hardware: ESP32 dev board + YF-S401 flow sensor + 5V relay module +
//           12V peristaltic pump (relay switches the pump's 12V line).
//
// Wiring summary (see docs/WIRING.md):
//   YF-S401 signal  -> GPIO 27  (through a 1k/2k divider: sensor output is 5V)
//   Relay IN        -> GPIO 26  (most modules are active LOW)
//   Sensor VCC      -> 5V  (VIN/5V pin), GND common with ESP32
//   Pump 12V        -> relay COM/NO, separate 12V supply, shared GND
//
// Build: Arduino IDE 2.x or arduino-cli, board "ESP32 Dev Module",
//        partition scheme default, 115200 baud.
// ---------------------------------------------------------------------------

#include <WiFi.h>
#include <HTTPClient.h>
#include <time.h>
#include "config.h"

// ----------------------------- pins ----------------------------------------
#ifndef FLOW_PIN
#define FLOW_PIN 27
#endif
#ifndef RELAY_PIN
#define RELAY_PIN 26
#endif
#ifndef RELAY_ACTIVE_LOW
#define RELAY_ACTIVE_LOW 1
#endif
#ifndef STATUS_LED
#define STATUS_LED 2
#endif

// ----------------------------- tuning --------------------------------------
const uint32_t SAMPLE_MS = 1000;        // pulse aggregation tick
const uint32_t SEND_MS = 5000;          // telemetry batch upload
const uint32_t COMMAND_MS = 10000;      // relay command poll
const uint32_t WIFI_RETRY_MS = 15000;
const uint32_t FAILSAFE_MS = 10UL * 60UL * 1000UL;  // relay off if server unseen
const float PULSES_PER_LITRE = 5880.0;  // YF-S401 stock calibration
const uint8_t MAX_BUFFER = 24;          // 2 minutes of offline readings
const char *FIRMWARE_VERSION = "1.0.0";

// ----------------------------- state ---------------------------------------
volatile uint32_t pulseCount = 0;
uint32_t pulsesAtLastSample = 0;
uint32_t pulsesInWindow = 0;
float litresInWindow = 0;
uint32_t windowStartedMs = 0;
uint32_t lastSampleMs = 0;
uint32_t lastSendMs = 0;
uint32_t lastCommandMs = 0;
uint32_t lastWifiAttemptMs = 0;
uint32_t lastServerOkMs = 0;

bool relayState = false;
bool relayCommand = false;
bool hasCommand = false;
bool timeSynced = false;

struct Reading {
  uint32_t pulses;
  float litres;
  float flowLpm;
  bool relay;
  time_t ts;
};

Reading buffer[MAX_BUFFER];
uint8_t bufferCount = 0;

void IRAM_ATTR onPulse() {
  pulseCount++;
}

void setRelay(bool on) {
  relayState = on;
#if RELAY_ACTIVE_LOW
  digitalWrite(RELAY_PIN, on ? LOW : HIGH);
#else
  digitalWrite(RELAY_PIN, on ? HIGH : LOW);
#endif
  Serial.printf("[relay] %s\n", on ? "ON" : "OFF");
}

void connectWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  if (millis() - lastWifiAttemptMs < WIFI_RETRY_MS) return;

  lastWifiAttemptMs = millis();
  Serial.printf("[wifi] connecting to %s\n", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
}

void syncTime() {
  if (timeSynced) return;
  configTime(0, 0, "pool.ntp.org", "time.google.com");  // UTC
  struct tm tmNow;
  if (getLocalTime(&tmNow, 1000)) {
    timeSynced = true;
    Serial.println("[time] NTP synced");
  }
}

String isoTimestamp(time_t ts) {
  struct tm tmUtc;
  gmtime_r(&ts, &tmUtc);
  char out[24];
  strftime(out, sizeof(out), "%Y-%m-%dT%H:%M:%SZ", &tmUtc);
  return String(out);
}

void pushReading(Reading r) {
  if (bufferCount >= MAX_BUFFER) {
    // Drop the oldest so a long outage does not lose the newest state.
    for (uint8_t i = 1; i < MAX_BUFFER; i++) buffer[i - 1] = buffer[i];
    bufferCount = MAX_BUFFER - 1;
  }
  buffer[bufferCount++] = r;
}

void sampleTick() {
  uint32_t now = millis();
  if (now - lastSampleMs < SAMPLE_MS) return;

  uint32_t delta = pulseCount - pulsesAtLastSample;
  pulsesAtLastSample = pulseCount;

  // Pulses -> litres -> L/min for this 1s tick.
  float litres = delta / PULSES_PER_LITRE;
  litresInWindow += litres;
  pulsesInWindow += delta;

  if (now - windowStartedMs >= SEND_MS) {
    float seconds = (now - windowStartedMs) / 1000.0;
    Reading r;
    r.pulses = pulsesInWindow;
    r.litres = litresInWindow;
    r.flowLpm = seconds > 0 ? (litresInWindow / seconds) * 60.0 : 0.0;
    r.relay = relayState;
    r.ts = time(nullptr);

    pushReading(r);

    pulsesInWindow = 0;
    litresInWindow = 0;
    windowStartedMs = now;
  }

  lastSampleMs = now;
}

String buildPayload() {
  String body = "{\"firmware_version\":\"";
  body += FIRMWARE_VERSION;
  body += "\",\"readings\":[";

  for (uint8_t i = 0; i < bufferCount; i++) {
    if (i) body += ",";
    const Reading &r = buffer[i];
    body += "{\"pulses\":" + String(r.pulses);
    body += ",\"litres\":" + String(r.litres, 4);
    body += ",\"flow_lpm\":" + String(r.flowLpm, 3);
    body += ",\"relay_state\":";
    body += r.relay ? "true" : "false";
    body += ",\"rssi\":" + String(WiFi.RSSI());
    if (timeSynced) body += ",\"recorded_at\":\"" + isoTimestamp(r.ts) + "\"";
    body += "}";
  }

  body += "]}";
  return body;
}

bool postTelemetry() {
  if (bufferCount == 0) return true;
  if (WiFi.status() != WL_CONNECTED) return false;

  WiFiClient client;
  HTTPClient http;
  http.setTimeout(8000);
  http.begin(client, String(API_BASE_URL) + "/telemetry");
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);

  int code = http.POST(buildPayload());
  http.end();

  if (code >= 200 && code < 300) {
    bufferCount = 0;
    lastServerOkMs = millis();
    digitalWrite(STATUS_LED, HIGH);
    return true;
  }

  Serial.printf("[http] telemetry failed: %d\n", code);
  return false;
}

void pollCommand() {
  if (WiFi.status() != WL_CONNECTED) return;
  if (millis() - lastCommandMs < COMMAND_MS) return;
  lastCommandMs = millis();

  WiFiClient client;
  HTTPClient http;
  http.setTimeout(6000);
  http.begin(client, String(API_BASE_URL) + "/device/command");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);

  int code = http.GET();
  if (code == 200) {
    String body = http.getString();
    relayCommand = body.indexOf("\"relay\":true") >= 0;
    hasCommand = true;
    lastServerOkMs = millis();
  } else {
    Serial.printf("[http] command failed: %d\n", code);
  }

  http.end();
}

void applyCommand() {
  if (!hasCommand) return;

  // Never energise the pump before the first successful command.
  if (relayCommand != relayState) {
    setRelay(relayCommand);
  }

  // Fail-safe: if the server has been unreachable for 10 minutes, stop the pump.
  if (lastServerOkMs > 0 && millis() - lastServerOkMs > FAILSAFE_MS && relayState) {
    Serial.println("[failsafe] server unreachable, forcing relay OFF");
    setRelay(false);
    hasCommand = false;
  }
}

void setup() {
  Serial.begin(115200);
  delay(200);
  Serial.println("\n[boot] smart water monitor node");

  pinMode(RELAY_PIN, OUTPUT);
  pinMode(STATUS_LED, OUTPUT);
  pinMode(FLOW_PIN, INPUT_PULLUP);

  // Safe default: pump off on boot.
  setRelay(false);
  digitalWrite(STATUS_LED, LOW);

  attachInterrupt(digitalPinToInterrupt(FLOW_PIN), onPulse, FALLING);

  windowStartedMs = millis();
  lastSampleMs = millis();
  lastCommandMs = millis() - COMMAND_MS;

  connectWifi();
  syncTime();
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) {
    digitalWrite(STATUS_LED, LOW);
    connectWifi();
  } else {
    if (!timeSynced) syncTime();
    sampleTick();
    applyCommand();

    if (millis() - lastSendMs >= SEND_MS) {
      lastSendMs = millis();
      postTelemetry();
    }

    pollCommand();
  }

  delay(20);
}

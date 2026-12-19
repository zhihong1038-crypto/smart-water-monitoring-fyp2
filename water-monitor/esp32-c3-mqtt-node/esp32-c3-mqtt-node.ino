// ==============================================================================
// XIAO ESP32-C3 - Water Flow Sensor (YF-S401) + Relay/Pump + MQTT
// Same WiFi/MQTT pattern as IoT_Study_Lamp_WS2812
// ==============================================================================

#include <Arduino.h>
#include <WiFi.h>
#include <PubSubClient.h>
#include <esp_mac.h>
#include "config.h"

WiFiClient   espClient;
PubSubClient mqttClient(espClient);

char deviceId[13] = {0};

// Flow sensor
volatile uint32_t pulseCount = 0;
uint32_t lastPulseCount = 0;
unsigned long lastSampleMs = 0;
unsigned long lastTelemetryMs = 0;

float flowLpm = 0.0f;
float flowMls = 0.0f;
float intervalLiters = 0.0f;
float totalLiters = 0.0f;

// Pump
bool pumpOn = false;
unsigned long pumpStartMs = 0;

// Retry timer
unsigned long lastRetryTick = 0;

// ------------------------------------------------------------------------------
void IRAM_ATTR onPulse() {
  pulseCount++;
}

void pumpApply(bool on) {
  pumpOn = on;
  digitalWrite(PIN_RELAY, RELAY_ACTIVE_LOW ? (on ? LOW : HIGH) : (on ? HIGH : LOW));
  if (on) pumpStartMs = millis();
}

void setPump(bool on, const char* source) {
  pumpApply(on);
  Serial.printf("[RELAY] Pump %s (%s)\n", on ? "ON" : "OFF", source);
  if (mqttClient.connected()) {
    mqttClient.publish(TOPIC_PUMP_STATE, on ? "ON" : "OFF", true);
  }
}

void onMqttMessage(char* topic, byte* payload, unsigned int length) {
  char msg[16];
  unsigned int n = length < sizeof(msg) - 1 ? length : sizeof(msg) - 1;
  memcpy(msg, payload, n);
  msg[n] = '\0';

  Serial.printf("[MQTT Inbound] [%s]: %s\n", topic, msg);

  if (strcmp(topic, TOPIC_PUMP_SET) != 0) return;

  if (strcasecmp(msg, "ON") == 0 || strcmp(msg, "1") == 0) {
    setPump(true, "MQTT");
  } else if (strcasecmp(msg, "OFF") == 0 || strcmp(msg, "0") == 0) {
    setPump(false, "MQTT");
  } else if (strcasecmp(msg, "TOGGLE") == 0) {
    setPump(!pumpOn, "MQTT");
  }
}

// ------------------------------------------------------------------------------
// WiFi  (blocking connect like the Study Lamp sketch)
// ------------------------------------------------------------------------------
void connectWiFi() {
  Serial.printf("\n[WiFi] Connecting to %s", WIFI_SSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int attempts = 0;
  while (WiFi.status() != WL_CONNECTED && attempts < 25) {
    delay(400);
    Serial.print(".");
    attempts++;
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\n[WiFi] Connected successfully!");
    Serial.print("[WiFi] IP Address: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("\n[WiFi] Connection timeout. Will retry in main loop.");
  }
}

// ------------------------------------------------------------------------------
// MQTT
// ------------------------------------------------------------------------------
void connectMQTT() {
  if (WiFi.status() != WL_CONNECTED) return;

  String clientId = String(MQTT_CLIENT_PREFIX) + "_" + deviceId;
  Serial.printf("[MQTT] Connecting to %s:%d as %s...\n",
                MQTT_HOST, MQTT_PORT, clientId.c_str());

  if (mqttClient.connect(clientId.c_str(), MQTT_USER, MQTT_PASS,
                         TOPIC_STATUS, 1, true, "offline")) {
    Serial.println("[MQTT] *** CONNECTED ***");
    mqttClient.publish(TOPIC_STATUS, "online", true);
    mqttClient.subscribe(TOPIC_PUMP_SET);
    Serial.printf("[MQTT] Subscribed: %s\n", TOPIC_PUMP_SET);
    mqttClient.publish(TOPIC_PUMP_STATE, pumpOn ? "ON" : "OFF", true);
  } else {
    int state = mqttClient.state();
    Serial.printf("[MQTT] Failed rc=%d (%s). Retry in 5s...\n", state,
      state == -2 ? "CONN_TIMEOUT" :
      state == -1 ? "CONN_LOST" :
      state ==  5 ? "AUTH_FAIL" :
      state ==  4 ? "BAD_CREDENTIALS" : "OTHER");
  }
}

// ------------------------------------------------------------------------------
// Telemetry
// ------------------------------------------------------------------------------
void publishTelemetry() {
  char json[224];
  snprintf(json, sizeof(json),
           "{\"flow_lpm\":%.3f,\"flow_mls\":%.2f,\"interval_liters\":%.4f,"
           "\"total_liters\":%.3f,\"pulses\":%u,\"pump\":\"%s\",\"rssi\":%d,\"uptime_s\":%lu}",
           flowLpm, flowMls, intervalLiters, totalLiters, (unsigned)pulseCount,
           pumpOn ? "ON" : "OFF", WiFi.RSSI(), millis() / 1000);
  mqttClient.publish(TOPIC_TELEMETRY, json, false);

  char buf[24];
  snprintf(buf, sizeof(buf), "%.3f", flowLpm);
  mqttClient.publish(TOPIC_FLOW_RATE, buf, false);

  snprintf(buf, sizeof(buf), "%.4f", totalLiters);
  mqttClient.publish(TOPIC_TOTAL_VOLUME, buf, true);
}

void readFlow() {
  unsigned long now = millis();
  if (now - lastTelemetryMs < TELEMETRY_MS) return;

  uint32_t current;
  noInterrupts();
  current = pulseCount;
  interrupts();

  uint32_t delta = current - lastPulseCount;
  lastPulseCount = current;

  float dt = (now - lastSampleMs) / 1000.0f;
  lastSampleMs = now;
  lastTelemetryMs = now;

  if (dt > 0.0f) {
    intervalLiters = (float)delta / PULSES_PER_LITER;
    flowLpm = (intervalLiters / dt) * 60.0f;
    flowMls = (intervalLiters * 1000.0f) / dt;
    totalLiters = (float)current / PULSES_PER_LITER;
  }

  Serial.printf("[SENSOR] +%u pulses | %.3f L/min | %.3f L | Pump %s\n",
                delta, flowLpm, totalLiters, pumpOn ? "ON" : "OFF");

  if (mqttClient.connected()) {
    publishTelemetry();
  }
}

// ------------------------------------------------------------------------------
void setup() {
  Serial.begin(115200);
  delay(800);

  Serial.println("=========================================================");
  Serial.println("  XIAO ESP32-C3 WATER MONITOR & PUMP CONTROLLER");
  Serial.println("=========================================================");

  pinMode(PIN_RELAY, OUTPUT);
  pumpApply(false);
  Serial.printf("[SETUP] Relay OFF on GPIO %d\n", PIN_RELAY);

  pinMode(PIN_FLOW_SENSOR, INPUT_PULLUP);
  attachInterrupt(digitalPinToInterrupt(PIN_FLOW_SENSOR), onPulse, FALLING);
  Serial.printf("[SETUP] Flow sensor on GPIO %d\n", PIN_FLOW_SENSOR);

  uint8_t mac[6];
  esp_efuse_mac_get_default(mac);
  snprintf(deviceId, sizeof(deviceId), "%02X%02X%02X%02X%02X%02X",
           mac[0], mac[1], mac[2], mac[3], mac[4], mac[5]);
  Serial.printf("[SETUP] Device ID: %s\n", deviceId);

  connectWiFi();

  mqttClient.setServer(MQTT_HOST, MQTT_PORT);
  mqttClient.setCallback(onMqttMessage);
  mqttClient.setKeepAlive(20);
  mqttClient.setSocketTimeout(15);
  mqttClient.setBufferSize(512);

  lastSampleMs = millis();
  lastTelemetryMs = millis();
}

// ------------------------------------------------------------------------------
void loop() {
  unsigned long now = millis();

  // WiFi reconnection watchdog (every 10s)
  if (WiFi.status() != WL_CONNECTED && now - lastRetryTick >= WIFI_RETRY_MS) {
    lastRetryTick = now;
    connectWiFi();
  }

  // MQTT reconnection watchdog (every 5s)
  if (WiFi.status() == WL_CONNECTED) {
    if (!mqttClient.connected()) {
      if (now - lastRetryTick >= RECONNECT_MS) {
        lastRetryTick = now;
        connectMQTT();
      }
    } else {
      mqttClient.loop();
    }
  }

  readFlow();

  if (PUMP_MAX_RUNTIME_MS > 0 && pumpOn &&
      millis() - pumpStartMs >= (unsigned long)PUMP_MAX_RUNTIME_MS) {
    setPump(false, "SAFETY_TIMEOUT");
  }
}

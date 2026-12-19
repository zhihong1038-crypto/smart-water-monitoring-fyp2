// Copy this file to config.h and fill in your credentials.
// config.h is git-ignored and was NOT included in this source zip.
#pragma once

// ==============================================================================
// Wi-Fi (2.4 GHz only - ESP32-C3 cannot see 5 GHz)
// ==============================================================================
#define WIFI_SSID         "YOUR_WIFI"
#define WIFI_PASSWORD     "YOUR_WIFI_PASSWORD"

// ==============================================================================
// MQTT Broker (NusaDelta)
// ==============================================================================
#define MQTT_HOST         "mqtt.nusadelta.my"
#define MQTT_PORT         1885
#define MQTT_USER         "mqtt4student"
#define MQTT_PASS         "YOUR_MQTT_PASSWORD"

#define MQTT_CLIENT_PREFIX "ESP32C3_Water"

// ==============================================================================
// MQTT Topics
// ==============================================================================
#define TOPIC_STATUS       "water_monitor/esp32_c3/status"
#define TOPIC_TELEMETRY    "water_monitor/esp32_c3/telemetry"
#define TOPIC_FLOW_RATE    "water_monitor/esp32_c3/flow_lpm"
#define TOPIC_TOTAL_VOLUME "water_monitor/esp32_c3/total_liters"
#define TOPIC_PUMP_STATE   "water_monitor/esp32_c3/pump/state"
#define TOPIC_PUMP_SET     "water_monitor/esp32_c3/pump/set"

// ==============================================================================
// Pins (XIAO ESP32C3: D1 = GPIO3, D5 = GPIO7)
// ==============================================================================
#define PIN_FLOW_SENSOR    3
#define PIN_RELAY          7
#define PIN_STATUS_LED     -1

// true = relay triggers on LOW (typical 5V optocoupled module)
#define RELAY_ACTIVE_LOW   true

// ==============================================================================
// Timing & Calibration
// ==============================================================================
// YF-S401: ~5880 pulses per litre
#define PULSES_PER_LITER   5880.0f

// Telemetry publish interval
#define TELEMETRY_MS       2000

// Wi-Fi retry interval
#define WIFI_RETRY_MS      10000

// MQTT retry interval
#define RECONNECT_MS       5000

// Pump safety cut-off (0 = disabled). Manual control only: the pump runs
// until the user turns it off, never on a timer.
#define PUMP_MAX_RUNTIME_MS 0

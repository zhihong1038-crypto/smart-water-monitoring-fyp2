// Copy to config.h and fill in your values. config.h is git-ignored.
#pragma once

// 2.4 GHz Wi-Fi only on ESP32.
#define WIFI_SSID "YOUR_WIFI_SSID"
#define WIFI_PASSWORD "YOUR_WIFI_PASSWORD"

// Base URL of the Laravel backend, no trailing slash.
// Use the LAN IP of the machine running `docker`/`php artisan serve`.
#define API_BASE_URL "http://192.168.1.50:8090/api/v1"

// Token shown once when the device is paired in the dashboard
// (Device & calibration -> Pair device).
#define DEVICE_TOKEN "wtr_replace_with_your_device_token"

// Optional pin overrides (defaults are in the .ino):
// #define FLOW_PIN 27
// #define RELAY_PIN 26
// #define RELAY_ACTIVE_LOW 1
// #define STATUS_LED 2

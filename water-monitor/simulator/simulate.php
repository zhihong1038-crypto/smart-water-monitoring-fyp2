<?php

declare(strict_types=1);

/**
 * Smart Water Monitor - simulator (PHP edition, no extra dependencies).
 *
 * Posts telemetry exactly like the ESP32 firmware, so the Windows build can
 * demo the AI layer without Python or hardware.
 *
 *   php simulator/simulate.php --scenario mixed
 *   php simulator/simulate.php --scenario leak --leak-rate 0.45
 *   php simulator/simulate.php --scenario burst --duration 60
 *
 * Options: --base-url, --token, --scenario, --interval, --duration,
 *          --leak-rate, --seed
 */

const PULSES_PER_LITRE = 5880.0;

$GLOBALS['last_error'] = '';

$options = [
    'base-url' => 'http://localhost:8090/api/v1',
    'token' => 'wtr_demo_device_0001',
    'scenario' => 'mixed',
    'interval' => '5',
    'duration' => '0',
    'leak-rate' => '0.45',
    'seed' => '7',
];

$args = array_slice($argv, 1);

for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];

    if (! str_starts_with($arg, '--')) {
        continue;
    }

    $name = substr($arg, 2);
    $value = true;

    if (str_contains($name, '=')) {
        [$name, $value] = explode('=', $name, 2);
    } elseif (isset($args[$i + 1]) && ! str_starts_with($args[$i + 1], '--')) {
        $value = $args[++$i];
    }

    if (array_key_exists($name, $options)) {
        $options[$name] = $value;
    }
}

$base = rtrim((string) $options['base-url'], '/');
$token = (string) $options['token'];
$scenario = (string) $options['scenario'];
$interval = max(0.5, (float) $options['interval']);
$duration = max(0.0, (float) $options['duration']);
$leakRate = max(0.0, (float) $options['leak-rate']);

mt_srand((int) $options['seed']);

/**
 * @return array<string, mixed>|null
 */
function api(string $method, string $url, string $token, ?array $payload = null): ?array
{
    $ch = curl_init($url);

    $headers = [
        'Authorization: Bearer '.$token,
        'Accept: application/json',
    ];

    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false || $code >= 400) {
        $GLOBALS['last_error'] = $error !== '' ? $error : 'HTTP '.$code;

        return null;
    }

    $decoded = json_decode((string) $body, true);

    return is_array($decoded) ? $decoded : [];
}

function randFloat(float $min, float $max): float
{
    return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
}

/**
 * @return array{0: float, 1: bool, 2: string} flow_lpm, relay_state, label
 */
function scenarioFlow(string $scenario, float $elapsed, float $leakRate, bool $relay): array
{
    $leak = in_array($scenario, ['leak', 'mixed'], true) ? $leakRate : 0.0;

    switch ($scenario) {
        case 'leak':
            return [max($leak, 0.0), false, 'leak'];

        case 'burst':
            return [$relay ? randFloat(10.5, 11.5) : $leak, $relay, 'burst'];

        case 'normal':
            $phase = fmod($elapsed, 120.0);

            return ($relay && $phase < 45)
                ? [randFloat(7.5, 10.5) + $leak, $relay, 'usage']
                : [$leak, $relay, 'idle'];

        case 'mixed':
            $phase = fmod($elapsed, 180.0);
            $using = $relay && ($phase < 35 || ($phase >= 90 && $phase < 120));

            return $using
                ? [randFloat(7.0, 10.0) + $leak, $relay, 'usage']
                : [$leak, $relay, 'idle'];

        default:
            return [0.0, $relay, 'idle'];
    }
}

echo '[sim] base='.$base.' scenario='.$scenario.' token='.substr($token, 0, 18)."...\n";
echo "[sim] Press Ctrl+C to stop.\n";

$started = microtime(true);
$sent = 0;
$failures = 0;
$relay = false;

while (true) {
    $elapsed = microtime(true) - $started;

    if ($duration > 0 && $elapsed > $duration) {
        break;
    }

    $command = api('GET', $base.'/device/command', $token);

    if ($command !== null) {
        $relay = (bool) ($command['relay'] ?? $relay);
        $failures = 0;
    } else {
        $failures++;

        if ($failures === 1) {
            echo "\n[sim] command poll failed: {$GLOBALS['last_error']}\n";
        }
    }

    [$flow, $relayState, $label] = scenarioFlow($scenario, $elapsed, $leakRate, $relay);

    $litres = $flow * $interval / 60.0;

    $reading = [
        'recorded_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'pulses' => (int) round($litres * PULSES_PER_LITRE),
        'litres' => round($litres, 4),
        'flow_lpm' => round($flow, 3),
        'relay_state' => $relayState,
        'rssi' => mt_rand(-70, -52),
        'source' => 'simulator',
    ];

    $response = api('POST', $base.'/telemetry', $token, [
        'firmware_version' => 'sim-php-1.0',
        'readings' => [$reading],
    ]);

    if ($response !== null) {
        $sent++;
        $relay = (bool) ($response['command']['relay'] ?? $relay);

        printf(
            "\r[sim] %-6s flow=%5.2f L/min relay=%-3s sent=%d ",
            $label,
            $flow,
            $relay ? 'ON' : 'OFF',
            $sent
        );
        flush();
    } else {
        echo "\n[sim] telemetry failed: {$GLOBALS['last_error']}\n";
    }

    usleep((int) ($interval * 1_000_000));
}

echo "\n[sim] done - {$sent} readings sent\n";

import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

class ApiException implements Exception {
  ApiException(this.message, [this.status]);

  final String message;
  final int? status;

  bool get isAuthError => status == 401 || status == 403;

  @override
  String toString() => message;
}

double _d(dynamic v) => v is num ? v.toDouble() : double.tryParse('$v') ?? 0;
int _i(dynamic v) => v is num ? v.toInt() : int.tryParse('$v') ?? 0;
bool _b(dynamic v) => v == true || v == 1 || v == '1' || v == 'true';
DateTime? _dt(dynamic v) => v == null ? null : DateTime.tryParse('$v')?.toLocal();

class Forecast {
  Forecast({
    required this.monthToDate,
    required this.dailyAverage,
    required this.projectedDaily,
    required this.projectedMonthEnd,
    required this.limit,
    required this.percentUsed,
    required this.projectedPercent,
    required this.daysToLimit,
    required this.willExceed,
    required this.confidence,
    required this.trend,
  });

  final double monthToDate;
  final double dailyAverage;
  final double projectedDaily;
  final double projectedMonthEnd;
  final double limit;
  final double percentUsed;
  final double projectedPercent;
  final double? daysToLimit;
  final bool willExceed;
  final String confidence;
  final double trend;

  factory Forecast.fromJson(Map<String, dynamic> j) => Forecast(
        monthToDate: _d(j['month_to_date_litres']),
        dailyAverage: _d(j['daily_average_7d']),
        projectedDaily: _d(j['projected_daily_average']),
        projectedMonthEnd: _d(j['projected_month_end_litres']),
        limit: _d(j['monthly_limit_litres']),
        percentUsed: _d(j['percent_used']),
        projectedPercent: _d(j['projected_percent']),
        daysToLimit: j['days_to_limit'] == null ? null : _d(j['days_to_limit']),
        willExceed: _b(j['will_exceed']),
        confidence: '${j['confidence'] ?? 'low'}',
        trend: _d(j['trend_litres_per_day']),
      );
}

class UnitSummary {
  UnitSummary({
    required this.id,
    required this.name,
    required this.code,
    required this.todayLitres,
    required this.monthToDate,
    required this.limit,
    required this.percentUsed,
    required this.flowLpm,
    required this.online,
    required this.activeAlerts,
    this.forecast,
    this.resident,
    this.warningPercent = 75,
    this.leakThreshold = 0.3,
    this.continuousMinutes = 15,
    this.nightStart = '00:00',
    this.nightEnd = '05:00',
    this.autoShutoff = true,
    this.aiEnabled = true,
  });

  final int id;
  final String name;
  final String code;
  final double todayLitres;
  final double monthToDate;
  final double limit;
  final double percentUsed;
  final double flowLpm;
  final bool online;
  final int activeAlerts;
  final Forecast? forecast;
  final String? resident;
  final int warningPercent;
  final double leakThreshold;
  final int continuousMinutes;
  final String nightStart;
  final String nightEnd;
  final bool autoShutoff;
  final bool aiEnabled;

  factory UnitSummary.fromJson(Map<String, dynamic> j, {Forecast? forecast}) {
    final f = forecast ?? (j['forecast'] is Map<String, dynamic> ? Forecast.fromJson(j['forecast']) : null);
    return UnitSummary(
      id: _i(j['unit_id'] ?? j['id']),
      name: '${j['name'] ?? 'Unit'}',
      code: '${j['code'] ?? ''}',
      todayLitres: _d(j['today_litres']),
      monthToDate: _d(j['month_to_date_litres']),
      limit: _d(j['monthly_limit_litres']),
      percentUsed: _d(j['percent_used']),
      flowLpm: _d(j['current_flow_lpm']),
      online: _b(j['is_online']),
      activeAlerts: _i(j['active_alerts']),
      forecast: f,
      resident: j['resident'] is String ? j['resident'] as String : null,
      warningPercent: _i(j['warning_percent'] ?? 75),
      leakThreshold: _d(j['leak_threshold_lpm'] ?? 0.3),
      continuousMinutes: _i(j['continuous_flow_minutes'] ?? 15),
      nightStart: '${j['night_start'] ?? '00:00'}'.substring(0, 5),
      nightEnd: '${j['night_end'] ?? '05:00'}'.substring(0, 5),
      autoShutoff: _b(j['auto_shutoff_enabled'] ?? true),
      aiEnabled: _b(j['ai_enabled'] ?? true),
    );
  }
}

class DashboardData {
  DashboardData({required this.units, required this.activeAlerts, this.tariff = 2.16});

  final List<UnitSummary> units;
  final int activeAlerts;
  final double tariff;

  factory DashboardData.fromJson(Map<String, dynamic> j) => DashboardData(
        units: ((j['units'] as List?) ?? const [])
            .whereType<Map<String, dynamic>>()
            .map((e) => UnitSummary.fromJson(e))
            .toList(),
        activeAlerts: _i(j['active_alerts']),
        tariff: _d(j['tariff_rm_per_m3'] ?? 2.16),
      );
}

class FlowPoint {
  FlowPoint(this.time, this.flow);
  final DateTime time;
  final double flow;
}

class DailyPoint {
  DailyPoint(this.date, this.litres, this.peak, this.leak);
  final DateTime date;
  final double litres;
  final double peak;
  final double leak;
}

class LiveState {
  LiveState({
    required this.flow,
    required this.relayOn,
    required this.online,
    required this.ageSeconds,
    required this.lastSeen,
    this.simScale = 1,
    this.serial,
    this.desiredRelay,
  });

  final double flow;
  final bool relayOn;
  final bool online;
  final int? ageSeconds;
  final DateTime? lastSeen;
  final double simScale;
  final String? serial;
  final bool? desiredRelay;

  factory LiveState.fromJson(Map<String, dynamic> j) {
    final last = j['last_reading'];
    return LiveState(
      flow: _d(j['current_flow_lpm']),
      relayOn: _b(j['relay_state']),
      online: _b(j['is_online']),
      ageSeconds: last is Map ? _i(last['age_seconds']) : null,
      lastSeen: _dt(j['last_seen_at']),
      simScale: _d(j['sim_scale'] ?? 1),
      serial: j['serial_number'] as String?,
      desiredRelay: j['desired_relay_state'] == null ? null : _b(j['desired_relay_state']),
    );
  }
}

class AlertItem {
  AlertItem({
    required this.id,
    required this.type,
    required this.severity,
    required this.status,
    required this.message,
    this.detectedAt,
    this.estimatedCost,
    this.peakLpm,
    this.unitName,
    this.autoShutoff = false,
  });

  final int id;
  final String type;
  final String severity;
  final String status;
  final String message;
  final DateTime? detectedAt;
  final double? estimatedCost;
  final double? peakLpm;
  final String? unitName;
  final bool autoShutoff;

  bool get isActive => status == 'active';

  factory AlertItem.fromJson(Map<String, dynamic> j) {
    final unit = j['sub_unit'];
    final meta = j['meta'];
    return AlertItem(
      id: _i(j['id']),
      type: '${j['type'] ?? 'alert'}',
      severity: '${j['severity'] ?? 'warning'}',
      status: '${j['status'] ?? 'active'}',
      message: '${j['message'] ?? ''}',
      detectedAt: _dt(j['detected_at']),
      estimatedCost: j['estimated_cost'] == null ? null : _d(j['estimated_cost']),
      peakLpm: j['peak_lpm'] == null ? null : _d(j['peak_lpm']),
      unitName: unit is Map ? '${unit['name'] ?? ''}' : null,
      autoShutoff: meta is Map && _b(meta['auto_shutoff']),
    );
  }
}

/// State of a running leak demonstration (two timed phases).
class PumpTestState {
  PumpTestState({
    required this.phase,
    required this.secondsLeft,
    required this.phaseEndsAt,
    required this.endsAt,
    required this.normalSeconds,
    required this.leakSeconds,
  });

  final String phase; // normal | leak | finished
  final int secondsLeft;
  final DateTime? phaseEndsAt;
  final DateTime? endsAt;
  final int normalSeconds;
  final int leakSeconds;

  bool get isRunning => phase == 'normal' || phase == 'leak';
  bool get isLeakPhase => phase == 'leak';

  factory PumpTestState.fromJson(Map<String, dynamic> j) => PumpTestState(
        phase: '${j['phase'] ?? 'finished'}',
        secondsLeft: _i(j['seconds_left']),
        phaseEndsAt: _dt(j['phase_ends_at']),
        endsAt: _dt(j['ends_at']),
        normalSeconds: _i(j['normal_seconds']),
        leakSeconds: _i(j['leak_seconds']),
      );
}

class UnitDetail {
  UnitDetail({
    required this.unit,
    required this.forecast,
    required this.live,
    required this.series,
    required this.daily,
    required this.alerts,
    this.insight,
    this.test,
    this.tariff = 2.16,
  });

  final UnitSummary unit;
  final Forecast? forecast;
  final LiveState live;
  final List<FlowPoint> series;
  final List<DailyPoint> daily;
  final List<AlertItem> alerts;
  final AiInsight? insight;
  final PumpTestState? test;
  final double tariff;

  factory UnitDetail.fromJson(Map<String, dynamic> j) {
    final forecast = j['forecast'] is Map<String, dynamic>
        ? Forecast.fromJson(j['forecast'])
        : null;
    return UnitDetail(
      unit: UnitSummary.fromJson(
        (j['unit'] as Map?)?.cast<String, dynamic>() ?? const {},
        forecast: forecast,
      ),
      forecast: forecast,
      live: LiveState.fromJson((j['live'] as Map?)?.cast<String, dynamic>() ?? const {}),
      series: ((j['series'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => FlowPoint(_dt(e['t']) ?? DateTime.now(), _d(e['flow_lpm'])))
          .toList(),
      daily: ((j['daily'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => DailyPoint(
                _dt(e['date']) ?? DateTime.now(),
                _d(e['litres']),
                _d(e['peak_lpm']),
                _d(e['leak_litres']),
              ))
          .toList(),
      alerts: ((j['alerts'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(AlertItem.fromJson)
          .toList(),
      insight: j['insight'] is Map<String, dynamic> ? AiInsight.fromJson(j['insight'] as Map<String, dynamic>) : null,
      test: j['test'] is Map<String, dynamic> ? PumpTestState.fromJson(j['test'] as Map<String, dynamic>) : null,
      tariff: _d(j['tariff_rm_per_m3'] ?? 2.16),
    );
  }
}

class Anomaly {
  Anomaly(this.title, this.evidence, this.action);
  final String title;
  final String evidence;
  final String action;
}

class AiInsight {
  AiInsight({
    required this.source,
    required this.risk,
    required this.headline,
    required this.forecastComment,
    required this.anomalies,
    required this.recommendations,
    required this.wasteRm,
    required this.confidence,
    this.model,
  });

  final String source;
  final String risk;
  final String headline;
  final String forecastComment;
  final List<Anomaly> anomalies;
  final List<String> recommendations;
  final double wasteRm;
  final double confidence;
  final String? model;

  factory AiInsight.fromJson(Map<String, dynamic> j) {
    final p = (j['payload'] as Map?)?.cast<String, dynamic>() ?? const {};
    return AiInsight(
      source: '${j['source'] ?? 'rules'}',
      model: j['model'] as String?,
      risk: '${p['risk_level'] ?? 'low'}',
      headline: '${p['headline'] ?? ''}',
      forecastComment: '${p['forecast_comment'] ?? ''}',
      anomalies: ((p['anomalies'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => Anomaly(
                '${e['title'] ?? 'Anomaly'}',
                '${e['evidence'] ?? ''}',
                '${e['action'] ?? ''}',
              ))
          .toList(),
      recommendations: ((p['recommendations'] as List?) ?? const []).map((e) => '$e').toList(),
      wasteRm: _d(p['estimated_waste_rm']),
      confidence: _d(p['confidence']),
    );
  }
}

class ApiClient {
  ApiClient({required this.baseUrl, this.token});

  final String baseUrl;
  String? token;

  Uri _uri(String path) => Uri.parse('$baseUrl/api/v1$path');

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<dynamic> _send(String method, String path, {Object? body, Duration? timeout}) async {
    try {
      late http.Response res;
      final uri = _uri(path);
      final encoded = body == null ? null : jsonEncode(body);

      res = switch (method) {
        'GET' => await http.get(uri, headers: _headers).timeout(const Duration(seconds: 20)),
        'POST' => await http.post(uri, headers: _headers, body: encoded).timeout(timeout ?? const Duration(seconds: 30)),
        'PUT' => await http.put(uri, headers: _headers, body: encoded).timeout(const Duration(seconds: 20)),
        'DELETE' => await http.delete(uri, headers: _headers, body: encoded).timeout(const Duration(seconds: 20)),
        _ => throw ApiException('Unsupported method'),
      };

      final decoded = res.body.isEmpty ? null : jsonDecode(res.body);

      if (res.statusCode == 401 || res.statusCode == 403) {
        throw ApiException('Your session expired. Sign in again.', res.statusCode);
      }
      if (res.statusCode >= 400) {
        throw ApiException(_errorMessage(decoded, res.statusCode), res.statusCode);
      }

      return decoded;
    } on TimeoutException {
      throw ApiException('The server took too long. Check the address and Wi-Fi.');
    } on http.ClientException {
      throw ApiException('Cannot reach $baseUrl. Is the server running and on the same Wi-Fi?');
    } on FormatException {
      throw ApiException('The server returned an unexpected response.');
    }
  }

  String _errorMessage(dynamic body, int status) {
    if (body is Map) {
      final message = body['message'];
      if (message is String && message.isNotEmpty) return message;
      final errors = body['errors'];
      if (errors is Map) {
        for (final value in errors.values) {
          if (value is List && value.isNotEmpty) return '${value.first}';
        }
      }
    }
    return switch (status) {
      404 => 'Not found. Update the backend to the latest build.',
      419 => 'Security token expired. Try again.',
      429 => 'Too many attempts. Wait a minute.',
      _ => 'Request failed ($status).',
    };
  }

  Future<bool> health() async {
    try {
      final res = await http
          .get(Uri.parse('$baseUrl/up'), headers: const {'Accept': 'text/plain'})
          .timeout(const Duration(seconds: 8));
      return res.statusCode == 200;
    } catch (_) {
      return false;
    }
  }

  Future<({String token, Map<String, dynamic> user})> login(String email, String password) async {
    final data = await _send('POST', '/auth/login', body: {
      'email': email,
      'password': password,
      'device_name': 'android',
    }) as Map<String, dynamic>;

    return (
      token: '${data['token']}',
      user: (data['user'] as Map?)?.cast<String, dynamic>() ?? const {},
    );
  }

  Future<DashboardData> dashboard() async {
    final data = await _send('GET', '/dashboard') as Map<String, dynamic>;
    return DashboardData.fromJson(data);
  }

  Future<UnitDetail> unit(int id) async {
    final data = await _send('GET', '/units/$id') as Map<String, dynamic>;
    return UnitDetail.fromJson(data);
  }

  Future<List<AlertItem>> alerts() async {
    final data = await _send('GET', '/alerts') as Map<String, dynamic>;
    return ((data['alerts'] as List?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(AlertItem.fromJson)
        .toList();
  }

  Future<void> acknowledge(int alertId) async {
    await _send('POST', '/alerts/$alertId/acknowledge');
  }

  Future<void> relay(int unitId, bool on) async {
    await _send('POST', '/units/$unitId/relay', body: {'state': on});
  }

  Future<AiInsight> analyze(int unitId) async {
    final data = await _send('POST', '/units/$unitId/ai/analyze', timeout: const Duration(seconds: 75)) as Map<String, dynamic>;
    return AiInsight.fromJson(data);
  }

  Future<String> chat(int unitId, String question) async {
    final data = await _send('POST', '/units/$unitId/ai/chat', body: {'question': question}, timeout: const Duration(seconds: 75))
        as Map<String, dynamic>;
    return '${data['answer'] ?? 'No answer.'}';
  }

  Future<void> updateSettings(int unitId, Map<String, dynamic> values) async {
    await _send('PUT', '/units/$unitId/settings', body: values);
  }

  Future<Map<String, dynamic>> updateProfile({required String name, String? phone}) async {
    final data = await _send('PUT', '/profile', body: {
      'name': name,
      'phone': ?phone,
    }) as Map<String, dynamic>;

    return (data['user'] as Map?)?.cast<String, dynamic>() ?? {};
  }

  Future<void> updateResident(int unitId, String name) async {
    await _send('PUT', '/units/$unitId/resident', body: {'name': name});
  }

  Future<PumpTestState> startTest(int unitId, int minutes) async {
    final data = await _send('POST', '/units/$unitId/test', body: {'minutes': minutes}) as Map<String, dynamic>;
    return PumpTestState.fromJson((data['test'] as Map).cast<String, dynamic>());
  }

  Future<void> stopTest(int unitId) async {
    await _send('DELETE', '/units/$unitId/test');
  }

  /// Downloads the unit's daily CSV report. Returns the bytes and the filename
  /// the server suggests in Content-Disposition.
  Future<({Uint8List bytes, String filename})> exportCsv(int unitId) async {
    try {
      final res = await http.get(
        _uri('/units/$unitId/export'),
        headers: {
          'Accept': 'text/csv',
          if (token != null) 'Authorization': 'Bearer $token',
        },
      ).timeout(const Duration(seconds: 30));

      if (res.statusCode == 401 || res.statusCode == 403) {
        throw ApiException('Your session expired. Sign in again.', res.statusCode);
      }
      if (res.statusCode >= 400) {
        throw ApiException('Export failed (${res.statusCode}).', res.statusCode);
      }

      final disposition = res.headers['content-disposition'] ?? '';
      final match = RegExp(r'filename="?([^";]+)"?').firstMatch(disposition);
      final filename = match?.group(1) ?? 'water-report-$unitId.csv';

      return (bytes: res.bodyBytes, filename: filename);
    } on TimeoutException {
      throw ApiException('The server took too long. Check the address and Wi-Fi.');
    } on http.ClientException {
      throw ApiException('Cannot reach $baseUrl. Is the server running and on the same Wi-Fi?');
    }
  }
}

class Session extends ChangeNotifier {
  Session._();

  static final Session I = Session._();
  static const defaultServer = 'https://water-monitor.nusadelta.my';

  /// Old server hosts that no longer resolve. A saved URL pointing at one of
  /// these is replaced with [defaultServer] on launch so the app keeps working
  /// after an update instead of being stuck on a dead domain.
  static const legacyServers = <String>[
    'water-monitor.nusadeltamqtt.online',
  ];

  String _baseUrl = defaultServer;
  bool _onboarded = false;
  String? _token;
  Map<String, dynamic>? _user;

  String get baseUrl => _baseUrl;
  bool get onboarded => _onboarded;
  String? get token => _token;
  Map<String, dynamic>? get user => _user;
  bool get isLoggedIn => _token != null;
  String get userName => '${_user?['name'] ?? 'there'}';

  ApiClient? _debugApi;

  ApiClient get api => _debugApi ?? ApiClient(baseUrl: _baseUrl, token: _token);

  @visibleForTesting
  set debugApi(ApiClient? client) => _debugApi = client;

  @visibleForTesting
  void debugSetUser(Map<String, dynamic> user) => _user = user;

  static String normaliseUrl(String raw) {
    var url = raw.trim();
    if (url.isEmpty) return defaultServer;
    if (!url.startsWith('http://') && !url.startsWith('https://')) url = 'http://$url';

    while (url.endsWith('/')) {
      url = url.substring(0, url.length - 1);
    }

    // Accept a pasted web page or API path, e.g. .../login or .../api/v1.
    for (final suffix in const ['/login', '/dashboard', '/api/v1']) {
      if (url.endsWith(suffix)) {
        url = url.substring(0, url.length - suffix.length);
      }
    }

    while (url.endsWith('/')) {
      url = url.substring(0, url.length - 1);
    }

    return url;
  }

  Future<void> load() async {
    final p = await SharedPreferences.getInstance();
    final saved = p.getString('base_url');
    if (saved == null || legacyServers.any((host) => saved.contains(host))) {
      _baseUrl = defaultServer;
      await p.setString('base_url', defaultServer);
    } else {
      _baseUrl = saved;
    }
    _onboarded = p.getBool('onboarded') ?? false;
    _token = p.getString('token');
    final raw = p.getString('user');
    if (raw != null) {
      try {
        _user = (jsonDecode(raw) as Map).cast<String, dynamic>();
      } catch (_) {
        _user = null;
      }
    }
  }

  Future<void> setServer(String url) async {
    _baseUrl = normaliseUrl(url);
    _onboarded = true;
    final p = await SharedPreferences.getInstance();
    await p.setString('base_url', _baseUrl);
    await p.setBool('onboarded', true);
    notifyListeners();
  }

  Future<void> setAuth(String token, Map<String, dynamic> user) async {
    _token = token;
    _user = user;
    final p = await SharedPreferences.getInstance();
    await p.setString('token', token);
    await p.setString('user', jsonEncode(user));
    notifyListeners();
  }

  /// Update the cached profile without rebuilding the whole app.
  Future<void> setUserLocal(Map<String, dynamic> user) async {
    _user = user;
    final p = await SharedPreferences.getInstance();
    await p.setString('user', jsonEncode(user));
  }

  Future<void> logout() async {
    _token = null;
    _user = null;
    final p = await SharedPreferences.getInstance();
    await p.remove('token');
    await p.remove('user');
    notifyListeners();
  }

  /// Returns to the connect screen and clears the session.
  Future<void> beginServerChange() async {
    _onboarded = false;
    _token = null;
    _user = null;
    final p = await SharedPreferences.getInstance();
    await p.setBool('onboarded', false);
    await p.remove('token');
    await p.remove('user');
    notifyListeners();
  }
}

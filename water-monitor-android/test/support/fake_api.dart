import 'package:water_monitor/api.dart';

/// Canned API used by the golden tests. No network, no plugins.
class FakeApi extends ApiClient {
  FakeApi() : super(baseUrl: 'http://fake.local');

  static final _now = DateTime.now();

  static final Forecast _forecast = Forecast(
    monthToDate: 6704,
    dailyAverage: 292,
    projectedDaily: 293,
    projectedMonthEnd: 9045,
    limit: 12000,
    percentUsed: 55.9,
    projectedPercent: 75.4,
    daysToLimit: 12.3,
    willExceed: false,
    confidence: 'high',
    trend: 6.2,
  );

  static final List<UnitSummary> _units = [
    UnitSummary(
      id: 1,
      name: 'A-01-01',
      code: 'A101',
      todayLitres: 41.7,
      monthToDate: 6704,
      limit: 12000,
      percentUsed: 55.9,
      flowLpm: 0.45,
      online: true,
      activeAlerts: 1,
      forecast: _forecast,
      resident: 'Nurul Izzah',
      warningPercent: 75,
      leakThreshold: 0.3,
    ),
    UnitSummary(
      id: 2,
      name: 'A-01-02',
      code: 'A102',
      todayLitres: 96.4,
      monthToDate: 7056,
      limit: 9000,
      percentUsed: 78.4,
      flowLpm: 3.2,
      online: true,
      activeAlerts: 1,
      forecast: Forecast(
        monthToDate: 7056,
        dailyAverage: 240,
        projectedDaily: 250,
        projectedMonthEnd: 9056,
        limit: 9000,
        percentUsed: 78.4,
        projectedPercent: 100.6,
        daysToLimit: 7.8,
        willExceed: true,
        confidence: 'high',
        trend: 3.1,
      ),
      warningPercent: 75,
      leakThreshold: 0.3,
    ),
    UnitSummary(
      id: 3,
      name: 'B-02-01',
      code: 'B201',
      todayLitres: 0,
      monthToDate: 4210,
      limit: 15000,
      percentUsed: 28.1,
      flowLpm: 0,
      online: false,
      activeAlerts: 0,
      forecast: Forecast(
        monthToDate: 4210,
        dailyAverage: 180,
        projectedDaily: 180,
        projectedMonthEnd: 7300,
        limit: 15000,
        percentUsed: 28.1,
        projectedPercent: 48.7,
        daysToLimit: 59,
        willExceed: false,
        confidence: 'medium',
        trend: 0,
      ),
      warningPercent: 75,
      leakThreshold: 0.3,
    ),
  ];

  static final List<AlertItem> _alerts = [
    AlertItem(
      id: 1,
      type: 'continuous_leak',
      severity: 'critical',
      status: 'active',
      message: 'Continuous 0.45 L/min flow with the relay OFF — possible leak on the outlet line.',
      detectedAt: _now.subtract(const Duration(minutes: 12)),
      estimatedCost: 1.87,
      peakLpm: 0.62,
      unitName: 'A-01-01',
      autoShutoff: true,
    ),
    AlertItem(
      id: 2,
      type: 'budget_warning',
      severity: 'warning',
      status: 'active',
      message: '78.4% of the monthly budget already used.',
      detectedAt: _now.subtract(const Duration(hours: 6)),
      unitName: 'A-01-02',
    ),
  ];

  static final AiInsight _insight = AiInsight(
    source: 'deepseek',
    model: 'deepseek-flash',
    risk: 'critical',
    headline: 'Leak alert active; usage is inside budget',
    forecastComment:
        'Month-to-date 6,704 L is 55.9% of the 12,000 L limit; projected month-end 9,045 L (75.4%) with 3 days left.',
    anomalies: [
      Anomaly(
        'Continuous leak with relay off',
        'Active critical alert: 0.45 L/min flow with the relay OFF, estimated 864 L lost.',
        'Inspect the outlet line and close the isolation valve until repaired.',
      ),
    ],
    recommendations: [
      'Dispatch a technician to fix the outlet-line leak.',
      'Re-check flow after repair to confirm it drops below 0.3 L/min.',
    ],
    wasteRm: 1.87,
    confidence: 0.86,
  );

  static List<FlowPoint> get _series {
    final points = <FlowPoint>[];
    for (var i = 47; i >= 0; i--) {
      final time = _now.subtract(Duration(minutes: i * 30));
      double flow = 0;
      if (i == 40 || i == 41) flow = 5.8;
      if (i == 30) flow = 3.4;
      if (i == 20 || i == 21) flow = 6.2;
      if (i <= 8) flow = 0.45;
      points.add(FlowPoint(time, flow));
    }
    return points;
  }

  static List<DailyPoint> get _daily {
    return List.generate(30, (i) {
      final date = _now.subtract(Duration(days: 29 - i));
      final base = 190.0 + (i % 7 == 0 ? 80 : 0) + (i % 5 == 0 ? 45 : 0);
      return DailyPoint(date, base, 5.5, i > 20 ? 40 : 0);
    });
  }

  @override
  Future<DashboardData> dashboard() async => DashboardData(units: _units, activeAlerts: 2);

  @override
  Future<UnitDetail> unit(int id) async {
    final unit = _units.firstWhere((u) => u.id == id, orElse: () => _units.first);

    return UnitDetail(
      unit: unit,
      forecast: unit.forecast,
      live: LiveState(
        serial: unit.id == 1 ? 'esp32_c3' : 'WTR-ESP32-0002',
        desiredRelay: false,
        flow: unit.flowLpm,
        relayOn: unit.flowLpm > 1,
        online: unit.online,
        ageSeconds: unit.online ? 4 : 7200,
        lastSeen: unit.online ? _now.subtract(const Duration(seconds: 4)) : _now.subtract(const Duration(hours: 2)),
      ),
      series: unit.online ? _series : const [],
      daily: _daily,
      alerts: _alerts.where((a) => a.unitName == unit.name).toList(),
      insight: _insight,
    );
  }

  @override
  Future<List<AlertItem>> alerts() async => _alerts;

  @override
  Future<void> acknowledge(int alertId) async {}

  @override
  Future<void> relay(int unitId, bool on) async {}

  @override
  Future<AiInsight> analyze(int unitId) async => _insight;

  @override
  Future<String> chat(int unitId, String question) async =>
      'A-01-01 has used 6,704 L of its 12,000 L budget (55.9%). The active leak is 0.45 L/min, '
      'about 648 L/day. Close the isolation valve and re-run the analysis after the repair.';

  @override
  Future<void> updateSettings(int unitId, Map<String, dynamic> values) async {}
}

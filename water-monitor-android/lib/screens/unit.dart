import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';

const _shareChannel = MethodChannel('com.aquasense.water_monitor/share');

class UnitDetailScreen extends StatefulWidget {
  const UnitDetailScreen({super.key, required this.unitId, required this.initialName});

  final int unitId;
  final String initialName;

  @override
  State<UnitDetailScreen> createState() => _UnitDetailScreenState();
}

class _UnitDetailScreenState extends State<UnitDetailScreen> {
  UnitDetail? _detail;
  String? _error;
  bool _relayBusy = false;
  bool _exportBusy = false;
  bool _testBusy = false;
  bool _aiBusy = false;
  String? _aiError;
  AiInsight? _insight;
  int? _busyAlertId;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 5), (_) => _load(silent: true));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    try {
      final detail = await Session.I.api.unit(widget.unitId);
      if (!mounted) return;
      setState(() {
        _detail = detail;
        _error = null;
        _insight ??= detail.insight;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isAuthError) {
        _timer?.cancel();
        await Session.I.logout();
        return;
      }
      setState(() {
        if (!silent || _detail == null) _error = e.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        if (!silent || _detail == null) _error = 'Could not load this unit.';
      });
    }
  }

  Future<void> _exportCsv() async {
    if (_exportBusy) return;
    setState(() => _exportBusy = true);

    try {
      final csv = await Session.I.api.exportCsv(widget.unitId);
      await _shareChannel.invokeMethod<String>('shareCsv', {
        'filename': csv.filename,
        'mime': 'text/csv',
        'bytes': csv.bytes,
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } on PlatformException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.message ?? 'Could not open the share sheet.')),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Could not export the CSV. Try again.')));
    } finally {
      if (mounted) setState(() => _exportBusy = false);
    }
  }

  Future<void> _startTest(int minutes) async {
    if (_testBusy) return;
    setState(() => _testBusy = true);
    try {
      await Session.I.api.startTest(widget.unitId, minutes);
      await _load(silent: true);
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
    } finally {
      if (mounted) setState(() => _testBusy = false);
    }
  }

  Future<void> _stopTest() async {
    if (_testBusy) return;
    setState(() => _testBusy = true);
    try {
      await Session.I.api.stopTest(widget.unitId);
      await _load(silent: true);
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
    } finally {
      if (mounted) setState(() => _testBusy = false);
    }
  }

  Future<void> _toggleRelay() async {
    final detail = _detail;
    if (detail == null || _relayBusy) return;

    final next = !(detail.live.desiredRelay ?? detail.live.relayOn);
    setState(() => _relayBusy = true);

    try {
      await Session.I.api.relay(widget.unitId, next);
      await _load(silent: true);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Pump commanded ${next ? 'ON' : 'OFF'}. The node applies it on its next poll.')),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _relayBusy = false);
    }
  }

  Future<void> _analyze() async {
    if (_aiBusy) return;
    setState(() {
      _aiBusy = true;
      _aiError = null;
    });

    try {
      final insight = await Session.I.api.analyze(widget.unitId);
      if (!mounted) return;
      setState(() => _insight = insight);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _aiError = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _aiError = 'The analysis failed.');
    } finally {
      if (mounted) setState(() => _aiBusy = false);
    }
  }

  Future<void> _acknowledge(AlertItem alert) async {
    setState(() => _busyAlertId = alert.id);
    try {
      await Session.I.api.acknowledge(alert.id);
      await _load(silent: true);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Alert acknowledged.')));
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _busyAlertId = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = _detail;

    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(detail?.unit.name ?? widget.initialName, style: ui(size: 16, weight: FontWeight.w600)),
            if (detail != null && detail.unit.code.isNotEmpty)
              Text(detail.unit.code, style: ui(size: 10.5, color: Palette.faint)),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Export CSV',
            onPressed: _exportBusy ? null : _exportCsv,
            icon: _exportBusy
                ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                : const Icon(Icons.download_outlined, size: 21, color: Palette.muted),
          ),
          IconButton(
            tooltip: 'Refresh',
            onPressed: () => _load(),
            icon: const Icon(Icons.refresh, size: 20, color: Palette.muted),
          ),
          const SizedBox(width: Space.sm),
        ],
      ),
      body: detail == null
          ? ListView(
              padding: const EdgeInsets.all(Space.lg),
              children: [
                if (_error != null) ErrorState(message: _error!, onRetry: _load),
                if (_error == null) ...[
                  const AppSkeleton(height: 320, radius: 20),
                  const SizedBox(height: Space.lg),
                  const AppSkeleton(height: 120, radius: 20),
                ],
              ],
            )
          : RefreshIndicator(
              onRefresh: () => _load(silent: true),
              color: Palette.aqua,
              backgroundColor: Palette.raised,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(Space.lg, Space.sm, Space.lg, Space.xxl),
                children: [
                  _livePanel(detail),
                  if (Session.I.user?['role'] == 'houseowner') ...[
                    const SizedBox(height: Space.md),
                    _LeakTestCard(
                      test: detail.test,
                      busy: _testBusy,
                      onStart: _startTest,
                      onStop: _stopTest,
                    ),
                  ],
                  const SizedBox(height: Space.md),
                  _metricsPanel(detail),
                  const SizedBox(height: Space.md),
                  _budgetPanel(detail),
                  const SizedBox(height: Space.md),
                  _forecastPanel(detail),
                  const SizedBox(height: Space.md),
                  _charts(detail),
                  const SizedBox(height: Space.md),
                  _aiPanel(detail),
                  const SizedBox(height: Space.md),
                  _alertsPanel(detail),
                  if (_error != null) ...[
                    const SizedBox(height: Space.md),
                    ErrorState(message: _error!, onRetry: _load),
                  ],
                ],
              ),
            ),
    );
  }

  Widget _livePanel(UnitDetail detail) {
    final live = detail.live;
    final relay = live.relayOn;
    final pending = live.desiredRelay != null && live.desiredRelay != live.relayOn;
    final gaugeMax = math.max(8.0, live.flow * 1.2);

    return AppPanel(
      padding: const EdgeInsets.fromLTRB(Space.lg, Space.lg, Space.lg, Space.sm),
      child: Column(
        children: [
          Row(
            children: [
              Text('LIVE FLOW', style: ui(size: 10, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.2)),
              const Spacer(),
              StatusDot(online: live.online, label: live.online ? 'sensor online' : 'sensor offline'),
            ],
          ),
          const SizedBox(height: Space.xs),
          FlowGauge(
            value: live.flow,
            max: gaugeMax,
            size: 238,
            center: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  fmt(live.flow, decimals: 2),
                  style: figure(size: 48, weight: FontWeight.w600, letterSpacing: -1.8),
                ),
                Text('L/min', style: ui(size: 11, color: Palette.muted)),
                const SizedBox(height: Space.sm),
                Pill(
                  text: relay ? 'pump on' : 'pump off',
                  color: relay ? Palette.aqua : Palette.muted,
                  icon: Icons.bolt,
                ),
              ],
            ),
          ),
          const SizedBox(height: Space.xs),
          const Divider(),
          Row(
            children: [
              const Icon(Icons.power_settings_new, size: 17, color: Palette.muted),
              const SizedBox(width: Space.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Pump / relay', style: ui(size: 13, weight: FontWeight.w600)),
                    Text(
                      pending ? 'Command sent — waiting for the device' : 'Applies on the node\'s next poll',
                      style: ui(size: 10, color: pending ? Palette.amber : Palette.faint),
                    ),
                  ],
                ),
              ),
              if (_relayBusy)
                const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2))
              else
                Switch(value: relay, onChanged: (_) => _toggleRelay()),
            ],
          ),
          Row(
            children: [
              Text('Last reading ${relative(live.lastSeen)}', style: ui(size: 10, color: Palette.faint)),
              const Spacer(),
              Text('DEVICE ${live.serial ?? (detail.unit.code.isEmpty ? '—' : detail.unit.code)}', style: mono(size: 9.5, color: Palette.faint)),
              if (live.simScale > 1) ...[
                const SizedBox(width: 6),
                Text('· SIM ×${fmt(live.simScale, decimals: 1)}', style: mono(size: 9.5, color: Palette.aqua)),
              ],
            ],
          ),
          const SizedBox(height: Space.sm),
        ],
      ),
    );
  }

  Widget _metricsPanel(UnitDetail detail) {
    final f = detail.forecast;
    final tariff = detail.tariff;
    final bill = (f?.monthToDate ?? detail.unit.monthToDate) / 1000 * tariff;
    final projectedBill = (f?.projectedMonthEnd ?? 0) / 1000 * tariff;

    return AppPanel(
      child: Column(
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: MetricTile(label: 'Used today', value: fmt(detail.unit.todayLitres), unit: 'L')),
              _vLine(),
              Expanded(
                child: MetricTile(
                  label: 'Month to date',
                  value: fmt(f?.monthToDate ?? detail.unit.monthToDate),
                  unit: 'L',
                ),
              ),
            ],
          ),
          const SizedBox(height: Space.lg),
          const Divider(),
          const SizedBox(height: Space.lg),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: MetricTile(
                  label: 'Projected month end',
                  value: fmt(f?.projectedMonthEnd ?? 0),
                  unit: 'L',
                  accent: (f?.willExceed ?? false) ? Palette.rose : Palette.text,
                  footnote: '${fmt(f?.projectedPercent ?? 0)}% of limit',
                ),
              ),
              _vLine(),
              Expanded(
                child: MetricTile(
                  label: 'Est. bill',
                  value: 'RM ${bill.toStringAsFixed(2)}',
                  footnote: 'proj RM ${projectedBill.toStringAsFixed(2)}',
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _vLine() => Container(width: 1, height: 44, color: Palette.lineSoft, margin: const EdgeInsets.symmetric(horizontal: Space.md));

  Widget _budgetPanel(UnitDetail detail) {
    final f = detail.forecast;
    final percent = f?.percentUsed ?? detail.unit.percentUsed;
    final limit = f?.limit ?? detail.unit.limit;
    final warning = detail.unit.warningPercent;

    return AppPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const SectionLabel('Monthly budget'),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(fmt(f?.monthToDate ?? detail.unit.monthToDate), style: figure(size: 17, weight: FontWeight.w600)),
              Text(' L', style: ui(size: 11, color: Palette.muted)),
              const Spacer(),
              Text('of ${fmt(limit)} L', style: ui(size: 11, color: Palette.muted)),
            ],
          ),
          const SizedBox(height: Space.sm),
          BudgetBar(percent: percent, warningPercent: warning),
          const SizedBox(height: Space.sm),
          Row(
            children: [
              Text('Warning at $warning%', style: ui(size: 10, color: Palette.faint)),
              const Spacer(),
              Text('${fmt(percent)}% used', style: ui(size: 10, color: Palette.faint)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _forecastPanel(UnitDetail detail) {
    final f = detail.forecast;
    if (f == null) return const SizedBox.shrink();

    final risk = f.willExceed ? 'high' : (f.percentUsed >= 75 ? 'medium' : 'low');
    final days = DateTime.now().day;
    final daysInMonth = DateTime(DateTime.now().year, DateTime.now().month + 1, 0).day;

    return AppPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(child: SectionLabel('Forecast')),
              Pill(text: risk, color: riskColor(risk)),
            ],
          ),
          Text('Projected month end', style: ui(size: 10.5, color: Palette.faint)),
          const SizedBox(height: 2),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(fmt(f.projectedMonthEnd), style: figure(size: 30, weight: FontWeight.w600, letterSpacing: -0.8)),
              const SizedBox(width: 4),
              Text('L', style: ui(size: 12, color: Palette.muted)),
            ],
          ),
          const SizedBox(height: Space.sm),
          Text(
            'At ${fmt(f.projectedDaily)} L/day, ${daysInMonth - days} days remain. '
            'Projection is ${fmt(f.projectedPercent)}% of the ${fmt(f.limit)} L limit.',
            style: ui(size: 12, color: Palette.muted, height: 1.5),
          ),
          if (f.willExceed) ...[
            const SizedBox(height: Space.sm),
            Text(
              'This is above the budget. Reduce daily use by about ${fmt(math.max(0, f.projectedMonthEnd - f.limit) / math.max(1, daysInMonth - days))} L to stay inside.',
              style: ui(size: 11.5, color: Palette.rose, height: 1.45),
            ),
          ],
          const SizedBox(height: Space.md),
          Row(
            children: [
              const Icon(Icons.insights, size: 14, color: Palette.faint),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  'Weighted 14-day average · ${f.confidence} confidence · trend ${f.trend >= 0 ? '+' : ''}${fmt(f.trend, decimals: 1)} L/day',
                  style: ui(size: 9.5, color: Palette.faint),
                ),
              ),
            ],
          ),
          if (f.daysToLimit != null) ...[
            const SizedBox(height: 4),
            Text(
              'Limit reached in about ${fmt(f.daysToLimit!, decimals: 1)} days at this rate',
              style: ui(size: 9.5, color: Palette.faint),
            ),
          ],
        ],
      ),
    );
  }

  Widget _charts(UnitDetail detail) {
    final limit = detail.forecast?.limit ?? detail.unit.limit;
    final daysInMonth = DateTime(DateTime.now().year, DateTime.now().month + 1, 0).day;
    final dailyLimit = limit / daysInMonth;

    return Column(
      children: [
        AppPanel(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(child: SectionLabel('Last 24 hours')),
                  Text('L/min', style: ui(size: 9.5, color: Palette.faint)),
                ],
              ),
              const SizedBox(height: Space.sm),
              FlowChart(points: detail.series, height: 140),
            ],
          ),
        ),
        const SizedBox(height: Space.md),
        AppPanel(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(child: SectionLabel('Daily use · 30 days')),
                  Row(
                    children: [
                      Container(width: 6, height: 6, decoration: BoxDecoration(color: Palette.amber, borderRadius: BorderRadius.circular(2))),
                      const SizedBox(width: 4),
                      Text('over budget', style: ui(size: 9.5, color: Palette.faint)),
                    ],
                  ),
                ],
              ),
              const SizedBox(height: Space.sm),
              DailyBars(points: detail.daily, dailyLimit: dailyLimit, height: 110),
            ],
          ),
        ),
      ],
    );
  }

  Widget _aiPanel(UnitDetail detail) {
    final insight = _insight;

    return AppPanel(
      borderColor: insight == null ? null : riskColor(insight.risk).withValues(alpha: 0.22),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(child: SectionLabel('AI diagnosis')),
              if (insight != null)
                Pill(text: insight.source == 'deepseek' ? 'deepseek' : 'rule-based', color: Palette.blue),
            ],
          ),
          if (_aiBusy) ...[
            const SizedBox(height: Space.sm),
            Row(
              children: [
                const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)),
                const SizedBox(width: Space.md),
                Text('Reading 14 days of telemetry…', style: ui(size: 12, color: Palette.muted)),
              ],
            ),
            const SizedBox(height: Space.md),
            const AppSkeleton(height: 12),
            const SizedBox(height: 6),
            const AppSkeleton(width: 220, height: 12),
          ] else if (_aiError != null) ...[
            const SizedBox(height: Space.sm),
            Text(_aiError!, style: ui(size: 12, color: Palette.rose)),
            const SizedBox(height: Space.sm),
            OutlinedButton(onPressed: _analyze, child: const Text('Try again')),
          ] else if (insight == null) ...[
            const SizedBox(height: Space.xs),
            Text(
              'Ask DeepSeek to read the last 14 days, forecast the month and explain anomalies in this unit.',
              style: ui(size: 12, color: Palette.muted, height: 1.5),
            ),
            const SizedBox(height: Space.md),
            PrimaryButton(label: 'Run analysis', icon: Icons.auto_awesome, onPressed: _analyze),
          ] else ...[
            const SizedBox(height: Space.sm),
            Row(
              children: [
                Pill(text: riskLabel(insight.risk), color: riskColor(insight.risk)),
                const SizedBox(width: Space.sm),
                Text('confidence ${fmt(insight.confidence * 100)}%', style: ui(size: 10, color: Palette.faint)),
              ],
            ),
            const SizedBox(height: Space.md),
            Text(insight.headline, style: ui(size: 14.5, weight: FontWeight.w600, height: 1.35)),
            const SizedBox(height: Space.sm),
            Text(insight.forecastComment, style: ui(size: 12, color: Palette.muted, height: 1.5)),
            if (insight.anomalies.isNotEmpty) ...[
              const SizedBox(height: Space.md),
              for (final anomaly in insight.anomalies) ...[
                Container(
                  padding: const EdgeInsets.all(Space.md),
                  decoration: BoxDecoration(
                    color: Palette.bg.withValues(alpha: 0.5),
                    borderRadius: BorderRadius.circular(Radii.sm),
                    border: Border.all(color: Palette.lineSoft),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(anomaly.title, style: ui(size: 12, weight: FontWeight.w600)),
                      const SizedBox(height: 3),
                      Text(anomaly.evidence, style: ui(size: 11, color: Palette.muted, height: 1.45)),
                      if (anomaly.action.isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Text(anomaly.action, style: ui(size: 11, color: Palette.aqua, height: 1.45)),
                      ],
                    ],
                  ),
                ),
                const SizedBox(height: Space.sm),
              ],
            ],
            if (insight.recommendations.isNotEmpty) ...[
              const SizedBox(height: Space.sm),
              Text('RECOMMENDED ACTIONS', style: ui(size: 9.5, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1)),
              const SizedBox(height: 4),
              for (final recommendation in insight.recommendations)
                Padding(
                  padding: const EdgeInsets.only(bottom: 3),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Padding(
                        padding: EdgeInsets.only(top: 6, right: 6),
                        child: SizedBox(width: 3, height: 3, child: DecoratedBox(decoration: BoxDecoration(color: Palette.aqua, shape: BoxShape.circle))),
                      ),
                      Expanded(child: Text(recommendation, style: ui(size: 11.5, color: Palette.text, height: 1.45))),
                    ],
                  ),
                ),
            ],
            if (insight.wasteRm > 0) ...[
              const SizedBox(height: Space.sm),
              Text('Estimated waste: RM ${insight.wasteRm.toStringAsFixed(2)}', style: ui(size: 11, color: Palette.rose)),
            ],
            const SizedBox(height: Space.md),
            Row(
              children: [
                Text(
                  insight.model == null ? 'Rule-based fallback' : 'Model ${insight.model}',
                  style: ui(size: 9.5, color: Palette.faint),
                ),
                const Spacer(),
                TextButton(
                  onPressed: _aiBusy ? null : _analyze,
                  child: const Text('Re-run analysis'),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _alertsPanel(UnitDetail detail) {
    final alerts = detail.alerts;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionLabel('Alerts', trailing: Text('${alerts.length}', style: mono(size: 11, color: Palette.faint))),
        if (alerts.isEmpty)
          AppPanel(
            child: Row(
              children: [
                const Icon(Icons.check_circle_outline, size: 18, color: Palette.aqua),
                const SizedBox(width: Space.md),
                Expanded(child: Text('No alerts for this unit.', style: ui(size: 12, color: Palette.muted))),
              ],
            ),
          )
        else
          for (final alert in alerts) ...[
            AlertTile(
              alert: alert,
              busy: _busyAlertId == alert.id,
              onAcknowledge: alert.isActive ? () => _acknowledge(alert) : null,
            ),
            const SizedBox(height: Space.sm),
          ],
      ],
    );
  }
}

class _LeakTestCard extends StatefulWidget {
  const _LeakTestCard({
    required this.test,
    required this.busy,
    required this.onStart,
    required this.onStop,
  });

  final PumpTestState? test;
  final bool busy;
  final ValueChanged<int> onStart;
  final VoidCallback onStop;

  @override
  State<_LeakTestCard> createState() => _LeakTestCardState();
}

class _LeakTestCardState extends State<_LeakTestCard> {
  int _minutes = 5;
  Timer? _ticker;

  @override
  void initState() {
    super.initState();
    _ticker = Timer.periodic(const Duration(seconds: 1), (_) {
      if (widget.test?.isRunning ?? false) setState(() {});
    });
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  String _clock(int seconds) {
    final safe = seconds.clamp(0, 5999);
    return '${(safe ~/ 60).toString().padLeft(2, '0')}:${(safe % 60).toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    final test = widget.test;
    final running = test?.isRunning ?? false;
    final isLeak = test?.isLeakPhase ?? false;

    int left = 0;
    if (running && test?.phaseEndsAt != null) {
      left = test!.phaseEndsAt!.difference(DateTime.now()).inSeconds;
      if (left < 0) left = 0;
    }

    final copy = !running
        ? 'Runs the pump for the first half with the valve closed, then stops it for the second half so you can open the leak and watch the alert appear. Nothing runs until you start it.'
        : (isLeak
            ? 'Phase 2 of 2 — open the leak now. The pump is OFF, so any flow is reported as a leak within a minute.'
            : 'Phase 1 of 2 — normal flow. Keep the valve closed; the pump is ON.');

    final phaseColor = !running ? Palette.faint : (isLeak ? Palette.amber : Palette.aqua);

    return AppPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'LEAK TEST (DEMO)',
                      style: ui(size: 10, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1),
                    ),
                    const SizedBox(height: Space.xs + 2),
                    Text(copy, style: ui(size: 11.5, height: 1.4, color: Palette.muted)),
                  ],
                ),
              ),
              const SizedBox(width: Space.md),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    running ? _clock(left) : '—:—',
                    style: mono(size: 22, weight: FontWeight.w600, color: running ? (left <= 30 ? Palette.amber : Palette.aqua) : Palette.line),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    !running ? 'IDLE' : (isLeak ? 'LEAK CHECK' : 'NORMAL FLOW'),
                    style: ui(size: 8.5, weight: FontWeight.w600, color: phaseColor, letterSpacing: 1.2),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: Space.lg),
          if (!running) ...[
            Text('LENGTH PER PHASE', style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.0)),
            const SizedBox(height: Space.sm),
            Wrap(
              spacing: Space.sm,
              runSpacing: Space.sm,
              children: [
                for (final m in const [1, 3, 5, 10])
                  ChoiceChip(
                    label: Text('$m min', style: ui(size: 12, weight: FontWeight.w600)),
                    selected: _minutes == m,
                    onSelected: widget.busy ? null : (_) => setState(() => _minutes = m),
                    showCheckmark: false,
                    visualDensity: VisualDensity.compact,
                    padding: const EdgeInsets.symmetric(horizontal: Space.sm, vertical: 6),
                    selectedColor: Palette.aqua,
                    backgroundColor: Palette.raised,
                    side: BorderSide(color: _minutes == m ? Palette.aqua : Palette.line),
                    labelStyle: ui(size: 12, weight: FontWeight.w600, color: _minutes == m ? Palette.onAqua : Palette.muted),
                  ),
              ],
            ),
            const SizedBox(height: Space.md),
            SizedBox(
              width: double.infinity,
              child: PrimaryButton(
                label: 'Start test',
                icon: Icons.science_outlined,
                loading: widget.busy,
                onPressed: () => widget.onStart(_minutes),
              ),
            ),
            const SizedBox(height: Space.sm),
            Text('Total runtime is twice the length above.', style: ui(size: 10, color: Palette.faint)),
          ] else ...[
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: widget.busy ? null : widget.onStop,
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(46),
                  foregroundColor: Palette.rose,
                  side: BorderSide(color: Palette.rose.withValues(alpha: 0.45)),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.md)),
                ),
                icon: widget.busy
                    ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.stop_circle_outlined, size: 18),
                label: const Text('Stop test'),
              ),
            ),
            const SizedBox(height: Space.sm),
            Text('Alerts created by the test are cleared when it stops.', style: ui(size: 10, color: Palette.faint)),
          ],
        ],
      ),
    );
  }
}

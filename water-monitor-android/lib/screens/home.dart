import 'dart:async';

import 'package:flutter/material.dart';

import '../api.dart';
import '../format.dart';
import '../theme.dart';
import '../widgets.dart';
import 'assistant.dart';
import 'settings.dart';
import 'unit.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  late final List<Widget> _screens = const [
    OverviewScreen(),
    AlertsScreen(),
    AssistantScreen(),
    SettingsScreen(),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(index: _index, children: _screens),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(
            icon: Icon(Icons.space_dashboard_outlined),
            selectedIcon: Icon(Icons.space_dashboard),
            label: 'Overview',
          ),
          NavigationDestination(
            icon: Icon(Icons.notifications_none),
            selectedIcon: Icon(Icons.notifications),
            label: 'Alerts',
          ),
          NavigationDestination(
            icon: Icon(Icons.chat_bubble_outline),
            selectedIcon: Icon(Icons.chat_bubble),
            label: 'Assistant',
          ),
          NavigationDestination(
            icon: Icon(Icons.tune_outlined),
            selectedIcon: Icon(Icons.tune),
            label: 'Settings',
          ),
        ],
      ),
    );
  }
}

class OverviewScreen extends StatefulWidget {
  const OverviewScreen({super.key});

  @override
  State<OverviewScreen> createState() => _OverviewScreenState();
}

class _OverviewScreenState extends State<OverviewScreen> {
  DashboardData? _data;
  UnitDetail? _detail;
  String? _error;
  bool _loading = true;
  DateTime? _updated;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 20), (_) => _load(silent: true));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    if (!silent) setState(() => _loading = _data == null);

    try {
      final data = await Session.I.api.dashboard();

      // A resident on a single unit gets the plain status screen, which needs
      // the alert types (a leak is not the same as "check something").
      UnitDetail? detail;
      if (Session.I.user?['role'] == 'resident' && data.units.length == 1) {
        try {
          detail = await Session.I.api.unit(data.units.first.id);
        } on ApiException {
          detail = null;
        }
      }

      if (!mounted) return;
      setState(() {
        _data = data;
        _detail = detail;
        _error = null;
        _loading = false;
        _updated = DateTime.now();
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isAuthError) {
        _timer?.cancel();
        await Session.I.logout();
        return;
      }
      setState(() {
        _loading = false;
        if (_data == null) _error = e.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (_data == null) _error = 'Could not load the dashboard.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    final units = data?.units ?? const <UnitSummary>[];

    final totalToday = units.fold<double>(0, (a, u) => a + u.todayLitres);
    final totalLimit = units.fold<double>(0, (a, u) => a + u.limit);
    final totalMtd = units.fold<double>(0, (a, u) => a + u.monthToDate);
    final totalFlow = units.fold<double>(0, (a, u) => a + u.flowLpm);
    final online = units.where((u) => u.online).length;
    final percent = totalLimit > 0 ? totalMtd / totalLimit * 100 : 0.0;
    final tariff = data?.tariff ?? 2.16;
    final projectedLitres = units.fold<double>(0, (a, u) => a + (u.forecast?.projectedMonthEnd ?? 0));
    final totalCost = totalMtd / 1000 * tariff;
    final projectedCost = projectedLitres / 1000 * tariff;

    if (data != null &&
        Session.I.user?['role'] == 'resident' &&
        units.length == 1 &&
        _loading == false) {
      return _residentHome(units.first);
    }

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: () => _load(silent: true),
        color: Palette.aqua,
        backgroundColor: Palette.raised,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(Space.lg, Space.md, Space.lg, Space.xxl),
          children: [
            Row(
              children: [
                const AppLogo(size: 34),
                const SizedBox(width: Space.sm),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('SMART WATER', style: ui(size: 9.5, weight: FontWeight.w700, color: Palette.aqua, letterSpacing: 1.7)),
                    Text('Live monitoring', style: ui(size: 10.5, color: Palette.faint)),
                  ],
                ),
                const Spacer(),
                IconButton(
                  tooltip: 'Refresh',
                  onPressed: () => _load(),
                  icon: const Icon(Icons.refresh, size: 20, color: Palette.muted),
                ),
              ],
            ),
            const SizedBox(height: Space.xl),
            Text(
              '${greeting()}, ${Session.I.userName.split(' ').first}.',
              style: ui(size: 26, weight: FontWeight.w600, height: 1.15, letterSpacing: -0.6),
            ),
            const SizedBox(height: 2),
            Text(dateLong(DateTime.now()), style: ui(size: 12, color: Palette.faint)),
            const SizedBox(height: Space.xl),
            if (_loading && data == null) ..._skeletons(),
            if (_error != null && data == null) ErrorState(message: _error!, onRetry: _load),
            if (data != null) ...[
              AppPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Text('TODAY', style: ui(size: 10, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.2)),
                        const Spacer(),
                        if (data.activeAlerts > 0)
                          Pill(text: '${data.activeAlerts} alert${data.activeAlerts == 1 ? '' : 's'}', color: Palette.rose)
                        else
                          Pill(text: 'all clear', color: Palette.aqua),
                      ],
                    ),
                    const SizedBox(height: Space.sm),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.baseline,
                      textBaseline: TextBaseline.alphabetic,
                      children: [
                        Flexible(
                          child: Text(
                            fmt(totalToday),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: figure(size: 46, weight: FontWeight.w600, letterSpacing: -1.4),
                          ),
                        ),
                        const SizedBox(width: 4),
                        Text('L', style: ui(size: 14, color: Palette.muted)),
                      ],
                    ),
                    const SizedBox(height: Space.md),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: Space.md, vertical: Space.sm + 2),
                      decoration: BoxDecoration(
                        color: Palette.raised.withValues(alpha: 0.55),
                        borderRadius: BorderRadius.circular(Radii.sm),
                        border: Border.all(color: Palette.lineSoft),
                      ),
                      child: Row(
                        children: [
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('EST. BILL THIS MONTH', style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.0)),
                              const SizedBox(height: 2),
                              Text('RM ${totalCost.toStringAsFixed(2)}', style: figure(size: 20, weight: FontWeight.w600)),
                              Text('at RM ${tariff.toStringAsFixed(2)}/m³', style: ui(size: 9, color: Palette.faint)),
                            ],
                          ),
                          const Spacer(),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Text('PROJECTED', style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.0)),
                              const SizedBox(height: 2),
                              Text('RM ${projectedCost.toStringAsFixed(2)}', style: figure(size: 14, weight: FontWeight.w600, color: Palette.muted)),
                              Text('month end', style: ui(size: 9, color: Palette.faint)),
                            ],
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: Space.lg),
                    const Divider(),
                    const SizedBox(height: Space.md),
                    Row(
                      children: [
                        Expanded(child: _Mini(label: 'Live flow', value: '${fmt(totalFlow, decimals: 2)} L/min', accent: totalFlow > 0 ? Palette.aqua : Palette.text)),
                        Expanded(child: _Mini(label: 'Sensors', value: '$online/${units.length} online')),
                        Expanded(child: _Mini(label: 'Budget used', value: '${fmt(percent)}%')),
                      ],
                    ),
                    if (totalLimit > 0) ...[
                      const SizedBox(height: Space.lg),
                      BudgetBar(percent: percent),
                      const SizedBox(height: Space.sm),
                      Text(
                        '${litresShort(totalMtd)} of ${litresShort(totalLimit)} L contracted this month',
                        style: ui(size: 10.5, color: Palette.faint),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: Space.xl),
              SectionLabel('Sub-units', trailing: Text('${units.length}', style: mono(size: 11, color: Palette.faint))),
              if (units.isEmpty)
                EmptyState(
                  icon: Icons.water_drop_outlined,
                  title: 'No sub-units yet',
                  message: 'Create a unit on the web dashboard, then pair an ESP32 node to start collecting telemetry.',
                  actionLabel: 'Refresh',
                  onAction: () => _load(),
                )
              else
                LayoutBuilder(
                  builder: (context, constraints) {
                    final two = constraints.maxWidth >= 620;
                    final width = two ? (constraints.maxWidth - Space.md) / 2 : constraints.maxWidth;
                    return Wrap(
                      spacing: Space.md,
                      runSpacing: Space.md,
                      children: [
                        for (final unit in units)
                          SizedBox(width: width, child: _UnitCard(unit: unit, tariff: tariff)),
                      ],
                    );
                  },
                ),
              const SizedBox(height: Space.xl),
              if (_updated != null)
                Center(
                  child: Text(
                    'Updated ${timeShort(_updated!)} · pull to refresh',
                    style: ui(size: 10, color: Palette.faint),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _skeletons() {
    return [
      AppPanel(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: const [
            AppSkeleton(width: 60, height: 10),
            SizedBox(height: Space.md),
            AppSkeleton(width: 180, height: 44, radius: 12),
            SizedBox(height: Space.lg),
            AppSkeleton(height: 1),
            SizedBox(height: Space.md),
            AppSkeleton(height: 34),
          ],
        ),
      ),
      const SizedBox(height: Space.xl),
      for (var i = 0; i < 2; i++) ...[
        AppPanel(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: const [
              AppSkeleton(width: 120, height: 14),
              SizedBox(height: Space.md),
              AppSkeleton(width: 90, height: 26),
              SizedBox(height: Space.md),
              AppSkeleton(height: 8),
            ],
          ),
        ),
        const SizedBox(height: Space.md),
      ],
    ];
  }
}

extension on _OverviewScreenState {
  /// Mirrors the web rule: a leak only wins if it is current, or the node is
  /// online and still reporting it. Otherwise "offline" is the honest answer.
  ({String key, String label, String message, Color color}) _residentStatus(UnitSummary unit) {
    final active = (_detail?.alerts ?? const <AlertItem>[]).where((a) => a.isActive).toList();
    final critical = active.where(
      (a) => (a.type == 'continuous_leak' || a.type == 'high_flow') && a.severity == 'critical',
    );
    final fresh = critical.any(
      (a) => a.detectedAt != null && DateTime.now().difference(a.detectedAt!) < const Duration(minutes: 10),
    );

    if (critical.isNotEmpty && (fresh || unit.online)) {
      return (
        key: 'leak',
        label: 'Leak detected',
        message: 'Water is flowing when it should not be. Turn the main valve off and check the outlet line.',
        color: Palette.rose,
      );
    }

    if (!unit.online) {
      return (
        key: 'offline',
        label: 'Sensor offline',
        message: 'No readings are arriving. The water may still be fine — the monitor just cannot see it.',
        color: Palette.faint,
      );
    }

    if (active.isNotEmpty) {
      return (
        key: 'attention',
        label: 'Check needed',
        message: 'Something needs a look, but there is no active leak right now.',
        color: Palette.amber,
      );
    }

    return (
      key: 'normal',
      label: 'All normal',
      message: 'No leak, no unusual flow, and readings are arriving normally.',
      color: Palette.aqua,
    );
  }

  Widget _residentStat(String label, String value, String suffix, {String? caption}) {
    return AppPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label.toUpperCase(), style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1)),
          const SizedBox(height: 6),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Flexible(
                child: Text(value, maxLines: 1, overflow: TextOverflow.ellipsis,
                    style: figure(size: 26, weight: FontWeight.w600, letterSpacing: -0.6)),
              ),
              const SizedBox(width: 2),
              Text(suffix, style: ui(size: 11, color: Palette.muted)),
            ],
          ),
          if (caption != null) ...[
            const SizedBox(height: 2),
            Text(caption, maxLines: 1, overflow: TextOverflow.ellipsis, style: ui(size: 9.5, color: Palette.faint)),
          ],
        ],
      ),
    );
  }

  Widget _residentHome(UnitSummary unit) {
    final status = _residentStatus(unit);
    final alerts = (_detail?.alerts ?? const <AlertItem>[]).where((a) => a.isActive).take(2).toList();

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: () => _load(silent: true),
        color: Palette.aqua,
        backgroundColor: Palette.raised,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(Space.lg, Space.md, Space.lg, Space.xxl),
          children: [
            Row(
              children: [
                const AppLogo(size: 34),
                const SizedBox(width: Space.sm),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('SMART WATER', style: ui(size: 9.5, weight: FontWeight.w700, color: Palette.aqua, letterSpacing: 1.7)),
                    Text('Water status', style: ui(size: 10.5, color: Palette.faint)),
                  ],
                ),
                const Spacer(),
                IconButton(
                  tooltip: 'Refresh',
                  onPressed: () => _load(),
                  icon: const Icon(Icons.refresh, size: 20, color: Palette.muted),
                ),
              ],
            ),
            const SizedBox(height: Space.xl),
            Text(unit.name, style: ui(size: 22, weight: FontWeight.w600, letterSpacing: -0.4)),
            const SizedBox(height: 2),
            Text(
              [unit.code, if ((unit.resident ?? '').isNotEmpty) unit.resident!].where((e) => e.isNotEmpty).join(' · '),
              style: ui(size: 11, color: Palette.faint),
            ),
            const SizedBox(height: Space.lg),
            AppPanel(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 9,
                        height: 9,
                        decoration: BoxDecoration(
                          color: status.color,
                          shape: BoxShape.circle,
                          boxShadow: [BoxShadow(color: status.color.withValues(alpha: 0.28), blurRadius: 8, spreadRadius: 2)],
                        ),
                      ),
                      const SizedBox(width: Space.sm),
                      Text(
                        status.label.toUpperCase(),
                        style: ui(size: 10, weight: FontWeight.w700, color: status.color, letterSpacing: 1.5),
                      ),
                    ],
                  ),
                  const SizedBox(height: Space.md),
                  Text(status.message, style: ui(size: 18, weight: FontWeight.w600, height: 1.3)),
                  const SizedBox(height: Space.lg),
                  BudgetBar(percent: unit.percentUsed, warningPercent: unit.warningPercent),
                  const SizedBox(height: Space.sm),
                  Text(
                    '${litresShort(unit.monthToDate)} of ${litresShort(unit.limit)} L this month',
                    style: ui(size: 10, color: Palette.faint),
                  ),
                ],
              ),
            ),
            const SizedBox(height: Space.md),
            Row(
              children: [
                Expanded(child: _residentStat('Used today', fmt(unit.todayLitres), 'L')),
                const SizedBox(width: Space.md),
                Expanded(child: _residentStat('This month', fmt(unit.percentUsed), '%', caption: 'of the budget')),
              ],
            ),
            if (alerts.isNotEmpty) ...[
              const SizedBox(height: Space.lg),
              for (final alert in alerts) ...[
                AppPanel(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        margin: const EdgeInsets.only(top: 5),
                        width: 6,
                        height: 6,
                        decoration: BoxDecoration(color: alert.severity == 'critical' ? Palette.rose : Palette.amber, shape: BoxShape.circle),
                      ),
                      const SizedBox(width: Space.sm),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              alert.type.replaceAll('_', ' ').toUpperCase(),
                              style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1),
                            ),
                            const SizedBox(height: 3),
                            Text(alert.message, maxLines: 3, overflow: TextOverflow.ellipsis, style: ui(size: 12, height: 1.35, color: Palette.muted)),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: Space.sm),
              ],
            ],
            const SizedBox(height: Space.lg),
            SizedBox(
              height: 48,
              child: OutlinedButton(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => UnitDetailScreen(unitId: unit.id, initialName: unit.name)),
                ),
                style: OutlinedButton.styleFrom(
                  side: const BorderSide(color: Palette.line),
                  foregroundColor: Palette.text,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.md)),
                ),
                child: Text('More details', style: ui(size: 13, weight: FontWeight.w600)),
              ),
            ),
            const SizedBox(height: Space.lg),
            if (_updated != null)
              Center(
                child: Text('Updated ${timeShort(_updated!)} · pull to refresh', style: ui(size: 10, color: Palette.faint)),
              ),
          ],
        ),
      ),
    );
  }
}

class _Mini extends StatelessWidget {
  const _Mini({required this.label, required this.value, this.accent = Palette.text});

  final String label;
  final String value;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label.toUpperCase(), style: ui(size: 9, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.0)),
        const SizedBox(height: 3),
        Text(value, style: mono(size: 12.5, weight: FontWeight.w500, color: accent)),
      ],
    );
  }
}

class _UnitCard extends StatelessWidget {
  const _UnitCard({required this.unit, required this.tariff});

  final UnitSummary unit;
  final double tariff;

  @override
  Widget build(BuildContext context) {
    return AppPanel(
      onTap: () => Navigator.of(context).push(
        MaterialPageRoute(builder: (_) => UnitDetailScreen(unitId: unit.id, initialName: unit.name)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(unit.name, style: ui(size: 15, weight: FontWeight.w600)),
                    Text(
                      unit.resident == null || unit.resident!.isEmpty
                          ? (unit.code.isEmpty ? 'No resident' : unit.code)
                          : '${unit.code.isEmpty ? '' : '${unit.code} · '}${unit.resident}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: ui(size: 10.5, color: Palette.faint),
                    ),
                  ],
                ),
              ),
              StatusDot(online: unit.online, label: unit.online ? 'online' : 'offline'),
            ],
          ),
          const SizedBox(height: Space.lg),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(fmt(unit.flowLpm, decimals: 2), style: figure(size: 26, weight: FontWeight.w600, letterSpacing: -0.6)),
              const SizedBox(width: 3),
              Text('L/min', style: ui(size: 10, color: Palette.muted)),
              const Spacer(),
              Text(litresShort(unit.todayLitres), style: mono(size: 12, color: Palette.muted)),
              const SizedBox(width: 3),
              Text('today', style: ui(size: 10, color: Palette.faint)),
            ],
          ),
          const SizedBox(height: Space.md),
          BudgetBar(percent: unit.percentUsed, warningPercent: unit.warningPercent),
          const SizedBox(height: Space.sm),
          Row(
            children: [
              Text('${fmt(unit.percentUsed)}% of ${litresShort(unit.limit)} L', style: ui(size: 10, color: Palette.faint)),
              const Spacer(),
              Text('bill RM ${(unit.monthToDate / 1000 * tariff).toStringAsFixed(2)}', style: ui(size: 10, color: Palette.faint)),
            ],
          ),
          if (unit.activeAlerts > 0) ...[
            const SizedBox(height: Space.md),
            Pill(text: '${unit.activeAlerts} active', color: Palette.rose, icon: Icons.warning_amber_rounded),
          ],
        ],
      ),
    );
  }
}

class AlertsScreen extends StatefulWidget {
  const AlertsScreen({super.key});

  @override
  State<AlertsScreen> createState() => _AlertsScreenState();
}

class _AlertsScreenState extends State<AlertsScreen> {
  List<AlertItem>? _alerts;
  String? _error;
  bool _loading = true;
  bool _onlyActive = true;
  int? _busyId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = _alerts == null);
    try {
      final alerts = await Session.I.api.alerts();
      if (!mounted) return;
      setState(() {
        _alerts = alerts;
        _error = null;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isAuthError) {
        await Session.I.logout();
        return;
      }
      setState(() {
        _loading = false;
        _error = e.message;
      });
    }
  }

  Future<void> _acknowledge(AlertItem alert) async {
    setState(() => _busyId = alert.id);
    try {
      await Session.I.api.acknowledge(alert.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Alert acknowledged.')),
      );
      await _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _busyId = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final alerts = _alerts ?? const <AlertItem>[];
    final visible = _onlyActive ? alerts.where((a) => a.isActive).toList() : alerts;
    final active = alerts.where((a) => a.isActive).length;

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: _load,
        color: Palette.aqua,
        backgroundColor: Palette.raised,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(Space.lg, Space.md, Space.lg, Space.xxl),
          children: [
            Row(
              children: [
                Text('Alerts', style: ui(size: 26, weight: FontWeight.w600, letterSpacing: -0.6)),
                const SizedBox(width: Space.sm),
                if (active > 0) Pill(text: '$active active', color: Palette.rose),
                const Spacer(),
                IconButton(
                  tooltip: 'Refresh',
                  onPressed: _load,
                  icon: const Icon(Icons.refresh, size: 20, color: Palette.muted),
                ),
              ],
            ),
            Text('Leaks, spikes, budget and sensor faults.', style: ui(size: 12, color: Palette.faint)),
            const SizedBox(height: Space.lg),
            Row(
              children: [
                _FilterChip(label: 'Active', selected: _onlyActive, onTap: () => setState(() => _onlyActive = true)),
                const SizedBox(width: Space.sm),
                _FilterChip(label: 'All', selected: !_onlyActive, onTap: () => setState(() => _onlyActive = false)),
              ],
            ),
            const SizedBox(height: Space.lg),
            if (_loading && _alerts == null) ...[
              for (var i = 0; i < 3; i++) ...[
                const AppSkeleton(height: 92, radius: 14),
                const SizedBox(height: Space.md),
              ],
            ] else if (_error != null && _alerts == null)
              ErrorState(message: _error!, onRetry: _load)
            else if (visible.isEmpty)
              EmptyState(
                icon: Icons.check_circle_outline,
                title: _onlyActive ? 'No active alerts' : 'No alerts yet',
                message: _onlyActive
                    ? 'All clear. New leaks, budget breaches or sensor faults will appear here.'
                    : 'Alerts raised by the detector will appear here with the evidence and cost.',
                actionLabel: 'Refresh',
                onAction: _load,
              )
            else
              for (final alert in visible) ...[
                AlertTile(
                  alert: alert,
                  busy: _busyId == alert.id,
                  onAcknowledge: alert.isActive ? () => _acknowledge(alert) : null,
                ),
                const SizedBox(height: Space.md),
              ],
          ],
        ),
      ),
    );
  }
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? Palette.aqua.withValues(alpha: 0.14) : Palette.raised,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(999),
        side: BorderSide(color: selected ? Palette.aqua.withValues(alpha: 0.4) : Palette.line),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(999),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.lg, vertical: Space.sm + 2),
          child: Text(
            label,
            style: ui(
              size: 12,
              weight: FontWeight.w600,
              color: selected ? Palette.aqua : Palette.muted,
            ),
          ),
        ),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  final _limit = TextEditingController();
  final _warning = TextEditingController();
  final _leak = TextEditingController();
  final _minutes = TextEditingController();
  final _nightStart = TextEditingController();
  final _nightEnd = TextEditingController();

  DashboardData? _data;
  String? _error;
  bool _loading = true;
  bool _saving = false;
  int? _selectedId;
  bool _autoShutoff = true;
  bool _aiEnabled = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _limit.dispose();
    _warning.dispose();
    _leak.dispose();
    _minutes.dispose();
    _nightStart.dispose();
    _nightEnd.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final data = await Session.I.api.dashboard();
      if (!mounted) return;
      setState(() {
        _data = data;
        _error = null;
        _loading = false;
        if (_selectedId == null && data.units.isNotEmpty) {
          _selectedId = data.units.first.id;
        }
        final unit = _unitFor(_selectedId, data);
        if (unit != null) _apply(unit);
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isAuthError) {
        await Session.I.logout();
        return;
      }
      setState(() {
        _error = e.message;
        _loading = false;
      });
    }
  }

  UnitSummary? _unitFor(int? id, DashboardData? data) {
    final units = data?.units ?? const <UnitSummary>[];
    if (units.isEmpty) return null;
    for (final unit in units) {
      if (unit.id == id) return unit;
    }
    return units.first;
  }

  void _apply(UnitSummary unit) {
    _limit.text = unit.limit.toStringAsFixed(0);
    _warning.text = '${unit.warningPercent}';
    _leak.text = unit.leakThreshold.toStringAsFixed(2);
    _minutes.text = '${unit.continuousMinutes}';
    _nightStart.text = unit.nightStart;
    _nightEnd.text = unit.nightEnd;
    _autoShutoff = unit.autoShutoff;
    _aiEnabled = unit.aiEnabled;
  }

  Future<void> _save() async {
    final unit = _unitFor(_selectedId, _data);
    if (unit == null || _saving) return;

    final limit = double.tryParse(_limit.text);
    final warning = int.tryParse(_warning.text);
    final leak = double.tryParse(_leak.text);
    final minutes = int.tryParse(_minutes.text);
    final time = RegExp(r'^([01]\d|2[0-3]):[0-5]\d$');

    String? invalid;
    if (limit == null || limit < 1) invalid = 'Enter a monthly limit of at least 1 L.';
    if (invalid == null && (warning == null || warning < 10 || warning > 100)) {
      invalid = 'Warning must be between 10 and 100%.';
    }
    if (invalid == null && (leak == null || leak < 0.05 || leak > 20)) {
      invalid = 'Leak threshold must be between 0.05 and 20 L/min.';
    }
    if (invalid == null && (minutes == null || minutes < 2 || minutes > 180)) {
      invalid = 'Continuous flow must be 2–180 minutes.';
    }
    if (invalid == null && (!time.hasMatch(_nightStart.text) || !time.hasMatch(_nightEnd.text))) {
      invalid = 'Night window must use HH:MM (24-hour).';
    }

    if (invalid != null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(invalid)));
      return;
    }

    setState(() => _saving = true);
    try {
      await Session.I.api.updateSettings(unit.id, {
        'monthly_limit_litres': limit,
        'warning_percent': warning,
        'leak_threshold_lpm': leak,
        'continuous_flow_minutes': minutes,
        'night_start': _nightStart.text,
        'night_end': _nightEnd.text,
        'auto_shutoff_enabled': _autoShutoff,
        'ai_enabled': _aiEnabled,
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Thresholds saved.')));
      await _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _editProfile() async {
    final user = Session.I.user ?? const {};
    final nameCtrl = TextEditingController(text: '${user['name'] ?? ''}');
    final phoneCtrl = TextEditingController(text: '${user['phone'] ?? ''}');

    final saved = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: Palette.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.lg)),
        title: Text('Your profile', style: ui(size: 17, weight: FontWeight.w600)),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: nameCtrl,
              textCapitalization: TextCapitalization.words,
              decoration: const InputDecoration(labelText: 'Name'),
            ),
            const SizedBox(height: Space.md),
            TextField(
              controller: phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Phone'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(minimumSize: const Size(88, 44)),
            child: const Text('Save'),
          ),
        ],
      ),
    );

    final name = nameCtrl.text.trim();
    final phone = phoneCtrl.text.trim();
    nameCtrl.dispose();
    phoneCtrl.dispose();

    if (saved != true) return;
    if (name.isEmpty) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Name cannot be empty.')));
      }
      return;
    }

    try {
      final updated = await Session.I.api.updateProfile(name: name, phone: phone.isEmpty ? null : phone);
      await Session.I.setUserLocal(
        updated.isEmpty ? {...user, 'name': name, 'phone': phone} : updated,
      );
      if (!mounted) return;
      setState(() {});
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Profile updated.')));
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _editResident(UnitSummary unit) async {
    final controller = TextEditingController(text: unit.resident ?? '');

    final name = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: Palette.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.lg)),
        title: Text('Resident · ${unit.name}', style: ui(size: 17, weight: FontWeight.w600)),
        content: TextField(
          controller: controller,
          autofocus: true,
          textCapitalization: TextCapitalization.words,
          decoration: const InputDecoration(labelText: 'Resident name'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            style: FilledButton.styleFrom(minimumSize: const Size(88, 44)),
            child: const Text('Save'),
          ),
        ],
      ),
    );

    controller.dispose();
    if (name == null || name.isEmpty) return;

    try {
      await Session.I.api.updateResident(unit.id, name);
      await _load();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Resident updated.')));
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _changeServer() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: Palette.surface,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.lg)),
        title: Text('Change server?', style: ui(size: 17, weight: FontWeight.w600)),
        content: Text(
          'You will be signed out and returned to the connection screen.',
          style: ui(size: 13, color: Palette.muted, height: 1.5),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(minimumSize: const Size(96, 44)),
            child: const Text('Change'),
          ),
        ],
      ),
    );

    if (confirmed == true) await Session.I.beginServerChange();
  }

  Future<void> _signOut() async {
    await Session.I.logout();
  }

  @override
  Widget build(BuildContext context) {
    final units = _data?.units ?? const <UnitSummary>[];
    final unit = _unitFor(_selectedId, _data);
    final isOwner = Session.I.user?['role'] == 'houseowner';
    final user = Session.I.user ?? const {};
    final rawName = '${user['name'] ?? '?'}'.trim();
    final initial = rawName.isEmpty ? '?' : rawName.substring(0, 1).toUpperCase();

    return SafeArea(
      bottom: false,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(Space.lg, Space.md, Space.lg, Space.xxl),
        children: [
          Text('Settings', style: ui(size: 26, weight: FontWeight.w600, letterSpacing: -0.6)),
          Text('Account, connection and alert rules.', style: ui(size: 12, color: Palette.faint)),
          const SizedBox(height: Space.xl),
          AppPanel(
            child: Row(
              children: [
                Container(
                  width: 48,
                  height: 48,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: Palette.aqua.withValues(alpha: 0.12),
                    shape: BoxShape.circle,
                    border: Border.all(color: Palette.aqua.withValues(alpha: 0.25)),
                  ),
                  child: Text(
                    initial,
                    style: ui(size: 18, weight: FontWeight.w600, color: Palette.aqua),
                  ),
                ),
                const SizedBox(width: Space.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${user['name'] ?? 'Signed in'}', style: ui(size: 15, weight: FontWeight.w600)),
                      Text('${user['email'] ?? ''}', style: ui(size: 11, color: Palette.faint)),
                      const SizedBox(height: 2),
                      Pill(text: isOwner ? 'houseowner' : 'resident', color: isOwner ? Palette.aqua : Palette.blue),
                    ],
                  ),
                ),
                TextButton(onPressed: _editProfile, child: const Text('Edit')),
              ],
            ),
          ),
          const SizedBox(height: Space.xl),
          const SectionLabel('Connection'),
          AppPanel(
            child: Row(
              children: [
                const Icon(Icons.dns_outlined, size: 18, color: Palette.muted),
                const SizedBox(width: Space.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Laravel server', style: ui(size: 13, weight: FontWeight.w600)),
                      Text(Session.I.baseUrl, style: mono(size: 10.5, color: Palette.faint)),
                    ],
                  ),
                ),
                TextButton(onPressed: _changeServer, child: const Text('Change')),
              ],
            ),
          ),
          if (isOwner) ...[
            const SizedBox(height: Space.xl),
            const SectionLabel('Alert rules'),
            if (_loading && _data == null)
              const AppSkeleton(height: 220, radius: 20)
            else if (_error != null && _data == null)
              ErrorState(message: _error!, onRetry: _load)
            else if (units.isEmpty)
              const EmptyState(
                icon: Icons.tune,
                title: 'No sub-units',
                message: 'Create a unit on the web dashboard before setting thresholds.',
              )
            else
              AppPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    DropdownButtonHideUnderline(
                      child: DropdownButton<int>(
                        value: unit?.id,
                        isExpanded: true,
                        dropdownColor: Palette.raisedAlt,
                        icon: const Icon(Icons.expand_more, size: 18, color: Palette.muted),
                        style: ui(size: 14, weight: FontWeight.w600),
                        items: [
                          for (final u in units)
                            DropdownMenuItem(
                              value: u.id,
                              child: Text(
                                '${u.name}${u.code.isEmpty ? '' : ' · ${u.code}'}',
                                style: ui(size: 14, weight: FontWeight.w600),
                              ),
                            ),
                        ],
                        onChanged: (id) {
                          if (id == null) return;
                          setState(() {
                            _selectedId = id;
                            final next = _unitFor(id, _data);
                            if (next != null) _apply(next);
                          });
                        },
                      ),
                    ),
                    const Divider(height: Space.xl),
                    Row(
                      children: [
                        Expanded(child: _field('Monthly limit', _limit, 'L', TextInputType.number)),
                        const SizedBox(width: Space.md),
                        Expanded(child: _field('Warning at', _warning, '%', TextInputType.number)),
                      ],
                    ),
                    const SizedBox(height: Space.md),
                    Row(
                      children: [
                        Expanded(child: _field('Leak threshold', _leak, 'L/min', const TextInputType.numberWithOptions(decimal: true))),
                        const SizedBox(width: Space.md),
                        Expanded(child: _field('Flow window', _minutes, 'min', TextInputType.number)),
                      ],
                    ),
                    const SizedBox(height: Space.md),
                    Row(
                      children: [
                        Expanded(child: _field('Night start', _nightStart, 'HH:MM', TextInputType.datetime)),
                        const SizedBox(width: Space.md),
                        Expanded(child: _field('Night end', _nightEnd, 'HH:MM', TextInputType.datetime)),
                      ],
                    ),
                    const SizedBox(height: Space.lg),
                    _switchRow(
                      title: 'Auto-shutoff',
                      subtitle: 'Close the relay on a critical leak',
                      value: _autoShutoff,
                      onChanged: (v) => setState(() => _autoShutoff = v),
                    ),
                    const SizedBox(height: Space.sm),
                    _switchRow(
                      title: 'AI diagnosis',
                      subtitle: 'Allow DeepSeek analysis for this unit',
                      value: _aiEnabled,
                      onChanged: (v) => setState(() => _aiEnabled = v),
                    ),
                    const SizedBox(height: Space.lg),
                    PrimaryButton(
                      label: 'Save thresholds',
                      loading: _saving,
                      onPressed: _save,
                    ),
                  ],
                ),
              ),
          ],
          if (isOwner) ...[
            const SizedBox(height: Space.xl),
            const SectionLabel('Residents'),
            if (units.isEmpty)
              const EmptyState(
                icon: Icons.people_outline,
                title: 'No units',
                message: 'Create a unit first, then assign a resident.',
              )
            else
              AppPanel(
                child: Column(
                  children: [
                    for (var i = 0; i < units.length; i++) ...[
                      if (i > 0) const Divider(height: Space.xl),
                      Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(units[i].name, style: ui(size: 13, weight: FontWeight.w600)),
                                Text(
                                  (units[i].resident ?? '').trim().isEmpty
                                      ? 'Vacant unit'
                                      : units[i].resident!,
                                  style: ui(
                                    size: 11,
                                    color: (units[i].resident ?? '').trim().isEmpty
                                        ? Palette.faint
                                        : Palette.muted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          if ((units[i].resident ?? '').trim().isNotEmpty)
                            TextButton(
                              onPressed: () => _editResident(units[i]),
                              child: const Text('Edit'),
                            ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
          ],
          const SizedBox(height: Space.xl),
          const SectionLabel('About'),
          AppPanel(
            child: Column(
              children: [
                _aboutRow('App', 'Smart Water Monitor'),
                const SizedBox(height: Space.sm),
                _aboutRow('Version', '1.0.9 (10)'),
                const SizedBox(height: Space.sm),
                _aboutRow('Backend', 'Laravel 13 · REST API'),
                const SizedBox(height: Space.sm),
                _aboutRow('AI', 'DeepSeek · deepseek-chat'),
              ],
            ),
          ),
          const SizedBox(height: Space.lg),
          OutlinedButton.icon(
            onPressed: _signOut,
            icon: const Icon(Icons.logout, size: 17, color: Palette.rose),
            label: Text('Sign out', style: ui(size: 13, weight: FontWeight.w600, color: Palette.rose)),
            style: OutlinedButton.styleFrom(
              side: BorderSide(color: Palette.rose.withValues(alpha: 0.3)),
              minimumSize: const Size.fromHeight(50),
            ),
          ),
        ],
      ),
    );
  }

  Widget _field(String label, TextEditingController controller, String suffix, TextInputType keyboard) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        FieldLabel(label, hint: suffix),
        TextField(
          controller: controller,
          keyboardType: keyboard,
          inputFormatters: keyboard == TextInputType.datetime
              ? [FilteringTextInputFormatter.allow(RegExp(r'[0-9:]'))]
              : null,
          style: mono(size: 13),
          decoration: InputDecoration(
            isDense: true,
            contentPadding: const EdgeInsets.symmetric(horizontal: Space.md, vertical: Space.md),
          ),
        ),
      ],
    );
  }

  Widget _switchRow({
    required String title,
    required String subtitle,
    required bool value,
    required ValueChanged<bool> onChanged,
  }) {
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(title, style: ui(size: 13, weight: FontWeight.w600)),
              Text(subtitle, style: ui(size: 10.5, color: Palette.faint)),
            ],
          ),
        ),
        Switch(value: value, onChanged: onChanged),
      ],
    );
  }

  Widget _aboutRow(String label, String value) {
    return Row(
      children: [
        Text(label, style: ui(size: 12, color: Palette.faint)),
        const Spacer(),
        Text(value, style: ui(size: 12, weight: FontWeight.w500)),
      ],
    );
  }
}

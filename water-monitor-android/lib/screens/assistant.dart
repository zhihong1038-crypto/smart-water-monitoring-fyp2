import 'package:flutter/material.dart';

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class _Message {
  _Message(this.role, this.text);

  final String role; // user | assistant | error
  final String text;
}

class AssistantScreen extends StatefulWidget {
  const AssistantScreen({super.key});

  @override
  State<AssistantScreen> createState() => _AssistantScreenState();
}

class _AssistantScreenState extends State<AssistantScreen> {
  final _input = TextEditingController();
  final _scroll = ScrollController();

  DashboardData? _data;
  String? _error;
  bool _loading = true;
  bool _busy = false;
  int? _selectedId;

  final List<_Message> _messages = [
    _Message(
      'assistant',
      'Ask me about a unit. I can explain the forecast, check for leaks, '
          'or tell you how much budget is left. I only use the measured data.',
    ),
  ];

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final data = await Session.I.api.dashboard();
      if (!mounted) return;
      setState(() {
        _data = data;
        _selectedId ??= data.units.isEmpty ? null : data.units.first.id;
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
        _error = e.message;
        _loading = false;
      });
    }
  }

  UnitSummary? get _selectedUnit {
    final units = _data?.units ?? const <UnitSummary>[];
    for (final unit in units) {
      if (unit.id == _selectedId) return unit;
    }
    return units.isEmpty ? null : units.first;
  }

  void _scrollToEnd() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!_scroll.hasClients) return;
      _scroll.animateTo(
        _scroll.position.maxScrollExtent + 80,
        duration: motion(context, 260),
        curve: Curves.easeOutCubic,
      );
    });
  }

  Future<void> _send(String raw) async {
    final question = raw.trim();
    final unit = _selectedUnit;
    if (question.isEmpty || unit == null || _busy) return;

    setState(() {
      _messages.add(_Message('user', question));
      _busy = true;
      _input.clear();
    });
    _scrollToEnd();

    try {
      final answer = await Session.I.api.chat(unit.id, question);
      if (!mounted) return;
      setState(() => _messages.add(_Message('assistant', answer)));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _messages.add(_Message('error', e.message)));
    } catch (_) {
      if (!mounted) return;
      setState(() => _messages.add(_Message('error', 'The assistant is unavailable right now.')));
    } finally {
      if (mounted) setState(() => _busy = false);
      _scrollToEnd();
    }
  }

  @override
  Widget build(BuildContext context) {
    final units = _data?.units ?? const <UnitSummary>[];
    final unit = _selectedUnit;

    return SafeArea(
      bottom: false,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Space.lg, Space.md, Space.lg, 0),
            child: Row(
              children: [
                Text('Assistant', style: ui(size: 26, weight: FontWeight.w600, letterSpacing: -0.6)),
                const Spacer(),
                Pill(text: 'DeepSeek', color: Palette.blue, icon: Icons.auto_awesome),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.lg),
            child: Text('Answers from your measured data.', style: ui(size: 12, color: Palette.faint)),
          ),
          const SizedBox(height: Space.lg),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: Space.lg),
              child: AppSkeleton(height: 52, radius: 14),
            )
          else if (_error != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.lg),
              child: ErrorState(message: _error!, onRetry: _load),
            )
          else if (units.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.lg),
              child: EmptyState(
                icon: Icons.chat_bubble_outline,
                title: 'No units to ask about',
                message: 'Create a sub-unit and pair a sensor first.',
                actionLabel: 'Refresh',
                onAction: _load,
              ),
            )
          else ...[
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.lg),
              child: AppPanel(
                padding: const EdgeInsets.symmetric(horizontal: Space.lg, vertical: 2),
                child: DropdownButtonHideUnderline(
                  child: DropdownButton<int>(
                    value: unit?.id,
                    isExpanded: true,
                    dropdownColor: Palette.raisedAlt,
                    icon: const Icon(Icons.expand_more, size: 18, color: Palette.muted),
                    style: ui(size: 13, weight: FontWeight.w600),
                    items: [
                      for (final u in units)
                        DropdownMenuItem(
                          value: u.id,
                          child: Text(
                            '${u.name}${u.code.isEmpty ? '' : ' · ${u.code}'}',
                            style: ui(size: 13, weight: FontWeight.w600),
                          ),
                        ),
                    ],
                    onChanged: (id) {
                      if (id == null) return;
                      setState(() {
                        _selectedId = id;
                        _messages
                          ..clear()
                          ..add(_Message('assistant', 'Now asking about ${units.firstWhere((u) => u.id == id).name}. What do you want to know?'));
                      });
                    },
                  ),
                ),
              ),
            ),
            const SizedBox(height: Space.md),
            Expanded(
              child: ListView.builder(
                controller: _scroll,
                padding: const EdgeInsets.fromLTRB(Space.lg, Space.sm, Space.lg, Space.md),
                itemCount: _messages.length + (_busy ? 1 : 0),
                itemBuilder: (context, index) {
                  if (index >= _messages.length) return const _ThinkingBubble();
                  return _Bubble(message: _messages[index]);
                },
              ),
            ),
            if (_messages.length <= 1)
              Padding(
                padding: const EdgeInsets.fromLTRB(Space.lg, 0, Space.lg, Space.sm),
                child: Wrap(
                  spacing: Space.sm,
                  runSpacing: Space.sm,
                  children: [
                    _Prompt('Is there a leak?', () => _send('Is there a leak right now?')),
                    _Prompt('Why is my bill high?', () => _send('Why is my bill higher this month?')),
                    _Prompt('How much is left?', () => _send('How much budget is left this month?')),
                  ],
                ),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(Space.lg, Space.xs, Space.lg, Space.sm),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: TextField(
                      controller: _input,
                      minLines: 1,
                      maxLines: 4,
                      textInputAction: TextInputAction.send,
                      style: ui(size: 13),
                      decoration: InputDecoration(
                        hintText: 'Ask about ${unit?.name ?? 'this unit'}…',
                        contentPadding: const EdgeInsets.symmetric(horizontal: Space.md, vertical: 12),
                        suffixIcon: IconButton(
                          tooltip: 'Send',
                          onPressed: _busy ? null : () => _send(_input.text),
                          icon: const Icon(Icons.arrow_upward, size: 18),
                        ),
                      ),
                      onSubmitted: _busy ? null : _send,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.message});

  final _Message message;

  @override
  Widget build(BuildContext context) {
    final isUser = message.role == 'user';
    final isError = message.role == 'error';

    final color = isUser
        ? Palette.aqua.withValues(alpha: 0.14)
        : (isError ? Palette.rose.withValues(alpha: 0.08) : Palette.surface);
    final border = isUser
        ? Palette.aqua.withValues(alpha: 0.28)
        : (isError ? Palette.rose.withValues(alpha: 0.3) : Palette.line);
    final textColor = isError ? Palette.rose : Palette.text;

    return Align(
      alignment: isUser ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.82),
        margin: const EdgeInsets.only(bottom: Space.sm),
        padding: const EdgeInsets.all(Space.md),
        decoration: BoxDecoration(
          color: color,
          borderRadius: BorderRadius.only(
            topLeft: Radius.circular(isUser ? Radii.md : 4),
            topRight: Radius.circular(isUser ? 4 : Radii.md),
            bottomLeft: const Radius.circular(Radii.md),
            bottomRight: const Radius.circular(Radii.md),
          ),
          border: Border.all(color: border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (!isUser && !isError)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  'ASSISTANT',
                  style: ui(size: 8.5, weight: FontWeight.w700, color: Palette.aqua, letterSpacing: 1.2),
                ),
              ),
            SelectableText(message.text, style: ui(size: 12.5, color: textColor, height: 1.5)),
          ],
        ),
      ),
    );
  }
}

class _ThinkingBubble extends StatelessWidget {
  const _ThinkingBubble();

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.only(bottom: Space.sm),
        padding: const EdgeInsets.symmetric(horizontal: Space.md, vertical: Space.md),
        decoration: BoxDecoration(
          color: Palette.surface,
          borderRadius: BorderRadius.circular(Radii.md),
          border: Border.all(color: Palette.line),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(width: 13, height: 13, child: CircularProgressIndicator(strokeWidth: 2)),
            const SizedBox(width: Space.sm),
            Text('Reading the numbers…', style: ui(size: 11.5, color: Palette.muted)),
          ],
        ),
      ),
    );
  }
}

class _Prompt extends StatelessWidget {
  const _Prompt(this.label, this.onTap);

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ActionChip(
      onPressed: onTap,
      backgroundColor: Palette.raised,
      side: const BorderSide(color: Palette.line),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      label: Text(label, style: ui(size: 11, color: Palette.muted)),
    );
  }
}

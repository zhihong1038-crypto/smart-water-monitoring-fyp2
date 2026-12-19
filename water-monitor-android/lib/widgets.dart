import 'dart:math' as math;

import 'package:flutter/material.dart';

import 'api.dart';
import 'format.dart';
import 'theme.dart';

Color severityColor(String severity) => switch (severity) {
      'critical' => Palette.rose,
      'warning' => Palette.amber,
      'info' => Palette.blue,
      _ => Palette.muted,
    };

Color riskColor(String risk) => switch (risk) {
      'critical' => Palette.rose,
      'high' => Palette.rose,
      'medium' => Palette.amber,
      _ => Palette.aqua,
    };

Duration motion(BuildContext context, [int ms = 220]) =>
    MediaQuery.of(context).disableAnimations ? Duration.zero : Duration(milliseconds: ms);

class AppLogo extends StatelessWidget {
  const AppLogo({super.key, this.size = 40});

  final double size;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: CustomPaint(painter: _LogoPainter()),
    );
  }
}

class _LogoPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final rect = Offset.zero & size;
    final rr = RRect.fromRectAndRadius(rect, Radius.circular(w * 0.26));

    canvas.drawRRect(rr, Paint()..color = const Color(0xFF0D1519));
    canvas.drawRRect(
      rr.deflate(0.5),
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1
        ..color = const Color(0xFF1E2D34),
    );

    final cx = w * 0.5;
    final cy = h * 0.615;
    final r = w * 0.235;

    final droplet = Path()
      ..moveTo(cx, h * 0.165)
      ..cubicTo(cx + w * 0.07, h * 0.315, cx + w * 0.20, h * 0.48, cx + r, cy)
      ..arcTo(Rect.fromCircle(center: Offset(cx, cy), radius: r), 0, math.pi, false)
      ..cubicTo(cx - w * 0.20, h * 0.48, cx - w * 0.07, h * 0.315, cx, h * 0.165)
      ..close();

    final shader = const LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [Color(0xFF6EFAE2), Color(0xFF1AA894)],
    ).createShader(rect);

    canvas.drawPath(droplet, Paint()..shader = shader);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class AppPanel extends StatelessWidget {
  const AppPanel({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(Space.lg),
    this.onTap,
    this.color,
    this.borderColor,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final VoidCallback? onTap;
  final Color? color;
  final Color? borderColor;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(Radii.lg);

    if (onTap == null) {
      return Container(
        padding: padding,
        decoration: BoxDecoration(
          color: color ?? Palette.surface,
          borderRadius: radius,
          border: Border.all(color: borderColor ?? Palette.line),
        ),
        child: child,
      );
    }

    return Material(
      color: color ?? Palette.surface,
      shape: RoundedRectangleBorder(
        borderRadius: radius,
        side: BorderSide(color: borderColor ?? Palette.line),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(padding: padding, child: child),
      ),
    );
  }
}

class SectionLabel extends StatelessWidget {
  const SectionLabel(this.text, {super.key, this.trailing});

  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.sm),
      child: Row(
        children: [
          Expanded(
            child: Text(
              text.toUpperCase(),
              style: ui(
                size: 10.5,
                weight: FontWeight.w600,
                color: Palette.faint,
                letterSpacing: 1.3,
              ),
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

class StatusDot extends StatelessWidget {
  const StatusDot({super.key, required this.online, this.label});

  final bool online;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final color = online ? Palette.aqua : Palette.faint;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 7,
          height: 7,
          decoration: BoxDecoration(
            color: color,
            shape: BoxShape.circle,
            boxShadow: online ? [BoxShadow(color: Palette.aqua.withValues(alpha: 0.45), blurRadius: 6)] : null,
          ),
        ),
        if (label != null) ...[
          const SizedBox(width: Space.sm),
          Text(
            label!,
            style: ui(size: 11, weight: FontWeight.w500, color: online ? Palette.aqua : Palette.faint),
          ),
        ],
      ],
    );
  }
}

class Pill extends StatelessWidget {
  const Pill({super.key, required this.text, required this.color, this.icon});

  final String text;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: 0.3)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 12, color: color),
            const SizedBox(width: 5),
          ],
          Text(
            text.toUpperCase(),
            style: ui(size: 9.5, weight: FontWeight.w700, color: color, letterSpacing: 0.9),
          ),
        ],
      ),
    );
  }
}

class MetricTile extends StatelessWidget {
  const MetricTile({
    super.key,
    required this.label,
    required this.value,
    this.unit,
    this.accent = Palette.text,
    this.footnote,
  });

  final String label;
  final String value;
  final String? unit;
  final Color accent;
  final String? footnote;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label.toUpperCase(),
          style: ui(size: 10, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1),
        ),
        const SizedBox(height: Space.xs + 2),
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Flexible(
              child: Text(
                value,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: figure(size: 24, weight: FontWeight.w600, color: accent),
              ),
            ),
            if (unit != null) ...[
              const SizedBox(width: 3),
              Text(unit!, style: ui(size: 11, color: Palette.muted)),
            ],
          ],
        ),
        if (footnote != null) ...[
          const SizedBox(height: 2),
          Text(footnote!, style: ui(size: 10.5, color: Palette.faint)),
        ],
      ],
    );
  }
}

class BudgetBar extends StatelessWidget {
  const BudgetBar({
    super.key,
    required this.percent,
    this.warningPercent = 75,
    this.height = 8,
  });

  final double percent;
  final int warningPercent;
  final double height;

  @override
  Widget build(BuildContext context) {
    final pct = percent.clamp(0, 100).toDouble();
    final color = pct >= 100 ? Palette.rose : (pct >= warningPercent ? Palette.amber : Palette.aqua);
    final duration = motion(context, 600);

    return LayoutBuilder(
      builder: (context, constraints) {
        final markerLeft = (constraints.maxWidth * (warningPercent / 100)).clamp(0.0, constraints.maxWidth - 2);

        return SizedBox(
          height: height + 6,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned(
                left: 0,
                right: 0,
                top: 3,
                child: Container(
                  height: height,
                  decoration: BoxDecoration(
                    color: Palette.raisedAlt,
                    borderRadius: BorderRadius.circular(999),
                  ),
                ),
              ),
              Positioned(
                left: 0,
                right: 0,
                top: 3,
                child: TweenAnimationBuilder<double>(
                  tween: Tween(begin: 0, end: pct / 100),
                  duration: duration,
                  curve: Curves.easeOutCubic,
                  builder: (context, value, _) => Align(
                    alignment: Alignment.centerLeft,
                    child: FractionallySizedBox(
                      widthFactor: value,
                      child: Container(
                        height: height,
                        decoration: BoxDecoration(
                          color: color,
                          borderRadius: BorderRadius.circular(999),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
              Positioned(
                left: markerLeft,
                top: 0,
                child: Container(
                  width: 2,
                  height: height + 6,
                  decoration: BoxDecoration(
                    color: Palette.text.withValues(alpha: 0.28),
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class FlowGauge extends StatelessWidget {
  const FlowGauge({
    super.key,
    required this.value,
    this.max = 10,
    this.size = 230,
    this.center,
  });

  final double value;
  final double max;
  final double size;
  final Widget? center;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: 'Current flow ${value.toStringAsFixed(2)} litres per minute, gauge maximum $max',
      child: SizedBox(
        width: size,
        height: size,
        child: Stack(
          alignment: Alignment.center,
          children: [
            Positioned.fill(
              child: TweenAnimationBuilder<double>(
                tween: Tween(begin: 0, end: value),
                duration: motion(context, 700),
                curve: Curves.easeOutCubic,
                builder: (context, v, _) => CustomPaint(
                  painter: _GaugePainter(value: v, max: max),
                ),
              ),
            ),
            ?center,
          ],
        ),
      ),
    );
  }
}

class FlowChart extends StatelessWidget {
  const FlowChart({super.key, required this.points, this.height = 150});

  final List<FlowPoint> points;
  final double height;

  @override
  Widget build(BuildContext context) {
    final values = points.map((p) => p.flow).toList();

    if (points.isEmpty) {
      return SizedBox(
        height: height,
        child: Center(
          child: Text(
            'No flow recorded in the last 24 hours',
            style: ui(size: 12, color: Palette.faint),
          ),
        ),
      );
    }

    final first = points.first.time;
    final last = points.last.time;

    return Column(
      children: [
        SizedBox(
          height: height,
          width: double.infinity,
          child: Semantics(
            label: 'Flow over the last 24 hours, peak ${values.reduce(math.max).toStringAsFixed(1)} litres per minute',
            child: CustomPaint(painter: _FlowPainter(values)),
          ),
        ),
        const SizedBox(height: Space.sm),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(timeShort(first), style: mono(size: 9.5, color: Palette.faint)),
            Text(timeShort(last), style: mono(size: 9.5, color: Palette.faint)),
          ],
        ),
      ],
    );
  }
}

class DailyBars extends StatelessWidget {
  const DailyBars({
    super.key,
    required this.points,
    required this.dailyLimit,
    this.height = 110,
  });

  final List<DailyPoint> points;
  final double dailyLimit;
  final double height;

  @override
  Widget build(BuildContext context) {
    if (points.isEmpty) {
      return SizedBox(
        height: height,
        child: Center(child: Text('No daily history yet', style: ui(size: 12, color: Palette.faint))),
      );
    }

    final values = points.map((p) => p.litres).toList();

    return Column(
      children: [
        SizedBox(
          height: height,
          width: double.infinity,
          child: Semantics(
            label: 'Daily consumption for the last ${points.length} days',
            child: CustomPaint(painter: _BarsPainter(values, dailyLimit)),
          ),
        ),
        const SizedBox(height: Space.sm),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(dateShort(points.first.date), style: mono(size: 9.5, color: Palette.faint)),
            Text(dateShort(points.last.date), style: mono(size: 9.5, color: Palette.faint)),
          ],
        ),
      ],
    );
  }
}

class AppSkeleton extends StatefulWidget {
  const AppSkeleton({super.key, this.height = 16, this.width = double.infinity, this.radius = 8});

  final double height;
  final double width;
  final double radius;

  @override
  State<AppSkeleton> createState() => _AppSkeletonState();
}

class _AppSkeletonState extends State<AppSkeleton> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final reduce = MediaQuery.of(context).disableAnimations;
    final box = Container(
      width: widget.width,
      height: widget.height,
      decoration: BoxDecoration(
        color: Palette.raised,
        borderRadius: BorderRadius.circular(widget.radius),
      ),
    );

    if (reduce) return box;

    return FadeTransition(
      opacity: Tween(begin: 0.45, end: 0.95).animate(CurvedAnimation(parent: _controller, curve: Curves.easeInOut)),
      child: box,
    );
  }
}

class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return AppPanel(
      padding: const EdgeInsets.all(Space.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: Palette.aqua, size: 26),
          const SizedBox(height: Space.md),
          Text(title, style: ui(size: 15, weight: FontWeight.w600)),
          const SizedBox(height: Space.xs),
          Text(message, style: ui(size: 12.5, color: Palette.muted)),
          if (actionLabel != null) ...[
            const SizedBox(height: Space.lg),
            OutlinedButton(onPressed: onAction, child: Text(actionLabel!)),
          ],
        ],
      ),
    );
  }
}

class ErrorState extends StatelessWidget {
  const ErrorState({super.key, required this.message, this.onRetry});

  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return AppPanel(
      borderColor: Palette.rose.withValues(alpha: 0.25),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.error_outline, color: Palette.rose, size: 20),
              const SizedBox(width: Space.sm),
              Text('Could not load', style: ui(size: 14, weight: FontWeight.w600)),
            ],
          ),
          const SizedBox(height: Space.sm),
          Text(message, style: ui(size: 12.5, color: Palette.muted)),
          if (onRetry != null) ...[
            const SizedBox(height: Space.md),
            OutlinedButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh, size: 16),
              label: const Text('Try again'),
            ),
          ],
        ],
      ),
    );
  }
}

class PrimaryButton extends StatelessWidget {
  const PrimaryButton({
    super.key,
    required this.label,
    this.onPressed,
    this.loading = false,
    this.icon,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool loading;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return FilledButton(
      onPressed: loading ? null : onPressed,
      child: loading
          ? const SizedBox(
              width: 18,
              height: 18,
              child: CircularProgressIndicator(strokeWidth: 2, color: Palette.onAqua),
            )
          : Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: 18),
                  const SizedBox(width: Space.sm),
                ],
                Text(label),
              ],
            ),
    );
  }
}

class FieldLabel extends StatelessWidget {
  const FieldLabel(this.text, {super.key, this.hint});

  final String text;
  final String? hint;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        children: [
          Text(
            text.toUpperCase(),
            style: ui(size: 10, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.1),
          ),
          if (hint != null) ...[
            const Spacer(),
            Text(hint!, style: ui(size: 10, color: Palette.faint)),
          ],
        ],
      ),
    );
  }
}

class AlertTile extends StatelessWidget {
  const AlertTile({
    super.key,
    required this.alert,
    this.onAcknowledge,
    this.busy = false,
  });

  final AlertItem alert;
  final VoidCallback? onAcknowledge;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final color = severityColor(alert.severity);
    final active = alert.isActive;

    return Container(
      padding: const EdgeInsets.all(Space.md),
      decoration: BoxDecoration(
        color: active ? color.withValues(alpha: 0.05) : Palette.surface,
        borderRadius: BorderRadius.circular(Radii.md),
        border: Border.all(color: active ? color.withValues(alpha: 0.28) : Palette.lineSoft),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Pill(text: alert.severity, color: color),
              const SizedBox(width: Space.sm),
              Expanded(
                child: Text(
                  typeLabel(alert.type),
                  style: ui(size: 12, weight: FontWeight.w600, color: Palette.text),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              Text(relative(alert.detectedAt), style: ui(size: 10.5, color: Palette.faint)),
            ],
          ),
          const SizedBox(height: Space.sm),
          Text(alert.message, style: ui(size: 12.5, color: active ? Palette.text : Palette.muted)),
          const SizedBox(height: Space.sm),
          Row(
            children: [
              if (alert.unitName != null && alert.unitName!.isNotEmpty)
                Text(alert.unitName!, style: ui(size: 10.5, color: Palette.faint)),
              if (alert.estimatedCost != null && alert.estimatedCost! > 0) ...[
                const SizedBox(width: Space.sm),
                Text(
                  'RM ${alert.estimatedCost!.toStringAsFixed(2)} est.',
                  style: ui(size: 10.5, color: Palette.faint),
                ),
              ],
              if (alert.autoShutoff) ...[
                const SizedBox(width: Space.sm),
                const Icon(Icons.power_settings_new, size: 11, color: Palette.amber),
                const SizedBox(width: 3),
                Text('auto-shutoff', style: ui(size: 10, color: Palette.amber)),
              ],
              const Spacer(),
              if (active && onAcknowledge != null)
                TextButton(
                  onPressed: busy ? null : onAcknowledge,
                  style: TextButton.styleFrom(minimumSize: const Size(44, 40)),
                  child: busy
                      ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Text('Acknowledge'),
                )
              else if (!active)
                Text(
                  alert.status == 'acknowledged' ? 'Acknowledged' : alert.status,
                  style: ui(size: 10.5, color: Palette.faint),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _GaugePainter extends CustomPainter {
  _GaugePainter({required this.value, required this.max});

  final double value;
  final double max;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = Rect.fromLTWH(14, 14, size.width - 28, size.height - 28);
    const start = math.pi * 5 / 6;
    const sweep = math.pi * 4 / 3;

    final track = Paint()
      ..color = Palette.raisedAlt
      ..style = PaintingStyle.stroke
      ..strokeWidth = 9
      ..strokeCap = StrokeCap.round;
    canvas.drawArc(rect, start, sweep, false, track);

    final fraction = (value / (max <= 0 ? 1 : max)).clamp(0.0, 1.0);
    final color = fraction >= 0.9 ? Palette.rose : (fraction >= 0.7 ? Palette.amber : Palette.aqua);
    final progress = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 9
      ..strokeCap = StrokeCap.round
      ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 6);
    canvas.drawArc(rect, start, sweep * fraction, false, progress);

    final crisp = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 5
      ..strokeCap = StrokeCap.round;
    canvas.drawArc(rect, start, sweep * fraction, false, crisp);

    final tickPaint = Paint()
      ..color = Palette.line
      ..strokeWidth = 1.2;
    final center = rect.center;
    final radius = rect.width / 2;

    for (var i = 0; i <= 8; i++) {
      final angle = start + sweep * i / 8;
      final inner = center + Offset(math.cos(angle), math.sin(angle)) * (radius + 10);
      final outer = center + Offset(math.cos(angle), math.sin(angle)) * (radius + 15);
      canvas.drawLine(inner, outer, tickPaint);
    }
  }

  @override
  bool shouldRepaint(covariant _GaugePainter old) => old.value != value || old.max != max;
}

class _FlowPainter extends CustomPainter {
  _FlowPainter(this.values);

  final List<double> values;

  @override
  void paint(Canvas canvas, Size size) {
    final grid = Paint()
      ..color = Palette.lineSoft
      ..strokeWidth = 1;

    for (var i = 1; i <= 3; i++) {
      final y = size.height * i / 4;
      canvas.drawLine(Offset(0, y), Offset(size.width, y), grid);
    }

    if (values.isEmpty) return;

    final maxV = math.max(values.fold<double>(0, (a, b) => math.max(a, b)), 0.5);
    final n = values.length;
    final dx = n == 1 ? size.width : size.width / (n - 1);
    const topPad = 8.0;
    final h = size.height - topPad - 2;

    final points = List.generate(n, (i) {
      final v = values[i].clamp(0.0, maxV).toDouble();
      return Offset(i * dx, topPad + h - (v / maxV) * h);
    });

    final path = Path()..moveTo(points.first.dx, points.first.dy);
    for (var i = 1; i < points.length; i++) {
      final p0 = points[i - 1];
      final p1 = points[i];
      final cx = (p0.dx + p1.dx) / 2;
      path.cubicTo(cx, p0.dy, cx, p1.dy, p1.dx, p1.dy);
    }

    final area = Path.from(path)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();

    final shader = const LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [Color(0x403EE0C4), Color(0x003EE0C4)],
    ).createShader(Rect.fromLTWH(0, 0, size.width, size.height));

    canvas.drawPath(area, Paint()..shader = shader);
    canvas.drawPath(
      path,
      Paint()
        ..color = Palette.aqua
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..strokeCap = StrokeCap.round
        ..strokeJoin = StrokeJoin.round,
    );

    final last = points.last;
    canvas.drawCircle(last, 8, Paint()..color = Palette.aqua.withValues(alpha: 0.14));
    canvas.drawCircle(last, 3.2, Paint()..color = Palette.aqua);
  }

  @override
  bool shouldRepaint(covariant _FlowPainter old) => true;
}

class _BarsPainter extends CustomPainter {
  _BarsPainter(this.values, this.limit);

  final List<double> values;
  final double limit;

  @override
  void paint(Canvas canvas, Size size) {
    final maxV = math.max(
      values.fold<double>(0, (a, b) => math.max(a, b)),
      math.max(limit, 1),
    );

    const gap = 3.0;
    final barWidth = ((size.width - gap * (values.length - 1)) / values.length).clamp(2.0, 18.0);
    final totalWidth = barWidth * values.length + gap * (values.length - 1);
    final startX = (size.width - totalWidth) / 2;

    for (var i = 0; i < values.length; i++) {
      final v = values[i];
      final barHeight = math.max(2.0, (v / maxV) * (size.height - 6));
      final x = startX + i * (barWidth + gap);
      final isLast = i == values.length - 1;
      final over = limit > 0 && v > limit;

      final color = over ? Palette.amber : (isLast ? Palette.aqua : Palette.aqua.withValues(alpha: 0.4));
      final rect = RRect.fromRectAndRadius(
        Rect.fromLTWH(x, size.height - barHeight, barWidth, barHeight),
        const Radius.circular(3),
      );
      canvas.drawRRect(rect, Paint()..color = color);
    }

    if (limit > 0) {
      final y = size.height - (limit / maxV) * (size.height - 6);
      final dash = Paint()
        ..color = Palette.text.withValues(alpha: 0.18)
        ..strokeWidth = 1;

      for (var x = 0.0; x < size.width; x += 6) {
        canvas.drawLine(Offset(x, y), Offset(math.min(x + 3, size.width), y), dash);
      }
    }
  }

  @override
  bool shouldRepaint(covariant _BarsPainter old) => true;
}

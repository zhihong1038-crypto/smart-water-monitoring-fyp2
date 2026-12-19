const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/// 1234.5 -> "1,234.5"
String fmt(num value, {int decimals = 0}) {
  final v = value.toDouble();
  final negative = v < 0;
  final text = v.abs().toStringAsFixed(decimals);
  final parts = text.split('.');
  final digits = parts[0];
  final out = StringBuffer();

  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) out.write(',');
    out.write(digits[i]);
  }

  final result = parts.length > 1 ? '$out.${parts[1]}' : out.toString();
  return negative ? '-$result' : result;
}

/// Compact litres for cards: 950 L, 6.7k L, 1.2M L.
String litresShort(num value) {
  final v = value.toDouble();
  if (v >= 1000000) return '${(v / 1000000).toStringAsFixed(1)}M';
  if (v >= 10000) return '${(v / 1000).toStringAsFixed(1)}k';
  if (v >= 1000) return '${(v / 1000).toStringAsFixed(2)}k';
  return fmt(v, decimals: v > 0 && v < 10 ? 1 : 0);
}

String monthShort(DateTime d) => _months[d.month - 1];

String dateShort(DateTime d) => '${d.day} ${monthShort(d)}';

String dateLong(DateTime d) => '${d.day} ${monthShort(d)} ${d.year}';

String timeShort(DateTime d) =>
    '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';

String relative(DateTime? time) {
  if (time == null) return 'never';
  final diff = DateTime.now().difference(time);
  if (diff.inSeconds < 8) return 'just now';
  if (diff.inSeconds < 60) return '${diff.inSeconds}s ago';
  if (diff.inMinutes < 60) return '${diff.inMinutes}m ago';
  if (diff.inHours < 24) return '${diff.inHours}h ago';
  return '${diff.inDays}d ago';
}

String greeting() {
  final h = DateTime.now().hour;
  if (h < 12) return 'Good morning';
  if (h < 18) return 'Good afternoon';
  return 'Good evening';
}

String typeLabel(String type) => type
    .split('_')
    .map((w) => w.isEmpty ? w : '${w[0].toUpperCase()}${w.substring(1)}')
    .join(' ');

String riskLabel(String risk) => risk.isEmpty ? 'Low' : '${risk[0].toUpperCase()}${risk.substring(1)}';

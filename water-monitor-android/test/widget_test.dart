import 'package:flutter_test/flutter_test.dart';
import 'package:water_monitor/api.dart';
import 'package:water_monitor/format.dart';
import 'package:water_monitor/theme.dart';

void main() {
  test('numbers are grouped and compacted', () {
    expect(fmt(1234.5, decimals: 1), '1,234.5');
    expect(fmt(6704), '6,704');
    expect(litresShort(950), '950');
    expect(litresShort(12400), '12.4k');
  });

  test('dates use the short month names', () {
    expect(dateShort(DateTime(2026, 10, 28)), '28 Oct');
  });

  test('server URLs normalise from pasted web/API paths', () {
    expect(
      Session.normaliseUrl('https://water-monitor.nusadeltamqtt.online/login'),
      'https://water-monitor.nusadeltamqtt.online',
    );
    expect(
      Session.normaliseUrl('https://water-monitor.nusadeltamqtt.online/api/v1/'),
      'https://water-monitor.nusadeltamqtt.online',
    );
    expect(Session.normaliseUrl('192.168.68.57:8090/'), 'http://192.168.68.57:8090');
    expect(Session.normaliseUrl(''), Session.defaultServer);
  });

  test('theme uses the brand ink background', () {
    final theme = buildTheme();
    expect(theme.scaffoldBackgroundColor, Palette.bg);
    expect(theme.colorScheme.primary, Palette.aqua);
  });
}

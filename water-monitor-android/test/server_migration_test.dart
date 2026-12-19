import 'package:flutter_test/flutter_test.dart';
import 'package:water_monitor/api.dart';

void main() {
  group('server configuration', () {
    test('defaults to the live domain', () {
      expect(Session.defaultServer, 'https://water-monitor.nusadelta.my');
    });

    test('flags the expired domain as legacy', () {
      const saved = 'https://water-monitor.nusadeltamqtt.online';
      final isLegacy = Session.legacyServers.any((host) => saved.contains(host));

      expect(isLegacy, isTrue);
    });

    test('a manually saved LAN address is not treated as legacy', () {
      const saved = 'http://192.168.68.57:8090';
      final isLegacy = Session.legacyServers.any((host) => saved.contains(host));

      expect(isLegacy, isFalse);
    });

    test('normaliseUrl strips the pasted login page', () {
      expect(
        Session.normaliseUrl('https://water-monitor.nusadelta.my/login'),
        'https://water-monitor.nusadelta.my',
      );
    });

    test('normaliseUrl defaults when empty', () {
      expect(Session.normaliseUrl('   '), Session.defaultServer);
    });
  });
}

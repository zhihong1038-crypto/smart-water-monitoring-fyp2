import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:water_monitor/api.dart';
import 'package:water_monitor/screens/home.dart';
import 'package:water_monitor/screens/unit.dart';
import 'package:water_monitor/theme.dart';

import 'support/fake_api.dart';
import 'support/fonts.dart';

void main() {
  setUpAll(loadTestFonts);

  setUp(() {
    Session.I.debugApi = FakeApi();
    Session.I.debugSetUser({
      'name': 'Aiman Hakim',
      'email': 'owner@water.test',
      'role': 'houseowner',
    });
  });

  tearDown(() {
    Session.I.debugApi = null;
  });

  Future<void> size(WidgetTester tester) async {
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
  }

  testWidgets('overview renders with data', (tester) async {
    await size(tester);

    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(),
        debugShowCheckedModeBanner: false,
        home: const HomeShell(),
      ),
    );

    await tester.pump();
    await tester.pump(const Duration(milliseconds: 900));

    await expectLater(find.byType(HomeShell), matchesGoldenFile('goldens/overview.png'));
  });

  testWidgets('alerts, assistant and settings tabs render', (tester) async {
    await size(tester);

    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(),
        debugShowCheckedModeBanner: false,
        home: const HomeShell(),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 900));

    await tester.tap(find.byIcon(Icons.notifications_none));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 700));
    await expectLater(find.byType(HomeShell), matchesGoldenFile('goldens/alerts.png'));

    await tester.tap(find.byIcon(Icons.chat_bubble_outline));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 700));
    await expectLater(find.byType(HomeShell), matchesGoldenFile('goldens/assistant.png'));

    await tester.tap(find.byIcon(Icons.tune_outlined));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 700));
    await expectLater(find.byType(HomeShell), matchesGoldenFile('goldens/settings.png'));
  });

  testWidgets('unit detail renders with data', (tester) async {
    await size(tester);

    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(),
        debugShowCheckedModeBanner: false,
        home: const UnitDetailScreen(unitId: 1, initialName: 'A-01-01'),
      ),
    );

    await tester.pump();
    await tester.pump(const Duration(milliseconds: 900));

    await expectLater(find.byType(UnitDetailScreen), matchesGoldenFile('goldens/unit.png'));
  });
}

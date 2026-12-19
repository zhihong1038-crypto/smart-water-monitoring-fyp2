import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:water_monitor/screens/auth.dart';
import 'package:water_monitor/theme.dart';

import 'support/fonts.dart';

void main() {
  setUpAll(loadTestFonts);

  testWidgets('connect screen renders', (tester) async {
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(),
        debugShowCheckedModeBanner: false,
        home: const ConnectScreen(),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(find.byType(ConnectScreen), matchesGoldenFile('goldens/connect.png'));
  });

  testWidgets('login screen renders', (tester) async {
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(),
        debugShowCheckedModeBanner: false,
        home: const LoginScreen(),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(find.byType(LoginScreen), matchesGoldenFile('goldens/login.png'));
  });
}

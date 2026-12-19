import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Brand tokens. Every colour and typeface in the app comes from here.
abstract final class Palette {
  static const bg = Color(0xFF070C0F);
  static const surface = Color(0xFF0D1519);
  static const raised = Color(0xFF121E24);
  static const raisedAlt = Color(0xFF17262D);
  static const line = Color(0xFF1E2D34);
  static const lineSoft = Color(0xFF16242A);

  static const text = Color(0xFFE9F2F2);
  static const muted = Color(0xFF8FA5AC);
  static const faint = Color(0xFF5C7178);

  static const aqua = Color(0xFF3EE0C4);
  static const aquaDeep = Color(0xFF1FAE97);
  static const onAqua = Color(0xFF04211C);

  static const amber = Color(0xFFF3B65A);
  static const rose = Color(0xFFFF6E7C);
  static const blue = Color(0xFF6BB6FF);
}

abstract final class Space {
  static const xs = 4.0;
  static const sm = 8.0;
  static const md = 12.0;
  static const lg = 16.0;
  static const xl = 24.0;
  static const xxl = 32.0;
  static const xxxl = 48.0;
}

abstract final class Radii {
  static const sm = 10.0;
  static const md = 14.0;
  static const lg = 20.0;
  static const xl = 28.0;
}

TextStyle mono({
  double size = 14,
  FontWeight weight = FontWeight.w500,
  Color color = Palette.text,
  double? letterSpacing,
  double height = 1.15,
}) {
  return TextStyle(
    fontFamily: 'JetBrainsMono',
    fontSize: size,
    fontWeight: weight,
    color: color,
    letterSpacing: letterSpacing,
    height: height,
    fontFeatures: const [FontFeature.tabularFigures()],
  );
}

TextStyle figure({
  double size = 24,
  FontWeight weight = FontWeight.w600,
  Color color = Palette.text,
  double? letterSpacing,
  double height = 1.05,
}) {
  return TextStyle(
    fontFamily: 'Inter',
    fontSize: size,
    fontWeight: weight,
    color: color,
    letterSpacing: letterSpacing,
    height: height,
    fontFeatures: const [FontFeature.tabularFigures()],
  );
}

TextStyle ui({
  double size = 14,
  FontWeight weight = FontWeight.w400,
  Color color = Palette.text,
  double height = 1.45,
  double? letterSpacing,
}) {
  return TextStyle(
    fontFamily: 'Inter',
    fontSize: size,
    fontWeight: weight,
    color: color,
    height: height,
    letterSpacing: letterSpacing,
  );
}

ThemeData buildTheme() {
  const scheme = ColorScheme.dark(
    primary: Palette.aqua,
    onPrimary: Palette.onAqua,
    secondary: Palette.blue,
    onSecondary: Palette.bg,
    surface: Palette.surface,
    onSurface: Palette.text,
    error: Palette.rose,
    onError: Palette.bg,
    outline: Palette.line,
    outlineVariant: Palette.lineSoft,
    surfaceContainerHighest: Palette.raised,
  );

  final textTheme = TextTheme(
    displayLarge: ui(size: 44, weight: FontWeight.w600, height: 1.02, letterSpacing: -1.4),
    displayMedium: ui(size: 34, weight: FontWeight.w600, height: 1.05, letterSpacing: -0.9),
    headlineMedium: ui(size: 24, weight: FontWeight.w600, height: 1.15, letterSpacing: -0.4),
    headlineSmall: ui(size: 20, weight: FontWeight.w600, height: 1.2, letterSpacing: -0.2),
    titleLarge: ui(size: 18, weight: FontWeight.w600),
    titleMedium: ui(size: 15, weight: FontWeight.w600),
    bodyLarge: ui(size: 16, height: 1.5),
    bodyMedium: ui(size: 14, height: 1.5, color: Palette.muted),
    bodySmall: ui(size: 12, height: 1.45, color: Palette.faint),
    labelLarge: ui(size: 14, weight: FontWeight.w600),
    labelMedium: ui(size: 12, weight: FontWeight.w500, color: Palette.muted),
    labelSmall: ui(
      size: 10.5,
      weight: FontWeight.w600,
      color: Palette.faint,
      letterSpacing: 1.2,
    ),
  );

  return ThemeData(
    useMaterial3: true,
    brightness: Brightness.dark,
    colorScheme: scheme,
    fontFamily: 'Inter',
    scaffoldBackgroundColor: Palette.bg,
    canvasColor: Palette.bg,
    textTheme: textTheme,
    visualDensity: VisualDensity.standard,
    splashFactory: InkRipple.splashFactory,
    appBarTheme: const AppBarTheme(
      backgroundColor: Colors.transparent,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      iconTheme: IconThemeData(color: Palette.text),
      titleTextStyle: TextStyle(
        fontFamily: 'Inter',
        fontSize: 18,
        fontWeight: FontWeight.w600,
        color: Palette.text,
      ),
      systemOverlayStyle: SystemUiOverlayStyle(
        statusBarColor: Colors.transparent,
        statusBarIconBrightness: Brightness.light,
        systemNavigationBarColor: Palette.bg,
        systemNavigationBarIconBrightness: Brightness.light,
      ),
    ),
    dividerTheme: const DividerThemeData(color: Palette.lineSoft, thickness: 1, space: 1),
    navigationBarTheme: NavigationBarThemeData(
      height: 68,
      backgroundColor: Palette.surface,
      indicatorColor: Palette.aqua.withValues(alpha: 0.14),
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
      iconTheme: WidgetStateProperty.resolveWith((states) {
        final selected = states.contains(WidgetState.selected);
        return IconThemeData(color: selected ? Palette.aqua : Palette.muted, size: 24);
      }),
      labelTextStyle: WidgetStateProperty.resolveWith((states) {
        final selected = states.contains(WidgetState.selected);
        return ui(
          size: 11,
          weight: selected ? FontWeight.w600 : FontWeight.w500,
          color: selected ? Palette.aqua : Palette.muted,
        );
      }),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Palette.raised,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      hintStyle: ui(color: Palette.faint),
      labelStyle: ui(color: Palette.muted),
      errorStyle: ui(size: 12, color: Palette.rose),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.md),
        borderSide: const BorderSide(color: Palette.line),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.md),
        borderSide: const BorderSide(color: Palette.line),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.md),
        borderSide: const BorderSide(color: Palette.aqua, width: 1.4),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.md),
        borderSide: const BorderSide(color: Palette.rose),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.md),
        borderSide: const BorderSide(color: Palette.rose, width: 1.4),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Palette.aqua,
        foregroundColor: Palette.onAqua,
        disabledBackgroundColor: Palette.raisedAlt,
        disabledForegroundColor: Palette.faint,
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.md)),
        textStyle: ui(size: 15, weight: FontWeight.w600, color: Palette.onAqua),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: Palette.text,
        minimumSize: const Size.fromHeight(48),
        side: const BorderSide(color: Palette.line),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.md)),
        textStyle: ui(size: 14, weight: FontWeight.w600),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: Palette.aqua,
        minimumSize: const Size(48, 44),
        textStyle: ui(size: 13, weight: FontWeight.w600, color: Palette.aqua),
      ),
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: Palette.raisedAlt,
      contentTextStyle: ui(color: Palette.text),
      behavior: SnackBarBehavior.floating,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.sm),
        side: const BorderSide(color: Palette.line),
      ),
    ),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected) ? Palette.aqua : Palette.muted,
      ),
      trackColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected)
            ? Palette.aqua.withValues(alpha: 0.28)
            : Palette.raisedAlt,
      ),
      trackOutlineColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected) ? Palette.aqua.withValues(alpha: 0.4) : Palette.line,
      ),
    ),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: Palette.aqua),
    pageTransitionsTheme: const PageTransitionsTheme(
      builders: {
        TargetPlatform.android: PredictiveBackPageTransitionsBuilder(),
      },
    ),
  );
}

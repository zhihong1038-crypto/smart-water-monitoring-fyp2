import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class ConnectScreen extends StatefulWidget {
  const ConnectScreen({super.key});

  @override
  State<ConnectScreen> createState() => _ConnectScreenState();
}

class _ConnectScreenState extends State<ConnectScreen> {
  late final TextEditingController _url = TextEditingController(text: Session.I.baseUrl);
  bool _testing = false;
  bool? _reachable;
  String? _error;

  @override
  void dispose() {
    _url.dispose();
    super.dispose();
  }

  Future<void> _test() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _testing = true;
      _reachable = null;
      _error = null;
    });

    final client = ApiClient(baseUrl: Session.normaliseUrl(_url.text));
    final ok = await client.health();

    if (!mounted) return;
    setState(() {
      _testing = false;
      _reachable = ok;
      if (!ok) _error = 'No response. Check the address, Wi-Fi and that start.bat is running.';
    });
  }

  Future<void> _continue() async {
    final url = Session.normaliseUrl(_url.text);
    if (url.isEmpty) {
      setState(() => _error = 'Enter the server address.');
      return;
    }

    FocusScope.of(context).unfocus();
    await Session.I.setServer(url);
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewInsetsOf(context).bottom;

    return Scaffold(
      body: Stack(
        children: [
          Positioned(
            top: -220,
            left: -80,
            right: -80,
            height: 520,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: RadialGradient(
                  center: Alignment.topCenter,
                  radius: 1.05,
                  colors: [Palette.aqua.withValues(alpha: 0.13), Colors.transparent],
                ),
              ),
            ),
          ),
          SafeArea(
            child: SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(Space.xl, Space.xxl, Space.xl, Space.xl + bottom),
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: MediaQuery.sizeOf(context).height - 140),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const AppLogo(size: 48),
                        const SizedBox(width: Space.md),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Smart Water', style: ui(size: 16, weight: FontWeight.w600)),
                            Text(
                              'IoT · AI MONITORING',
                              style: ui(size: 9.5, weight: FontWeight.w600, color: Palette.aqua, letterSpacing: 1.6),
                            ),
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(height: Space.xxxl),
                    Text(
                      'Connect to\nyour meter.',
                      style: ui(size: 40, weight: FontWeight.w600, height: 1.04, letterSpacing: -1.3),
                    ),
                    const SizedBox(height: Space.md),
                    Text(
                      'Use the cloud server, or the LAN address of the PC running Laravel. '
                      'The phone needs internet, or the same Wi-Fi for LAN.',
                      style: ui(size: 13.5, color: Palette.muted, height: 1.55),
                    ),
                    const SizedBox(height: Space.xl),
                    AppPanel(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const FieldLabel('Server address', hint: 'HTTPS or LAN'),
                          TextField(
                            controller: _url,
                            keyboardType: TextInputType.url,
                            textInputAction: TextInputAction.done,
                            autocorrect: false,
                            enableSuggestions: false,
                            inputFormatters: [FilteringTextInputFormatter.deny(RegExp(r'\s'))],
                            style: mono(size: 10),
                            decoration: const InputDecoration(
                              hintText: 'https://water-monitor.nusadeltamqtt.online',
                              contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 16),
                            ),
                            onSubmitted: (_) => _test(),
                          ),
                          const SizedBox(height: Space.md),
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton(
                                  onPressed: _testing ? null : _test,
                                  child: _testing
                                      ? const SizedBox(
                                          width: 16,
                                          height: 16,
                                          child: CircularProgressIndicator(strokeWidth: 2),
                                        )
                                      : const Text('Test'),
                                ),
                              ),
                              const SizedBox(width: Space.sm),
                              Expanded(
                                child: PrimaryButton(
                                  label: 'Continue',
                                  icon: Icons.arrow_forward,
                                  onPressed: _testing ? null : _continue,
                                ),
                              ),
                            ],
                          ),
                          if (_reachable == true) ...[
                            const SizedBox(height: Space.md),
                            _InlineStatus(
                              icon: Icons.check_circle_outline,
                              color: Palette.aqua,
                              text: 'Server reachable. Continue to sign in.',
                            ),
                          ],
                          if (_reachable == false || _error != null) ...[
                            const SizedBox(height: Space.md),
                            _InlineStatus(
                              icon: Icons.error_outline,
                              color: Palette.rose,
                              text: _error ?? 'Could not reach the server.',
                            ),
                          ],
                        ],
                      ),
                    ),
                    const SizedBox(height: Space.md),
                    Wrap(
                      spacing: Space.sm,
                      runSpacing: Space.sm,
                      children: [
                        _ServerChip(
                          label: 'Cloud · HTTPS',
                          onTap: () => setState(
                            () => _url.text = 'https://water-monitor.nusadeltamqtt.online',
                          ),
                        ),
                        _ServerChip(
                          label: 'LAN · .57',
                          onTap: () => setState(() => _url.text = 'http://192.168.68.57:8090'),
                        ),
                        _ServerChip(
                          label: 'Windows · .52',
                          onTap: () => setState(() => _url.text = 'http://192.168.68.52:8090'),
                        ),
                      ],
                    ),
                    const SizedBox(height: Space.xxl),
                    Text(
                      'Cloud uses HTTPS. For LAN, run find-ip.bat on the PC and allow port 8090 '
                      'through the firewall once.',
                      style: ui(size: 10.5, color: Palette.faint, height: 1.5),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _InlineStatus extends StatelessWidget {
  const _InlineStatus({required this.icon, required this.color, required this.text});

  final IconData icon;
  final Color color;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 15, color: color),
        const SizedBox(width: Space.sm),
        Expanded(child: Text(text, style: ui(size: 11.5, color: color, height: 1.4))),
      ],
    );
  }
}

class _ServerChip extends StatelessWidget {
  const _ServerChip({required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ActionChip(
      onPressed: onTap,
      backgroundColor: Palette.raised,
      side: const BorderSide(color: Palette.line),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      label: Text(label, style: ui(size: 11, weight: FontWeight.w500, color: Palette.muted)),
    );
  }
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _obscure = true;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final email = _email.text.trim();
    final password = _password.text;

    if (email.isEmpty || password.isEmpty) {
      setState(() => _error = 'Enter your email and password.');
      return;
    }

    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      ({String token, Map<String, dynamic> user}) result;
      try {
        result = await Session.I.api.login(email, password);
      } on ApiException catch (e) {
        // A saved LAN or custom address that cannot be reached: try the
        // official server once and keep it if that works.
        if (e.status == null && Session.I.baseUrl != Session.defaultServer) {
          result = await ApiClient(baseUrl: Session.defaultServer).login(email, password);
          await Session.I.setServer(Session.defaultServer);
        } else {
          rethrow;
        }
      }
      await Session.I.setAuth(result.token, result.user);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = 'Sign in failed. Try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _fillDemo(String email) {
    setState(() {
      _email.text = email;
      _password.text = 'password';
      _error = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewInsetsOf(context).bottom;
    final host = Uri.tryParse(Session.I.baseUrl)?.host ?? Session.I.baseUrl;

    return Scaffold(
      body: SafeArea(
        child: SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(Space.xl, Space.lg, Space.xl, Space.xl + bottom),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const AppLogo(size: 36),
                  const Spacer(),
                  Flexible(
                    child: TextButton.icon(
                      onPressed: _busy ? null : () => Session.I.beginServerChange(),
                      icon: const Icon(Icons.dns_outlined, size: 15),
                      label: Text(
                        'Server · $host',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: mono(size: 10.5, color: Palette.muted),
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: Space.xxl),
              Text('Welcome\nback.', style: ui(size: 38, weight: FontWeight.w600, height: 1.05, letterSpacing: -1.2)),
              const SizedBox(height: Space.sm),
              Text('Sign in to monitor your water.', style: ui(size: 13.5, color: Palette.muted)),
              const SizedBox(height: Space.xxl),
              if (_error != null) ...[
                Container(
                  padding: const EdgeInsets.all(Space.md),
                  decoration: BoxDecoration(
                    color: Palette.rose.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(Radii.sm),
                    border: Border.all(color: Palette.rose.withValues(alpha: 0.3)),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(Icons.error_outline, size: 16, color: Palette.rose),
                      const SizedBox(width: Space.sm),
                      Expanded(child: Text(_error!, style: ui(size: 12, color: Palette.rose))),
                    ],
                  ),
                ),
                const SizedBox(height: Space.lg),
              ],
              const FieldLabel('Email'),
              TextField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                autocorrect: false,
                enableSuggestions: false,
                autofillHints: const [AutofillHints.email],
                style: ui(size: 14),
                decoration: const InputDecoration(hintText: 'owner@water.test'),
              ),
              const SizedBox(height: Space.lg),
              const FieldLabel('Password'),
              TextField(
                controller: _password,
                obscureText: _obscure,
                textInputAction: TextInputAction.done,
                autofillHints: const [AutofillHints.password],
                style: ui(size: 14),
                decoration: InputDecoration(
                  hintText: '••••••••',
                  suffixIcon: IconButton(
                    tooltip: _obscure ? 'Show password' : 'Hide password',
                    icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 19),
                    onPressed: () => setState(() => _obscure = !_obscure),
                  ),
                ),
                onSubmitted: (_) => _submit(),
              ),
              const SizedBox(height: Space.xl),
              PrimaryButton(label: 'Sign in', loading: _busy, onPressed: _submit),
              const SizedBox(height: Space.lg),
              Row(
                children: [
                  Expanded(child: Divider(color: Palette.line.withValues(alpha: 0.6))),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: Space.md),
                    child: Text('DEMO', style: ui(size: 9.5, weight: FontWeight.w600, color: Palette.faint, letterSpacing: 1.4)),
                  ),
                  Expanded(child: Divider(color: Palette.line.withValues(alpha: 0.6))),
                ],
              ),
              const SizedBox(height: Space.md),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: _busy ? null : () => _fillDemo('owner@water.test'),
                      child: const Text('Houseowner'),
                    ),
                  ),
                  const SizedBox(width: Space.sm),
                  Expanded(
                    child: OutlinedButton(
                      onPressed: _busy ? null : () => _fillDemo('resident@water.test'),
                      child: const Text('Resident'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: Space.md),
              Text(
                'Demo password: password',
                style: ui(size: 10.5, color: Palette.faint),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

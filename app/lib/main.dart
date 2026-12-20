import 'dart:async';

import 'package:app_links/app_links.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'bridge.dart';
import 'config.dart';
import 'push.dart';
import 'qr_screen.dart';
import 'update_check.dart';
import 'web_tab.dart';

final navKey = GlobalKey<NavigatorState>();

/// Firebase(푸시)가 준비됐는지 — 설정 파일이 없어도 앱은 그대로 쓸 수 있게
bool firebaseReady = false;

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  try {
    await Firebase.initializeApp();
    firebaseReady = true;
  } catch (e) {
    debugPrint('Firebase 준비 실패(푸시 없이 실행): $e');
  }
  Billing.instance.init(); // 구글 결제 (웹에서 켜면 써요)
  runApp(const LeadtokApp());
  if (firebaseReady) unawaited(PushService.instance.init().catchError((e) => debugPrint('푸시 준비 실패: $e')));
}

class LeadtokApp extends StatelessWidget {
  const LeadtokApp({super.key});

  @override
  Widget build(BuildContext context) {
    const c = Color(brand);
    return MaterialApp(
      title: '리드톡',
      navigatorKey: navKey,
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: c, primary: c),
        useMaterial3: true,
        appBarTheme: const AppBarTheme(centerTitle: false),
      ),
      home: const Shell(),
    );
  }
}

/// 리드톡 웹 화면 전체. 받은 알림 · 알림 설정도 웹 화면이라 앱 업데이트 없이 바뀌어요.
/// 앱 전용 링크: leadtok://inbox · leadtok://settings · leadtok://qr
class Shell extends StatefulWidget {
  const Shell({super.key});

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> with WidgetsBindingObserver {
  final _web = GlobalKey<WebTabState>();
  StreamSubscription<PushTap>? _sub;
  StreamSubscription<Uri>? _linkSub;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // 앱 켤 때 업데이트 확인 (강제 업데이트면 업데이트 전까지 사용 불가)
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final c = navKey.currentState?.overlay?.context;
      if (c != null) UpdateCheck.run(c, force: true);
    });
    _sub = PushService.instance.taps.stream.listen(_onTap);
    // 바깥 인터넷(크롬)에서 leadtok:// 링크로 앱에 돌아올 때 (페이스북 연결 등)
    try {
      _linkSub = AppLinks().uriLinkStream.listen((u) {
        if (u.scheme == appScheme) Future.delayed(const Duration(milliseconds: 300), () => _appLink(u));
      });
    } catch (e) {
      debugPrint('앱 링크 준비 실패: $e');
    }
    // 앱이 꺼져 있을 때 · 잠금 화면에서 누른 알림 (화면이 뜬 뒤에 열기)
    WidgetsBinding.instance.addPostFrameCallback((_) => Future.delayed(const Duration(milliseconds: 800), _openPending));
  }

  void _onTap(PushTap t) {
    if (WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed || _web.currentState == null) return; // 화면이 뜨면 _openPending 이 열어요
    PushService.instance.pending = null;
    _open(t);
  }

  void _openPending() {
    final t = PushService.instance.pending;
    if (t == null || !mounted) return;
    if (_web.currentState == null) {
      Future.delayed(const Duration(milliseconds: 500), _openPending);
      return;
    }
    PushService.instance.pending = null;
    _open(t);
  }

  void _open(PushTap t) {
    if (t.link.startsWith('http')) {
      _openLink(t.link);
    } else if (t.link.startsWith('$appScheme://')) {
      _appLink(Uri.parse(t.link));
    } else {
      _openLink(inboxUrl);
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      Future.delayed(const Duration(milliseconds: 400), _openPending); // 잠금을 풀고 돌아오면 누른 알림 화면으로
      final c = navKey.currentState?.overlay?.context;
      if (c != null) UpdateCheck.run(c); // 다시 열 때도 (30분에 한 번)
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _sub?.cancel();
    _linkSub?.cancel();
    super.dispose();
  }

  void _openLink(String link) {
    navKey.currentState?.popUntil((r) => r.isFirst);
    _web.currentState?.load(link);
  }

  Future<void> _openQr() async {
    final url = await navKey.currentState?.push<String>(MaterialPageRoute(builder: (_) => const QrScreen()));
    if (url != null && url.isNotEmpty) _openLink(url);
  }

  void _appLink(Uri uri) {
    switch (uri.host) {
      case 'inbox':
        _openLink(inboxUrl);
      case 'settings':
        _openLink(notifyUrl);
      case 'qr':
        _openQr();
      case 'home':
        _openLink(homeUrl);
      case 'open': // leadtok://open?u=https://leadtok.kr/... (리드톡 주소만)
        final u = uri.queryParameters['u'] ?? '';
        if (u.startsWith('$siteUrl/')) _openLink(u);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        if (await _web.currentState?.goBack() ?? false) return;
        await SystemNavigator.pop();
      },
      child: Scaffold(
        backgroundColor: Colors.white,
        body: SafeArea(
          child: WebTab(key: _web, initialUrl: homeUrl, onAppLink: _appLink),
        ),
      ),
    );
  }
}

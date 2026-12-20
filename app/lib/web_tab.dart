import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';

import 'bridge.dart';
import 'config.dart';

/// 홈페이지(그누보드)를 보여주는 화면
class WebTab extends StatefulWidget {
  const WebTab({super.key, required this.initialUrl, required this.onAppLink, this.onPageDone});
  final String initialUrl;

  /// 페이지를 다 불러왔을 때 (로그인 직후 설정 안내용)
  final void Function(String url)? onPageDone;

  /// leadtok://inbox 같은 앱 전용 링크
  final void Function(Uri uri) onAppLink;

  @override
  State<WebTab> createState() => WebTabState();
}

class WebTabState extends State<WebTab> {
  late final WebViewController _c;
  int _progress = 0;
  final _ready = Completer<void>();
  final Set<String> _bypass = {}; // 파일 받기가 아니었던 주소는 그냥 열어요

  // 아래로 당겨서 새로고침 (앱에서 손가락과 페이지 스크롤 위치를 직접 확인)
  static const _pullTrigger = 100.0;
  double _scrollY = 0;
  double? _startY;
  int _pointers = 0;
  double _pull = 0;
  bool _refreshing = false;

  void _down(PointerDownEvent e) {
    _pointers++;
    _startY = (_pointers == 1 && _scrollY <= 0 && !_refreshing) ? e.position.dy : null;
  }

  void _move(PointerMoveEvent e) {
    final s = _startY;
    if (s == null) return;
    if (_scrollY > 0 || _pointers > 1) {
      _startY = null;
      if (_pull != 0) setState(() => _pull = 0);
      return;
    }
    final d = (e.position.dy - s).clamp(0.0, 170.0);
    if (d != _pull) setState(() => _pull = d);
  }

  void _up(PointerEvent e) {
    _pointers = (_pointers - 1).clamp(0, 10);
    if (_startY != null && _pull >= _pullTrigger) {
      setState(() => _refreshing = true);
      _c.reload();
      Future.delayed(const Duration(seconds: 8), () {
        if (mounted && _refreshing) setState(() => _refreshing = false);
      });
    }
    _startY = null;
    if (_pull != 0) setState(() => _pull = 0);
  }

  @override
  void initState() {
    super.initState();
    _c = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.white)
      ..setNavigationDelegate(NavigationDelegate(
        onProgress: (p) {
          if (mounted) setState(() => _progress = p);
        },
        onPageStarted: (_) => _scrollY = 0,
        onPageFinished: (u) {
          if (mounted && _refreshing) setState(() => _refreshing = false);
          widget.onPageDone?.call(u);
          // 아직 끝내지 않은 결제가 있으면 새 화면에도 다시 알려 줘요
          for (final p in Billing.instance.pending()) {
            sendEvent('purchase', p);
          }
        },
        onNavigationRequest: (req) => _decide(req.url),
      ))
      ..setOnScrollPositionChange((c) => _scrollY = c.y)
      ..addJavaScriptChannel('LeadtokApp', onMessageReceived: (m) => _onBridge(m.message));
    Billing.instance.onEvent = sendEvent;
    _setup();
  }

  Future<void> _setup() async {
    final ua = await _c.getUserAgent();
    // 앱 버전은 설치된 앱에서 바로 읽어요 (홈페이지가 앱 버전·업데이트 여부를 보여 줘요)
    var ver = '';
    try {
      ver = (await PackageInfo.fromPlatform()).version;
    } catch (_) {}
    await _c.setUserAgent('${ua ?? ''} $appUserAgentName/${ver.isEmpty ? '1.0.0' : ver}');
    // 사진·파일 올리기 (고객센터 채팅 등)
    final pf = _c.platform;
    if (pf is AndroidWebViewController) {
      try {
        await pf.setOnShowFileSelector(_pickFiles);
      } catch (e) {
        debugPrint('파일 고르기 준비 실패: $e');
      }
    }
    await AppRules.load();
    await _c.loadRequest(Uri.parse(widget.initialUrl));
    if (!_ready.isCompleted) _ready.complete();
  }

  Future<void> load(String url) async {
    await _ready.future;
    await _c.loadRequest(Uri.parse(url));
  }

  Future<List<String>> _pickFiles(FileSelectorParams p) async {
    try {
      final img = p.acceptTypes.isNotEmpty && p.acceptTypes.every((t) => t.startsWith('image/'));
      final r = await FilePicker.platform.pickFiles(
        allowMultiple: p.mode == FileSelectorMode.openMultiple,
        type: img ? FileType.image : FileType.any,
      );
      if (r == null) return [];
      return r.files.where((f) => f.path != null).map((f) => Uri.file(f.path!).toString()).toList();
    } catch (e) {
      debugPrint('파일 고르기 실패: $e');
      return [];
    }
  }

  /// 웹 화면에 알려 주기: window.ltAppEvent(종류, 내용)
  void sendEvent(String type, Map<String, dynamic> data) {
    _c
        .runJavaScript('window.ltAppEvent&&window.ltAppEvent(${jsonEncode(type)},${jsonEncode(data)});')
        .catchError((_) {});
  }

  /// 웹 화면 → 앱: LeadtokApp.postMessage(JSON.stringify({act:'...', ...}))
  /// open(바깥으로 열기) · download(파일 저장) · share · copy · info · products · buy · finish · restore · rules · nav
  Future<void> _onBridge(String raw) async {
    Map m;
    try {
      m = jsonDecode(raw) as Map;
    } catch (_) {
      return;
    }
    final act = (m['act'] ?? '').toString();
    final cb = (m['cb'] ?? act).toString();
    try {
      switch (act) {
        case 'open':
          await _openExternal((m['url'] ?? '').toString());
        case 'nav':
          final u = (m['url'] ?? '').toString();
          if (u.isNotEmpty) {
            _bypass.add(u);
            await _c.loadRequest(Uri.parse(u));
          }
        case 'download':
          await saveAndShare((m['name'] ?? '').toString(), (m['mime'] ?? '').toString(), (m['b64'] ?? '').toString());
          sendEvent(cb, {'ok': true});
        case 'share':
          await Share.share((m['text'] ?? '').toString());
        case 'copy':
          await Clipboard.setData(ClipboardData(text: (m['text'] ?? '').toString()));
          sendEvent(cb, {'ok': true});
        case 'info':
          var ver = '', build = '';
          try {
            final i = await PackageInfo.fromPlatform();
            ver = i.version;
            build = i.buildNumber;
          } catch (_) {}
          sendEvent(cb, {'version': ver, 'build': build, 'platform': Platform.isAndroid ? 'android' : 'ios', 'bridge': 1});
        case 'rules':
          await AppRules.load();
          sendEvent(cb, {'ok': true});
        case 'products':
          sendEvent(cb, await Billing.instance.products((m['ids'] as List?) ?? const []));
        case 'buy':
          sendEvent(cb, await Billing.instance.buy(m));
        case 'finish':
          await Billing.instance.finish((m['id'] ?? '').toString());
          sendEvent(cb, {'ok': true});
        case 'restore':
          await Billing.instance.restore();
          sendEvent(cb, {'ok': true});
      }
    } catch (e) {
      sendEvent(cb, {'ok': false, 'error': '$e'});
    }
  }

  /// 파일 받기: 로그인된 화면 안에서 파일을 받아 앱으로 넘겨요 (앱 안 화면은 바로 내려받지 못해서)
  void _download(String url) {
    _c.runJavaScript('''(function(u){
  function send(o){LeadtokApp.postMessage(JSON.stringify(o));}
  fetch(u,{credentials:'include'}).then(function(r){
    var cd=r.headers.get('content-disposition')||'', ct=r.headers.get('content-type')||'';
    if(!/attachment/i.test(cd) && /text\/html/i.test(ct)){ send({act:'nav',url:u}); return; }
    var m=/filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(cd), n=m?decodeURIComponent(m[1]||m[2]):'';
    return r.blob().then(function(b){ var fr=new FileReader(); fr.onload=function(){ send({act:'download',name:n,mime:ct,b64:String(fr.result).split(',')[1]||''}); }; fr.readAsDataURL(b); });
  }).catch(function(){ send({act:'nav',url:u}); });
})(${jsonEncode(url)});''').catchError((_) {
      _bypass.add(url);
      _c.loadRequest(Uri.parse(url));
    });
  }

  Future<void> reload() => _c.reload();

  /// 뒤로 갈 페이지가 있으면 뒤로 가고 true
  Future<bool> goBack() async {
    if (await _c.canGoBack()) {
      await _c.goBack();
      return true;
    }
    return false;
  }

  static const _inside = {'http', 'https', 'about', 'data', 'blob', 'javascript'};

  NavigationDecision _decide(String url) {
    final uri = Uri.tryParse(url);
    if (uri == null) return NavigationDecision.prevent;
    // 앱 받기(apk · app.html)는 앱 화면 안에서 내려받을 수 없어서 바깥 인터넷(크롬 등)으로
    if ((uri.scheme == 'http' || uri.scheme == 'https') && (uri.path.toLowerCase().endsWith('.apk') || uri.path.endsWith('/app.html'))) {
      _openExternal(url);
      return NavigationDecision.prevent;
    }
    if (uri.scheme == 'http' || uri.scheme == 'https') {
      if (_bypass.remove(url)) return NavigationDecision.navigate;
      // 관리자 > 앱·푸시에서 정한 주소: 바깥 인터넷(크롬)으로 열기 · 파일로 받기
      if (AppRules.isExternal(url)) {
        _openExternal(url);
        return NavigationDecision.prevent;
      }
      if (AppRules.isDownload(url)) {
        _download(url);
        return NavigationDecision.prevent;
      }
    }
    if (_inside.contains(uri.scheme)) return NavigationDecision.navigate;
    if (uri.scheme == appScheme) {
      widget.onAppLink(uri);
      return NavigationDecision.prevent;
    }
    // 전화, 문자, 카카오톡, 카드사·결제 앱 등은 바깥 앱으로
    _openExternal(url);
    return NavigationDecision.prevent;
  }

  Future<void> _openExternal(String url) async {
    if (url.startsWith('intent:')) {
      // 예) intent://pay?x=1#Intent;scheme=ispmobile;package=kvp.jjy.MispAndroid320;end
      final hash = url.indexOf('#Intent;');
      final params = <String, String>{};
      if (hash >= 0) {
        for (final part in url.substring(hash + 8).split(';')) {
          final i = part.indexOf('=');
          if (i > 0) params[part.substring(0, i)] = part.substring(i + 1);
        }
      }
      final scheme = params['scheme'];
      if (scheme != null) {
        final rest = url.startsWith('intent://') ? url.substring(9, hash >= 0 ? hash : url.length) : '';
        if (await _launch('$scheme://$rest')) return;
      }
      final fallback = params['S.browser_fallback_url'];
      if (fallback != null && await _launch(Uri.decodeComponent(fallback))) return;
      final pkg = params['package'];
      if (pkg != null) await _launch('market://details?id=$pkg');
      return;
    }
    if (!await _launch(url) && url.startsWith('market:') == false && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('연결할 앱이 설치되어 있지 않아요')),
      );
    }
  }

  Future<bool> _launch(String url) async {
    try {
      return await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    } catch (_) {
      return false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _pull >= _pullTrigger;
    final showing = _pull > 8 || _refreshing;
    final top = _refreshing ? 16.0 : (_pull * 0.6 - 44);
    return Stack(
      children: [
        // Listener는 손가락 동작을 가로채지 않고 보기만 해요 (홈페이지 터치는 그대로)
        Listener(
          onPointerDown: _down,
          onPointerMove: _move,
          onPointerUp: _up,
          onPointerCancel: _up,
          child: WebViewWidget(controller: _c),
        ),
        if (_progress < 100)
          LinearProgressIndicator(
            value: _progress / 100,
            minHeight: 2,
            backgroundColor: Colors.transparent,
          ),
        if (showing)
          Positioned(
            top: top,
            left: 0,
            right: 0,
            child: IgnorePointer(
              child: Center(
                child: Material(
                  elevation: 3,
                  shape: const CircleBorder(),
                  color: Colors.white,
                  child: SizedBox(
                    width: 40,
                    height: 40,
                    child: _refreshing
                        ? const Padding(
                            padding: EdgeInsets.all(10),
                            child: CircularProgressIndicator(strokeWidth: 2.4),
                          )
                        : Transform.rotate(
                            angle: _pull / 30,
                            child: Icon(
                              Icons.refresh,
                              color: ready ? const Color(0xFF0B6F64) : const Color(brand),
                            ),
                          ),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

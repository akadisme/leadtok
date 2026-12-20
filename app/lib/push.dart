import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:webview_flutter/webview_flutter.dart';

import 'api.dart';

/// 알림을 눌렀을 때 전달되는 내용
class PushTap {
  const PushTap(this.nid, this.link);
  final int nid;
  final String link;
}

/// 푸시 수신 · 기기 등록 (어떤 알림을 받을지는 리드톡 웹의 [알림 설정]에서 정해요)
class PushService {
  PushService._();
  static final PushService instance = PushService._();

  final _local = FlutterLocalNotificationsPlugin();

  /// 알림을 눌렀을 때
  final taps = StreamController<PushTap>.broadcast();

  /// 화면이 아직 준비 안 됐을 때(잠금 화면 · 앱이 막 켜지는 중) 누른 알림 — 화면이 뜨면 열어요
  PushTap? pending;

  String? token;
  String appVersion = '';

  static const _channel = AndroidNotificationChannel(
    'default',
    '알림',
    description: '리드톡 알림',
    importance: Importance.high,
  );

  Future<void> init() async {
    try {
      appVersion = (await PackageInfo.fromPlatform()).version;
    } catch (_) {}

    await _local.initialize(
      const InitializationSettings(
        android: AndroidInitializationSettings('ic_stat_notify'),
        iOS: DarwinInitializationSettings(),
      ),
      onDidReceiveNotificationResponse: (resp) {
        final p = resp.payload;
        if (p != null && p.isNotEmpty) {
          _emit(Map<String, dynamic>.from(jsonDecode(p) as Map));
        }
      },
    );
    await _local
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
        ?.createNotificationChannel(_channel);

    final fm = FirebaseMessaging.instance;
    await fm.requestPermission();
    await fm.setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true);

    FirebaseMessaging.onMessage.listen(_onForeground);
    FirebaseMessaging.onMessageOpenedApp.listen((m) => _emit(m.data));
    fm.onTokenRefresh.listen((t) {
      token = t;
      _setSiteCookie(t);
      register();
    });

    // 앱이 꺼진 상태에서 알림을 눌러 실행된 경우
    final first = await fm.getInitialMessage();
    if (first != null) {
      Future.delayed(const Duration(milliseconds: 600), () => _emit(first.data));
    }

    try {
      token = await fm.getToken();
    } catch (e) {
      debugPrint('토큰 받기 실패: $e');
    }
    final t = token;
    if (t != null) await _setSiteCookie(t);
    await register();
  }

  /// 리드톡 웹이 로그인한 회원과 이 기기를 연결할 수 있게 쿠키로 전달
  Future<void> _setSiteCookie(String t) async {
    try {
      await WebViewCookieManager().setCookie(
        WebViewCookie(name: 'lt_device', value: t, domain: '.leadtok.kr', path: '/'),
      );
    } catch (e) {
      debugPrint('쿠키 설정 실패: $e');
    }
  }

  /// 앱을 보고 있을 때 온 알림도 화면 위에 띄움
  Future<void> _onForeground(RemoteMessage m) async {
    final n = m.notification;
    if (n == null || !Platform.isAndroid) return; // 아이폰은 시스템이 표시
    await _local.show(
      DateTime.now().millisecondsSinceEpoch ~/ 1000 % 100000000,
      n.title,
      n.body,
      NotificationDetails(
        android: AndroidNotificationDetails(
          _channel.id,
          _channel.name,
          channelDescription: _channel.description,
          importance: Importance.high,
          priority: Priority.high,
          icon: 'ic_stat_notify',
          styleInformation: BigTextStyleInformation(n.body ?? '', contentTitle: n.title),
        ),
      ),
      payload: jsonEncode(m.data),
    );
  }

  void _emit(Map<String, dynamic> data) {
    final tap = PushTap(int.tryParse('${data['nid'] ?? ''}') ?? 0, '${data['link'] ?? ''}');
    markOpened(tap.nid);
    pending = tap; // 화면에서 열면 지워요 (잠금 해제 뒤에도 열리게)
    if (taps.hasListener) taps.add(tap);
  }

  /// 앱이 켜질 때마다 서버에 기기 등록
  Future<void> register() async {
    final t = token;
    if (t == null) return;
    try {
      await Api.post('/register.php', {
        'token': t,
        'platform': Platform.isIOS ? 'ios' : 'android',
        'app_version': appVersion,
      });
    } catch (e) {
      debugPrint('기기 등록 실패: $e');
    }
  }

  Future<void> markOpened(int nid) async {
    final t = token;
    if (nid <= 0 || t == null) return;
    try {
      await Api.post('/open.php', {'token': t, 'nid': nid});
    } catch (_) {}
  }
}

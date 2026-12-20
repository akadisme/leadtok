import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:in_app_purchase/in_app_purchase.dart';
import 'package:in_app_purchase_android/billing_client_wrappers.dart' show ReplacementMode;
import 'package:in_app_purchase_android/in_app_purchase_android.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config.dart';

/// 앱 규칙: 바깥 인터넷(크롬)으로 열 주소 · 파일로 받을 주소
/// 리드톡 관리자 > 앱·푸시에서 바꾸면 앱 업데이트 없이 바로 적용돼요.
class AppRules {
  static List<String> external = ['/dialog/oauth', 'facebook.com/login'];
  static List<String> download = ['excel=1', '.csv', '.xlsx'];

  static List<String> _list(dynamic v, List<String> def) =>
      v is List ? v.map((e) => e.toString()).where((e) => e.trim().isNotEmpty).toList() : def;

  static void _apply(Map<String, dynamic> j) {
    external = _list(j['external'], external);
    download = _list(j['download'], download);
  }

  static Future<void> load() async {
    try {
      final p = await SharedPreferences.getInstance();
      final saved = p.getString('app_rules');
      if (saved != null) _apply(jsonDecode(saved) as Map<String, dynamic>);
    } catch (_) {}
    try {
      final r = await http.get(Uri.parse('$apiBase/config.php')).timeout(const Duration(seconds: 6));
      if (r.statusCode == 200) {
        final j = jsonDecode(r.body) as Map<String, dynamic>;
        _apply(j);
        final p = await SharedPreferences.getInstance();
        await p.setString('app_rules', r.body);
      }
    } catch (e) {
      debugPrint('앱 규칙 받기 실패(저장해 둔 것 사용): $e');
    }
  }

  static bool _match(String url, List<String> rules) {
    final u = url.toLowerCase();
    for (final r in rules) {
      final x = r.trim().toLowerCase();
      if (x.isNotEmpty && u.contains(x)) return true;
    }
    return false;
  }

  static bool isExternal(String url) => _match(url, external);
  static bool isDownload(String url) => _match(url, download);
}

/// 받은 파일을 휴대폰에 잠깐 저장하고 저장·공유 창을 띄워요 (드라이브 저장, 카톡 보내기 등)
Future<void> saveAndShare(String name, String mime, String b64) async {
  final bytes = base64Decode(b64);
  final dir = await getTemporaryDirectory();
  var n = name.trim().replaceAll(RegExp(r'[\\/:*?"<>|]'), '_');
  if (n.isEmpty) n = 'leadtok_${DateTime.now().millisecondsSinceEpoch}.csv';
  final f = File('${dir.path}/$n');
  await f.writeAsBytes(bytes, flush: true);
  await Share.shareXFiles([XFile(f.path, mimeType: mime.isEmpty ? null : mime.split(';').first.trim(), name: n)], subject: n);
}

/// 구글 플레이(나중에 애플) 결제 — 웹 화면이 LeadtokApp.postMessage 로 부르고, 결과는 window.ltAppEvent 로 받아요.
/// 상품·가격·버튼은 모두 웹에서 정해서 앱 업데이트가 필요 없어요.
class Billing {
  Billing._();
  static final instance = Billing._();

  final InAppPurchase _iap = InAppPurchase.instance;
  StreamSubscription<List<PurchaseDetails>>? _sub;
  final Map<String, ProductDetails> _products = {}; // 상품id|offer → 상품
  final Map<String, PurchaseDetails> _open = {}; // 아직 끝내지 않은 결제 (서버 확인 후 finish)
  final Map<String, PurchaseDetails> _owned = {}; // 상품id → 마지막 결제 (요금제 바꿀 때)

  void Function(String type, Map<String, dynamic> data)? onEvent;

  void init() {
    if (_sub != null) return;
    try {
      _sub = _iap.purchaseStream.listen(_onPurchases, onError: (e) => _emit('purchase_error', {'error': '$e'}));
    } catch (e) {
      debugPrint('결제 준비 실패: $e');
    }
  }

  void _emit(String t, Map<String, dynamic> d) => onEvent?.call(t, d);

  Map<String, dynamic> _pd(PurchaseDetails p) => {
        'id': p.purchaseID ?? '',
        'product': p.productID,
        'status': p.status.name,
        'token': p.verificationData.serverVerificationData,
        'source': p.verificationData.source,
        'date': p.transactionDate ?? '',
        'error': p.error?.message ?? '',
        'platform': Platform.isAndroid ? 'android' : 'ios',
      };

  void _onPurchases(List<PurchaseDetails> list) {
    for (final p in list) {
      if (p.status == PurchaseStatus.purchased || p.status == PurchaseStatus.restored) _owned[p.productID] = p;
      if (p.pendingCompletePurchase) {
        if (p.status == PurchaseStatus.error || p.status == PurchaseStatus.canceled) {
          _iap.completePurchase(p);
        } else {
          _open[p.purchaseID ?? p.productID] = p;
        }
      }
      _emit('purchase', _pd(p));
    }
  }

  /// 아직 끝내지 않은 결제 (페이지가 새로 열리면 다시 알려 줘요)
  List<Map<String, dynamic>> pending() => _open.values.map(_pd).toList();

  Future<Map<String, dynamic>> products(List ids) async {
    if (!await _iap.isAvailable()) return {'ok': false, 'error': '결제를 쓸 수 없는 휴대폰이에요', 'items': []};
    final r = await _iap.queryProductDetails(ids.map((e) => e.toString()).toSet());
    final items = <Map<String, dynamic>>[];
    for (final p in r.productDetails) {
      final offer = p is GooglePlayProductDetails ? (p.offerToken ?? '') : '';
      _products['${p.id}|$offer'] = p;
      _products.putIfAbsent('${p.id}|', () => p);
      items.add({'id': p.id, 'title': p.title, 'description': p.description, 'price': p.price, 'raw': p.rawPrice, 'currency': p.currencyCode, 'offer': offer});
    }
    return {'ok': true, 'items': items, 'missing': r.notFoundIDs, 'error': r.error?.message ?? ''};
  }

  ReplacementMode _mode(String? m) {
    switch (m) {
      case 'charge_prorated':
        return ReplacementMode.chargeProratedPrice;
      case 'without_proration':
        return ReplacementMode.withoutProration;
      case 'deferred':
        return ReplacementMode.deferred;
      case 'charge_full':
        return ReplacementMode.chargeFullPrice;
      default:
        return ReplacementMode.withTimeProration;
    }
  }

  Future<Map<String, dynamic>> buy(Map m) async {
    final id = (m['product'] ?? '').toString();
    final offer = (m['offer'] ?? '').toString();
    final kind = (m['kind'] ?? 'subs').toString();
    final account = (m['account'] ?? '').toString();
    if (id.isEmpty) return {'ok': false, 'error': '상품이 없어요'};
    var pd = _products['$id|$offer'] ?? _products['$id|'];
    if (pd == null) {
      await products([id]);
      pd = _products['$id|$offer'] ?? _products['$id|'];
    }
    if (pd == null) return {'ok': false, 'error': '상품을 찾지 못했어요'};

    PurchaseParam param;
    if (Platform.isAndroid) {
      ChangeSubscriptionParam? change;
      final old = (m['old'] ?? '').toString();
      if (old.isNotEmpty) {
        if (_owned[old] == null) {
          await _iap.restorePurchases();
          await Future.delayed(const Duration(milliseconds: 1500));
        }
        final o = _owned[old];
        if (o is GooglePlayPurchaseDetails) {
          change = ChangeSubscriptionParam(oldPurchaseDetails: o, replacementMode: _mode(m['mode']?.toString()));
        }
      }
      param = GooglePlayPurchaseParam(productDetails: pd, applicationUserName: account.isEmpty ? null : account, changeSubscriptionParam: change);
    } else {
      param = PurchaseParam(productDetails: pd, applicationUserName: account.isEmpty ? null : account);
    }
    final started = kind == 'consumable'
        ? await _iap.buyConsumable(purchaseParam: param)
        : await _iap.buyNonConsumable(purchaseParam: param);
    return {'ok': started};
  }

  Future<void> finish(String id) async {
    final p = _open.remove(id);
    if (p != null) await _iap.completePurchase(p);
  }

  Future<void> restore() => _iap.restorePurchases();
}

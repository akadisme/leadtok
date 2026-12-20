import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import 'config.dart';

/// 📷 PC QR 로그인: PC 화면의 QR을 찍으면 이 휴대폰(로그인된 앱)으로 PC 로그인을 허락해요
class QrScreen extends StatefulWidget {
  const QrScreen({super.key});

  @override
  State<QrScreen> createState() => _QrScreenState();
}

class _QrScreenState extends State<QrScreen> {
  final _c = MobileScannerController(detectionSpeed: DetectionSpeed.noDuplicates);
  bool _done = false;

  void _onDetect(BarcodeCapture cap) {
    if (_done) return;
    for (final b in cap.barcodes) {
      final v = b.rawValue ?? '';
      if (v.startsWith(siteUrl) || v.startsWith(siteUrl.replaceFirst('https://', 'https://www.'))) {
        _done = true;
        Navigator.of(context).pop(v);
        return;
      }
    }
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('리드톡 로그인 QR이 아니에요. PC의 리드톡 QR 로그인 화면을 찍어 주세요.')));
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFF0B2E2A),
      appBar: AppBar(
        title: const Text('PC QR 로그인', style: TextStyle(fontWeight: FontWeight.w800)),
        backgroundColor: const Color(brand),
        foregroundColor: Colors.white,
      ),
      body: Stack(
        children: [
          MobileScanner(
            controller: _c,
            onDetect: _onDetect,
            errorBuilder: (context, error, child) => const Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('카메라를 켤 수 없어요.\n휴대폰 설정 → 앱 → 리드톡 → 권한에서 카메라를 허용해 주세요.',
                    textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontSize: 16, height: 1.6)),
              ),
            ),
          ),
          Center(
            child: Container(
              width: 240,
              height: 240,
              decoration: BoxDecoration(border: Border.all(color: Colors.white, width: 3), borderRadius: BorderRadius.circular(20)),
            ),
          ),
          const Positioned(
            left: 20,
            right: 20,
            bottom: 40,
            child: Text('PC에서 리드톡 로그인 → [QR코드 로그인]을 누르고\n화면의 QR을 네모 안에 맞춰 주세요.',
                textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontSize: 16, height: 1.6, fontWeight: FontWeight.w600)),
          ),
        ],
      ),
    );
  }
}

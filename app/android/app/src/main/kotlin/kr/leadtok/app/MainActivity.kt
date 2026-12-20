package kr.leadtok.app

import android.os.Build
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "leadtok/app").setMethodCallHandler { call, result ->
            when (call.method) {
                // 플레이스토어에서 받은 앱인지 (업데이트 안내를 스토어로 보낼지 · 다운로드 페이지로 보낼지)
                "installer" -> result.success(runCatching {
                    if (Build.VERSION.SDK_INT >= 30) packageManager.getInstallSourceInfo(packageName).installingPackageName
                    else @Suppress("DEPRECATION") packageManager.getInstallerPackageName(packageName)
                }.getOrNull() ?: "")
                else -> result.notImplemented()
            }
        }
    }
}

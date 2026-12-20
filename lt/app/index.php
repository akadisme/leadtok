<?php
// 📱 리드톡 앱 받기 (안드로이드 APK) · 앱에서 열면 지금 버전과 업데이트 여부
include_once(__DIR__.'/_common.php');
$l = lt_app_latest();
$mine = lt_app_version();
$newer = $mine !== '' && $l['version'] !== '' && lt_ver_cmp($mine, $l['version']) < 0;
$is_android = stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'android') !== false;
$is_ios = (bool)preg_match('/iphone|ipad/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
$GLOBALS['lt_seo'] = ['desc' => '리드톡 앱으로 메타·인스타·당근 리드폼 알림과 설정을 휴대폰에서 간편하게 확인하세요.', 'url' => LT_URL.'/app/'];
lt_head('앱 받기', 'app');
?>
<style>
.ap-hero{text-align:center;padding:26px 16px 8px}
.ap-hero img{width:96px;height:96px;border-radius:22px;box-shadow:0 6px 20px rgba(10,120,110,.25)}
.ap-hero h1{font-size:26px;margin:14px 0 6px}
.ap-hero p{font-size:16px;color:#556;margin:0 0 4px;line-height:1.6}
.ap-ver{display:inline-block;margin:10px 0 0;padding:6px 14px;border-radius:99px;background:#eef7f5;color:#0b6f64;font-weight:700;font-size:14.5px}
.ap-btns{display:flex;flex-direction:column;gap:10px;max-width:380px;margin:20px auto 0}
.ap-btns .lt-btn{font-size:17px;padding:15px 18px;justify-content:center}
.ap-steps{max-width:560px;margin:0 auto}
.ap-steps li{font-size:15.5px;line-height:1.7;margin-bottom:8px}
.ap-qr{display:flex;gap:18px;align-items:center;justify-content:center;flex-wrap:wrap;margin-top:6px}
.ap-qr #qr{background:#fff;padding:10px;border:1px solid var(--line);border-radius:12px}
.ap-qr #qr img,.ap-qr #qr canvas{display:block;width:150px;height:150px}
.ap-upd{background:#fff6e0;color:#8a4b00;border-radius:12px;padding:12px 14px;font-weight:700;margin:14px auto 0;max-width:420px;font-size:15px}
</style>
<div class="lt-wrap">
  <div class="lt-card ap-hero">
    <img src="<?php echo LT_URL; ?>/assets/icon/icon192.png" alt="리드톡">
    <h1>리드톡 앱</h1>
    <p>메타·인스타·당근 리드폼 알림과 설정을<br>휴대폰에서 간편하게 확인하세요.</p>
    <?php if ($mine !== '') { ?>
      <div class="ap-ver">지금 쓰는 앱 v<?php echo lt_h($mine); ?><?php echo ($l['version'] !== '' && !$newer) ? ' · 최신 버전이에요 ✅' : ''; ?></div>
      <?php if ($newer) { ?><div class="ap-upd">✨ 새 버전 v<?php echo lt_h($l['version']); ?>이 나왔어요. 아래 버튼으로 받아 설치하면 그대로 업데이트돼요.</div><?php } ?>
    <?php } elseif ($l['version'] !== '') { ?>
      <div class="ap-ver">최신 버전 v<?php echo lt_h($l['version']); ?><?php echo $l['date'] ? ' · '.lt_h(substr($l['date'], 0, 10)) : ''; ?></div>
    <?php } ?>
    <div class="ap-btns">
      <?php if ($l['version'] !== '') { ?>
        <a class="lt-btn" href="<?php echo lt_h(lt_app_apk_url()); ?>">📥 <?php echo $newer ? '새 버전 받기' : '안드로이드 앱 받기'; ?></a>
      <?php } else { ?>
        <span class="lt-btn gray">안드로이드 앱 준비 중이에요</span>
      <?php } ?>
      <?php if (lt_setting('app_store_url')) { ?><a class="lt-btn line" href="<?php echo lt_h(lt_setting('app_store_url')); ?>">▶ 구글 플레이에서 받기</a><?php } ?>
      <span class="lt-btn line" style="cursor:default;opacity:.7">🍎 아이폰 앱은 곧 나와요</span>
    </div>
  </div>

  <?php if (!$is_android && !$is_ios && $l['version'] !== '') { ?>
  <div class="lt-card">
    <h2>휴대폰으로 받기</h2>
    <div class="ap-qr">
      <div id="qr"></div>
      <p class="lt-muted" style="margin:0;font-size:15px;line-height:1.7">안드로이드 휴대폰 카메라로<br>QR을 찍으면 바로 받을 수 있어요.</p>
    </div>
  </div>
  <script src="/qrlogin/js/qrcode.js?v=1"></script>
  <script>(function(){try{var q=qrcode(0,'M');q.addData(<?php echo json_encode(LT_URL.'/app/'); ?>);q.make();document.getElementById('qr').innerHTML=q.createImgTag(5,0);}catch(e){}})();</script>
  <?php } ?>

  <div class="lt-card">
    <h2>설치 방법 (안드로이드)</h2>
    <ol class="ap-steps">
      <li><b>[안드로이드 앱 받기]</b>를 눌러 파일을 받아요.</li>
      <li>다 받으면 알림창이나 <b>내 파일 → 다운로드</b>에서 <b>leadtok-app.apk</b>를 눌러요.</li>
      <li>"출처를 알 수 없는 앱" 안내가 나오면 <b>[설정] → 이 출처 허용</b>을 켜고 돌아와요.</li>
      <li><b>[설치]</b>를 누르면 끝! 앱을 열고 리드톡 아이디로 로그인하세요. 직접 로그아웃하기 전까지 로그인이 계속 유지돼요.</li>
    </ol>
    <p class="lt-muted">업데이트할 때도 같은 방법으로 받아 설치하면 기존 앱 위에 그대로 업데이트돼요. 받은 리드와 설정은 그대로 남아요.</p>
  </div>
</div>
<?php lt_tail();

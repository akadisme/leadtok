<?php
include_once(__DIR__.'/_common.php');
lt_require_member();
if (!lt_setting('meta_app_id')) lt_go(LT_URL.'/connect.php', '메타 앱 설정이 아직 없어요.', 'err');
// 앱: 페이스북은 앱 안 화면에서 로그인을 막아서 바깥 인터넷(크롬)으로 열어요 → 끝나면 앱으로 돌아와요
if (lt_is_app()) {
    $state = lt_app_ticket_new('fb', $member['mb_id']);
    $u = meta_login_url($state);
    lt_head('페이스북 연결', 'meta'); ?>
<div class="lt-wrap" style="max-width:560px">
  <div class="lt-card" style="text-align:center">
    <h1 class="lt-h1">페이스북 연결 창을 열어요</h1>
    <p class="lt-desc">크롬 같은 인터넷 창에서 페이스북 확인을 마치면<br>[리드톡 앱으로 돌아가기]를 눌러 주세요.</p>
    <div class="lt-actions" style="justify-content:center"><a class="lt-btn fb" href="<?php echo lt_h($u); ?>">페이스북 연결 창 열기</a></div>
  </div>
</div>
<script>setTimeout(function(){location.href=<?php echo json_encode($u); ?>;},200);</script>
<?php lt_tail(); exit;
}
$state = bin2hex(random_bytes(16));
set_session('lt_fb_state', $state);
header('Location: '.meta_login_url($state));
exit;

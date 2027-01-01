<?php
// 2단계 인증 — 새 기기 로그인 때 인증번호 확인 (지금은 메일 · 카카오톡은 나중에 선택지로)
include_once(__DIR__.'/_common.php');
$w = json_decode((string)get_session('lt_otp_wait'), true);
if (!$w || empty($w['id']) || $w['t'] < time() - 900) { set_session('lt_otp_wait', ''); lt_go(G5_BBS_URL.'/login.php', '로그인을 다시 해 주세요.', 'err'); }
$mb = get_member($w['id']);
if (!$mb) lt_go(G5_BBS_URL.'/login.php', '로그인을 다시 해 주세요.', 'err');

$finish = function () use ($w, $mb) {
    set_session('lt_otp_wait', '');
    set_session('ss_mb_id', $mb['mb_id']);
    if (function_exists('generate_mb_key')) generate_mb_key($mb);
    if (function_exists('update_auth_session_token')) update_auth_session_token($mb['mb_datetime']);
    if (!empty($w['keep']) && function_exists('lt_keep_issue')) lt_keep_issue($mb['mb_id']);
    sql_query("update lt_login_log set ok=1 where mb_id='".lt_esc($mb['mb_id'])."' and fp='".lt_esc($w['fp'])."' and ok=0");
    $url = (string)$w['url'];
    if ($url === '' || !preg_match('#^(/|'.preg_quote(G5_URL, '#').')#', $url) || strpos($url, '//') === 0) $url = LT_URL.'/';
    lt_go($url);
};

if (!lt_otp_ready()) $finish(); // 인증번호를 보낼 수 없는 동안은 막지 않아요 (새 기기 알림은 그대로 가요)

$msg = ''; $type = 'ok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    if (lt_in('act') === 'resend') {
        $o = json_decode((string)get_session('lt_otp_code'), true);
        if ($o && $o['sent'] > time() - 60) { $msg = '1분 뒤에 다시 받을 수 있어요.'; $type = 'err'; }
        else { $r = lt_otp_send($mb['mb_id']); $msg = $r['msg']; $type = $r['ok'] ? 'ok' : 'err'; }
    } else {
        $r = lt_otp_check($mb['mb_id'], lt_in('code'));
        if ($r['ok']) $finish();
        $msg = $r['msg']; $type = 'err';
    }
} elseif (!get_session('lt_otp_code')) {
    $r = lt_otp_send($mb['mb_id']); $msg = $r['msg']; $type = $r['ok'] ? 'ok' : 'err';
}
lt_head('2단계 인증', 'landing');
?>
<div class="lt-wrap" style="max-width:440px;padding-top:30px">
  <div class="lt-card lt-form" style="text-align:center">
    <div style="font-size:40px">🔐</div>
    <h1 class="lt-h1">2단계 인증</h1>
    <p class="lt-desc">처음 보는 기기에서 로그인했어요.<br><?php echo lt_otp_via() === 'mail' ? '가입 메일로' : '카카오톡으로'; ?> 받은 인증번호 6자리를 넣어 주세요.</p>
    <?php if ($msg) echo '<div class="lt-alert '.($type === 'err' ? 'err' : 'ok').'">'.lt_h($msg).'</div>'; ?>
    <form method="post"><?php echo lt_token_field(); ?>
      <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" style="text-align:center;font-size:26px;letter-spacing:8px" autofocus required>
      <button class="lt-btn" style="width:100%;margin-top:12px">확인</button></form>
    <form method="post" style="margin-top:10px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="resend"><button class="lt-btn gray xs">인증번호 다시 받기</button></form>
    <p class="lt-muted" style="margin-top:14px">한 번 인증한 기기는 다음부터 묻지 않아요. 인증번호는 5분 동안 쓸 수 있어요.</p>
    <a href="<?php echo G5_BBS_URL; ?>/logout.php" class="lt-muted">다른 계정으로 로그인</a>
  </div>
</div>
<?php lt_tail();

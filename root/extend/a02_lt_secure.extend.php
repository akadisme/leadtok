<?php
/**
 * 🔐 리드톡 로그인 보안
 *  · 새 기기(처음 보는 브라우저)에서 로그인하면 → 앱 알림 (기기·IP·시간 + 비밀번호 바꾸기 버튼) · 실제 발송은 리드톡 화면/자동실행에서
 *  · [내 정보 > 2단계 인증]을 켠 회원: 새 기기에서 로그인하면 카카오 알림톡 인증번호를 한 번 더 확인 (/lt/otp.php)
 *  · 기기 구분: 브라우저 쿠키 lt_dev (10년) 의 해시
 * 위치: /var/www/leadtok/extend/a02_lt_secure.extend.php
 */
if (!defined('_GNUBOARD_')) exit;

function lt_sec_dev()
{
    $v = isset($_COOKIE['lt_dev']) ? (string)$_COOKIE['lt_dev'] : '';
    if (!preg_match('/^[a-f0-9]{32}$/', $v)) {
        $v = bin2hex(random_bytes(16));
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        @setcookie('lt_dev', $v, array('expires' => G5_SERVER_TIME + 86400 * 3650, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
        $_COOKIE['lt_dev'] = $v;
    }
    return sha1('ltdev|'.$v);
}

function lt_sec_on_login($mb, $link = '', $is_social = false)
{
    if (empty($mb['mb_id'])) return;
    $chk = sql_fetch(" show tables like 'lt_login_log' ", false);
    if (!$chk) return;
    $id = sql_real_escape_string($mb['mb_id']);
    $fp = lt_sec_dev();
    $known = sql_fetch(" select id from lt_login_log where mb_id = '{$id}' and fp = '{$fp}' and ok = 1 limit 1 ", false);
    $first = !sql_fetch(" select id from lt_login_log where mb_id = '{$id}' and ok = 1 limit 1 ", false); // 기록이 처음이면 알림 없이 이 기기를 기억
    $lm = sql_fetch(" select otp_on from lt_member where mb_id = '{$id}' ", false);
    $ip = sql_real_escape_string($_SERVER['REMOTE_ADDR'] ?? '');
    $ua = sql_real_escape_string(substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255));
    // 2단계 인증: 처음 보는 기기면 로그인을 잠깐 멈추고 인증번호 확인 화면으로
    if (!$known && !empty($lm['otp_on'])) {
        sql_query(" insert into lt_login_log set mb_id = '{$id}', ip = '{$ip}', ua = '{$ua}', fp = '{$fp}', ok = 0, alerted = 1, created_at = '".G5_TIME_YMDHIS."' ", false);
        set_session('ss_mb_id', '');
        set_session('ss_mb_key', '');
        set_session('lt_otp_wait', json_encode(array('id' => $mb['mb_id'], 'fp' => $fp, 'url' => (string)$link, 'keep' => !empty($_POST['auto_login']) ? 1 : 0, 't' => G5_SERVER_TIME)));
        goto_url(G5_URL.'/lt/otp.php');
        exit;
    }
    // 기록 (새 기기면 alerted=0 → 리드톡 화면을 열 때 앱 알림)
    sql_query(" insert into lt_login_log set mb_id = '{$id}', ip = '{$ip}', ua = '{$ua}', fp = '{$fp}', ok = 1, alerted = ".($known || $first ? 1 : 0).", created_at = '".G5_TIME_YMDHIS."' ", false);
}
add_event('member_login_check', 'lt_sec_on_login', G5_HOOK_DEFAULT_PRIORITY - 1, 3);

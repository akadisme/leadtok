<?php
/**
 * 🔑 리드톡 로그인 10년 유지 (코디야 앱 로그인 유지와 같은 방식 · 모든 브라우저)
 *  · 아이디·비밀번호로 로그인할 때 [로그인 유지](기본 체크)면 이 기기에 10년짜리 로그인 열쇠를 저장
 *    → 브라우저를 껐다 켜도 · 시간이 지나도 로그인 그대로 (최고관리자 포함)
 *  · 직접 [로그아웃]을 누르면 이 기기의 열쇠를 지워서 풀려요
 *  · 리드톡 앱에서 로그인하면 [로그인 유지] 체크와 상관없이 항상 유지
 *  · QR 로그인(카페·공용 PC)은 열쇠를 만들지 않아요 → 브라우저를 닫으면 풀려요
 *  · 열쇠는 그누보드 자동로그인 표(member_auto_login)에 암호화(sha256)해서 같이 저장
 *  · 파일 이름이 a00_ 이라 다른 extend 보다 먼저 실행돼요
 * 위치: /var/www/leadtok/extend/a00_lt_keep.extend.php
 */
if (!defined('_GNUBOARD_')) exit;
if (empty($g5['member_auto_login_table'])) return;

define('LT_KEEP_CK', 'lt_keep');
define('LT_KEEP_DAYS', 3650);

function lt_keep_set_cookie($v, $ttl)
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    @setcookie(LT_KEEP_CK, $v, array('expires' => $ttl ? G5_SERVER_TIME + $ttl : G5_SERVER_TIME - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
    if ($ttl) $_COOKIE[LT_KEEP_CK] = $v; else unset($_COOKIE[LT_KEEP_CK]);
}
function lt_keep_parse()
{
    $v = isset($_COOKIE[LT_KEEP_CK]) ? (string)$_COOKIE[LT_KEEP_CK] : '';
    if (!preg_match('/^([a-zA-Z0-9_]{1,20}):([a-f0-9]{64})$/', $v, $m)) return null;
    return array($m[1], $m[2]);
}
function lt_keep_drop($k)
{
    global $g5;
    if ($k) sql_query(" delete from {$g5['member_auto_login_table']} where mb_id = '".sql_real_escape_string($k[0])."' and al_token = '".hash('sha256', $k[1])."' ", false);
}
function lt_keep_issue($mb_id)
{
    global $g5;
    lt_keep_drop(lt_keep_parse());
    $tok = get_random_token_string(32);
    $em = sql_real_escape_string($mb_id);
    sql_query(" delete from {$g5['member_auto_login_table']} where mb_id = '{$em}' and al_expire < '".G5_TIME_YMDHIS."' ", false);
    sql_query(" insert into {$g5['member_auto_login_table']} set mb_id = '{$em}', al_token = '".hash('sha256', $tok)."',
                al_user_agent = '".sql_real_escape_string(substr('leadtok keep - '.($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255))."', al_ip = '".sql_real_escape_string($_SERVER['REMOTE_ADDR'] ?? '')."',
                al_created = '".G5_TIME_YMDHIS."', al_last_used = '".G5_TIME_YMDHIS."', al_expire = '".date('Y-m-d H:i:s', G5_SERVER_TIME + 86400 * LT_KEEP_DAYS)."' ", false);
    lt_keep_set_cookie($mb_id.':'.$tok, 86400 * LT_KEEP_DAYS);
}

// ① 아이디·비밀번호 로그인 성공 → [로그인 유지]면 열쇠 만들기 (그누보드 31일 자동로그인 쿠키 대신)
function lt_keep_on_login($mb, $link = '', $is_social = false)
{
    if (empty($mb['mb_id'])) return;
    // 리드톡 앱에서 로그인하면 체크와 상관없이 항상 유지 (직접 로그아웃하기 전까지)
    if (!empty($_POST['auto_login']) || strpos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'LeadtokApp/') !== false) {
        lt_keep_issue($mb['mb_id']);
        set_cookie('ck_mb_id', '', 0);
        set_cookie('ck_auto', '', 0);
    } else {
        lt_keep_drop(lt_keep_parse());
        lt_keep_set_cookie('', 0);
    }
}
add_event('member_login_check', 'lt_keep_on_login', G5_HOOK_DEFAULT_PRIORITY, 3);

$lt_keep = lt_keep_parse();
$lt_keep_script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));

// ② 직접 로그아웃 → 이 기기 열쇠 지우기
if ($lt_keep_script === 'logout.php') {
    lt_keep_drop($lt_keep);
    lt_keep_set_cookie('', 0);
    unset($lt_keep, $lt_keep_script);
    return;
}

// ③ 로그인이 풀려 있으면: 열쇠로 다시 로그인
if (!empty($member['mb_id']) || !$lt_keep || in_array($lt_keep_script, array('login.php', 'login_check.php', 'register_form.php'), true)
    || strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/qrlogin/') !== false) { unset($lt_keep, $lt_keep_script); return; }
$lt_keep_row = sql_fetch(" select al.al_id, m.mb_id, m.mb_datetime, m.mb_intercept_date, m.mb_leave_date
                        from {$g5['member_auto_login_table']} al join {$g5['member_table']} m on m.mb_id = al.mb_id
                       where al.mb_id = '".sql_real_escape_string($lt_keep[0])."' and al.al_token = '".hash('sha256', $lt_keep[1])."' and al.al_expire > '".G5_TIME_YMDHIS."' ", false);
if (!$lt_keep_row || !empty($lt_keep_row['mb_intercept_date']) || !empty($lt_keep_row['mb_leave_date'])) { lt_keep_set_cookie('', 0); unset($lt_keep, $lt_keep_script, $lt_keep_row); return; }
sql_query(" update {$g5['member_auto_login_table']} set al_last_used = '".G5_TIME_YMDHIS."' where al_id = '".(int)$lt_keep_row['al_id']."' ", false);
set_session('ss_mb_id', $lt_keep_row['mb_id']);
// 그누보드 관리자 화면이 확인하는 로그인 열쇠(ss_mb_key)도 같이 만들어 둠 — 없으면 "정상적으로 로그인하여 접근하시기 바랍니다"
if (function_exists('generate_mb_key')) generate_mb_key(get_member($lt_keep_row['mb_id']));
if (function_exists('update_auth_session_token')) update_auth_session_token($lt_keep_row['mb_datetime']);
// 화면 요청이면 같은 주소로 한 번 다시 열어 로그인된 상태로 보여 줌
$lt_keep_xr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $lt_keep_xr !== 'xmlhttprequest' && !headers_sent() && empty($_COOKIE['lt_keep_r'])) {
    @setcookie('lt_keep_r', '1', G5_SERVER_TIME + 15, '/');
    header('Location: '.($_SERVER['REQUEST_URI'] ?? '/'));
    exit;
}
$member = get_member($lt_keep_row['mb_id']);
$is_member = true; $is_guest = false;
$is_admin = is_admin($member['mb_id']);
unset($lt_keep, $lt_keep_script, $lt_keep_row, $lt_keep_xr);

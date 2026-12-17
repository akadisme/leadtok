<?php
/** 관리자 → 회원 아이디로 로그인 / 관리자로 돌아가기 (코디야와 같은 방식) */
include_once(dirname(__DIR__).'/_common.php');

function lt_la_login($mb)
{
    set_session('ss_mb_id', $mb['mb_id']);
    if (function_exists('generate_mb_key')) generate_mb_key($mb);
    else set_session('ss_mb_key', md5($mb['mb_datetime'].(function_exists('get_real_client_ip') ? get_real_client_ip() : $_SERVER['REMOTE_ADDR']).$_SERVER['HTTP_USER_AGENT']));
    if (function_exists('update_auth_session_token')) update_auth_session_token($mb['mb_datetime']);
    // 그누보드 자동로그인 쿠키는 지움 (다음에 다른 아이디로 섞이지 않게) · 리드톡 10년 로그인 열쇠는 관리자 것 그대로
    if (function_exists('set_cookie')) { set_cookie('ck_mb_id', '', 0); set_cookie('ck_auto', '', 0); }
}

/* 관리자로 돌아가기 */
if (isset($_GET['back'])) {
    $aid = get_session('lt_la_admin');
    if (!$aid) goto_url(LT_URL.'/');
    $a = get_member($aid);
    if (empty($a['mb_id']) || $a['mb_id'] !== $config['cf_admin']) { set_session('lt_la_admin', ''); goto_url(LT_URL.'/'); }
    lt_la_login($a);
    set_session('lt_la_admin', '');
    goto_url(LT_URL.'/adm/?tab=members');
}

/* 회원으로 로그인 (최고관리자만) */
if ($is_admin !== 'super') alert('최고관리자만 쓸 수 있어요.', LT_URL.'/');
$tok = isset($_POST['tok']) ? (string)$_POST['tok'] : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $tok === '' || !hash_equals((string)get_session('lt_la_tok'), $tok)) alert('관리자 회원 목록에서 다시 눌러 주세요.', LT_URL.'/adm/?tab=members');
$id = isset($_POST['mb_id']) ? preg_replace('/[^A-Za-z0-9_]/', '', (string)$_POST['mb_id']) : '';
$mb = $id !== '' ? get_member($id) : array();
if (empty($mb['mb_id'])) alert('회원을 찾을 수 없어요.');
if ($mb['mb_id'] === $config['cf_admin'] || is_admin($mb['mb_id'])) alert('관리자 계정으로는 들어갈 수 없어요.');
if (!empty($mb['mb_leave_date']) || !empty($mb['mb_intercept_date'])) alert('탈퇴했거나 차단된 회원이에요.');
$admin_id = $member['mb_id'];
lt_la_login($mb);
set_session('lt_la_admin', $admin_id);
goto_url(LT_URL.'/');

<?php
/**
 * 📧 메일 인증번호 (회원가입 · 회원정보에서 메일 바꿀 때)
 *  act=send  : 6자리 번호를 메일로 (제목에 번호) · 5분 유효 · 같은 메일 1분에 1번 · IP당 1시간 10번
 *  act=check : 번호 확인 → 세션에 인증된 메일 기억 (가입 처리 때 extend/a03_lt_mail.extend.php 에서 확인)
 */
include_once(dirname(__DIR__).'/common.php');
header('Content-Type: application/json; charset=utf-8');
$out = function ($ok, $msg, $x = []) { echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $x), JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(false, '잘못된 접근이에요.');
$ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
if ($ref && strtolower($ref) !== strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')))) $out(false, '잘못된 접근이에요.');
if (!function_exists('lt_mail_send')) $out(false, '메일 기능이 준비되지 않았어요.');

$act = (string)($_POST['act'] ?? '');
$email = strtolower(trim((string)($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $out(false, '메일 주소를 정확히 넣어 주세요.');
$st = json_decode((string)get_session('lt_mc'), true) ?: [];

if ($act === 'send') {
    // 이미 쓰는 메일인지 (내 메일은 빼고)
    $me = $is_member ? $member['mb_id'] : '';
    $ex = sql_fetch(" select mb_id from {$g5['member_table']} where mb_email = '".sql_real_escape_string($email)."' and mb_id <> '".sql_real_escape_string($me)."' limit 1 ");
    if ($ex) $out(false, '이미 가입에 쓰인 메일이에요. 다른 메일을 넣어 주세요.');
    if (!empty($st['email']) && $st['email'] === $email && G5_SERVER_TIME - (int)($st['sent'] ?? 0) < 60)
        $out(false, (60 - (G5_SERVER_TIME - (int)$st['sent'])).'초 뒤에 다시 받을 수 있어요.');
    $ip = sql_real_escape_string($_SERVER['REMOTE_ADDR'] ?? '');
    if (sql_fetch("show tables like 'lt_mail_code'", false)) {
        $c = sql_fetch(" select count(*) c from lt_mail_code where ip = '{$ip}' and created_at > '".date('Y-m-d H:i:s', G5_SERVER_TIME - 3600)."' ");
        if ((int)$c['c'] >= 10) $out(false, '인증번호를 너무 많이 요청했어요. 1시간 뒤에 다시 해 주세요.');
        sql_query(" insert into lt_mail_code set email = '".sql_real_escape_string($email)."', ip = '{$ip}', created_at = '".G5_TIME_YMDHIS."' ", false);
    }
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $subj = '[리드톡] 인증번호 '.$code;
    $html = lt_mail_html('메일 인증번호', [
        '리드톡 메일 인증번호를 알려 드려요.',
        ['html' => '<div style="padding:18px;background:#F6F7FA;border-radius:12px;text-align:center;font-size:32px;font-weight:800;letter-spacing:8px;color:#10B981">'.$code.'</div>'],
        '화면에 위 6자리 숫자를 넣어 주세요. 번호는 5분 동안 쓸 수 있어요.'."\n".'직접 요청하지 않았다면 이 메일은 무시하셔도 돼요.',
    ]);
    list($ok) = lt_mail_send($email, $subj, $html);
    if (!$ok) $out(false, '메일을 보내지 못했어요. 잠시 뒤 다시 해 주세요.');
    set_session('lt_mc', json_encode(['email' => $email, 'hash' => password_hash($code, PASSWORD_DEFAULT), 'sent' => G5_SERVER_TIME, 'tries' => 0]));
    set_session('lt_mc_ok', '');
    $out(true, '인증번호를 보냈어요. 메일함(스팸함 포함)을 확인해 주세요.');
}
if ($act === 'check') {
    $code = preg_replace('/\D/', '', (string)($_POST['code'] ?? ''));
    if (empty($st['email']) || $st['email'] !== $email) $out(false, '먼저 [인증번호 받기]를 눌러 주세요.');
    if (G5_SERVER_TIME - (int)$st['sent'] > 300) $out(false, '인증번호 시간이 지났어요. 다시 받아 주세요.');
    if ((int)$st['tries'] >= 5) $out(false, '5번 틀렸어요. 인증번호를 다시 받아 주세요.');
    if (strlen($code) !== 6 || !password_verify($code, $st['hash'])) {
        $st['tries'] = (int)$st['tries'] + 1; set_session('lt_mc', json_encode($st));
        $out(false, '인증번호가 맞지 않아요. ('.$st['tries'].'/5)');
    }
    set_session('lt_mc', '');
    set_session('lt_mc_ok', $email);
    $out(true, '✅ 메일 인증이 끝났어요.');
}
$out(false, '잘못된 요청이에요.');

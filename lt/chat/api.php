<?php
/**
 * 채팅 고객센터 - 고객 쪽 (회원·비회원)
 *  POST act = init | faq | send | poll | contact
 */
include_once(dirname(__DIR__).'/_common.php');
cd_chat_db();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function cc_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function cc_in($k, $max = 2000) { $v = isset($_POST[$k]) ? (string)$_POST[$k] : ''; return trim(mb_substr($v, 0, $max, 'UTF-8')); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') cc_out(array('ok' => false));
// 다른 사이트에서 몰래 보내는 것 막기
$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
if ($origin !== '') {
    $oh = strtolower((string)parse_url($origin, PHP_URL_HOST)); $mh = strtolower((string)parse_url(G5_URL, PHP_URL_HOST));
    if ($oh !== '' && $mh !== '' && $oh !== $mh) cc_out(array('ok' => false, 'msg' => '잘못된 요청이에요.'));
}
if (cd_chat_cfg('chat_on') !== '1') cc_out(array('ok' => false, 'msg' => '지금은 채팅 상담을 쉬고 있어요.'));

$act = cc_in('act', 20);
$T = $g5['cd_chat_room_table']; $M = $g5['cd_chat_msg_table']; $F = $g5['cd_chat_faq_table'];
$mb_id = $is_member ? $member['mb_id'] : '';
$ip = function_exists('get_real_client_ip') ? get_real_client_ip() : $_SERVER['REMOTE_ADDR'];

/* ---- 내 대화방 찾기 (회원: 아이디 / 비회원: 쿠키) ---- */
$ck = isset($_COOKIE['cd_chat_k']) && preg_match('/^[a-f0-9]{32}$/', $_COOKIE['cd_chat_k']) ? $_COOKIE['cd_chat_k'] : '';
$room = array();
if ($mb_id !== '') {
    $room = sql_fetch(" select * from $T where mb_id = '".sql_real_escape_string($mb_id)."' order by rm_id desc limit 1 ");
    if (empty($room['rm_id']) && $ck !== '') { // 비회원으로 묻다가 로그인한 경우 → 그 대화를 내 것으로
        $g = sql_fetch(" select * from $T where rm_key = '$ck' and mb_id = '' ");
        if (!empty($g['rm_id'])) { sql_query(" update $T set mb_id = '".sql_real_escape_string($mb_id)."' where rm_id = '".(int)$g['rm_id']."' "); $room = $g; $room['mb_id'] = $mb_id; }
    }
} else if ($ck !== '') {
    $room = sql_fetch(" select * from $T where rm_key = '$ck' and mb_id = '' ");
}
if (empty($room['rm_id'])) $room = array();

function cc_msgs($rm_id, $after = 0)
{
    global $M;
    $out = array();
    $q = $after ? " and cm_id > '".(int)$after."' order by cm_id asc limit 100 " : " order by cm_id desc limit 80 ";
    $res = sql_query(" select cm_id, cm_from, cm_text, cm_at from $M where rm_id = '".(int)$rm_id."' $q ");
    while ($r = sql_fetch_array($res)) $out[] = array('id' => (int)$r['cm_id'], 'from' => $r['cm_from'], 'text' => $r['cm_text'], 'at' => substr($r['cm_at'], 11, 5), 'd' => substr($r['cm_at'], 0, 10));
    if (!$after) $out = array_reverse($out);
    return $out;
}
function cc_new_room()
{
    global $T, $mb_id, $ip, $member;
    $key = bin2hex(random_bytes(16));
    $page = isset($_SERVER['HTTP_REFERER']) ? mb_substr(preg_replace('#^https?://[^/]+#', '', $_SERVER['HTTP_REFERER']), 0, 190, 'UTF-8') : '';
    $name = $mb_id !== '' ? ($member['mb_name'] ?: $member['mb_nick']) : '';
    $hp = $mb_id !== '' ? preg_replace('/[^0-9]/', '', (string)$member['mb_hp']) : '';
    sql_query(" insert into $T set rm_key = '$key', mb_id = '".sql_real_escape_string($mb_id)."', rm_name = '".sql_real_escape_string(mb_substr($name, 0, 40, 'UTF-8'))."', rm_hp = '".sql_real_escape_string($hp)."',
                rm_page = '".sql_real_escape_string($page)."', rm_ip = '".sql_real_escape_string($ip)."', rm_ua = '".sql_real_escape_string(mb_substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 190, 'UTF-8'))."',
                rm_created = '".G5_TIME_YMDHIS."', rm_last_at = '".G5_TIME_YMDHIS."' ");
    $id = (int)sql_insert_id();
    if ($mb_id === '') setcookie('cd_chat_k', $key, array('expires' => time() + 86400 * 365, 'path' => '/', 'secure' => (stripos(G5_URL, 'https') === 0), 'httponly' => true, 'samesite' => 'Lax'));
    return sql_fetch(" select * from $T where rm_id = '$id' ");
}

/* ---- 처음 열 때 ---- */
if ($act === 'init') {
    $faqs = array();
    $res = sql_query(" select fq_id, fq_q from $F where fq_use = 1 order by fq_order asc, fq_id asc limit 20 ");
    while ($r = sql_fetch_array($res)) $faqs[] = array('id' => (int)$r['fq_id'], 'q' => $r['fq_q']);
    $out = array('ok' => true, 'name' => cd_chat_cfg('chat_name'), 'open' => cd_chat_is_open(), 'hours' => cd_chat_hours_text(),
                 'welcome' => cd_chat_cfg('chat_welcome'), 'faqs' => $faqs, 'msgs' => array(), 'unread' => 0,
                 'need_contact' => ($mb_id === '' && (empty($room['rm_hp']))));
    if ($room) {
        $out['msgs'] = cc_msgs($room['rm_id']);
        $out['unread'] = (int)$room['rm_unread_user'];
        if (cc_in('open', 1) === '1') sql_query(" update $T set rm_unread_user = 0 where rm_id = '".(int)$room['rm_id']."' ");
    }
    cc_out($out);
}

/* ---- 닫혀 있을 때 배지용 (가볍게) ---- */
if ($act === 'unread') cc_out(array('ok' => true, 'has' => $room ? 1 : 0, 'unread' => $room ? (int)$room['rm_unread_user'] : 0));

/* ---- 자주 묻는 질문 누름 ---- */
if ($act === 'faq') {
    $f = sql_fetch(" select * from $F where fq_id = '".(int)cc_in('id', 10)."' and fq_use = 1 ");
    if (empty($f['fq_id'])) cc_out(array('ok' => false, 'msg' => '질문을 찾을 수 없어요.'));
    sql_query(" update $F set fq_hits = fq_hits + 1 where fq_id = '".(int)$f['fq_id']."' ");
    if ($room) { // 이미 대화 중이면 상담원도 볼 수 있게 남김 (답변 요청은 아님)
        cd_chat_add($room['rm_id'], 'faq', '❓ '.$f['fq_q']);
        cd_chat_add($room['rm_id'], 'bot', $f['fq_a']);
        sql_query(" update $T set rm_unread_user = 0 where rm_id = '".(int)$room['rm_id']."' ");
    }
    cc_out(array('ok' => true, 'q' => $f['fq_q'], 'a' => $f['fq_a'], 'saved' => $room ? 1 : 0));
}

/* ---- 비회원 연락처 ---- */
if ($act === 'contact') {
    $name = function_exists('cd_clean') ? cd_clean(cc_in('name', 40), 40) : cc_in('name', 40);
    $hp = preg_replace('/[^0-9]/', '', cc_in('hp', 20));
    if ($hp !== '' && !preg_match('/^01[016789]\d{7,8}$/', $hp)) cc_out(array('ok' => false, 'msg' => '휴대폰 번호를 확인해 주세요.'));
    if (!$room) $room = cc_new_room();
    sql_query(" update $T set rm_name = '".sql_real_escape_string($name)."', rm_hp = '".sql_real_escape_string($hp)."' where rm_id = '".(int)$room['rm_id']."' ");
    cc_out(array('ok' => true));
}

/* ---- 보내기 ---- */
if ($act === 'send') {
    $text = function_exists('cd_clean') ? cd_clean(cc_in('text', 1000), 1000) : cc_in('text', 1000);
    if ($text === '') cc_out(array('ok' => false, 'msg' => '내용을 적어주세요.'));
    if (!$room) {
        $n = sql_fetch(" select count(*) c from $T where rm_ip = '".sql_real_escape_string($ip)."' and rm_created > '".date('Y-m-d H:i:s', G5_SERVER_TIME - 3600)."' ");
        if ((int)$n['c'] >= 10) cc_out(array('ok' => false, 'msg' => '잠시 후 다시 시도해 주세요.'));
        $room = cc_new_room();
    }
    $n = sql_fetch(" select count(*) c from $M where rm_id = '".(int)$room['rm_id']."' and cm_from = 'user' and cm_at > '".date('Y-m-d H:i:s', G5_SERVER_TIME - 600)."' ");
    if ((int)$n['c'] >= 30) cc_out(array('ok' => false, 'msg' => '메시지를 너무 많이 보냈어요. 잠시 후 다시 보내 주세요.'));
    $after = (int)cc_in('after', 12);
    $cm_id = cd_chat_add($room['rm_id'], 'user', $text, $mb_id);
    // 상담 시간이 아니면 한 번 안내 (6시간에 한 번)
    if (!cd_chat_is_open() && (empty($room['rm_off_at']) || strtotime($room['rm_off_at']) < G5_SERVER_TIME - 21600)) {
        cd_chat_add($room['rm_id'], 'bot', cd_chat_cfg('chat_off')."\n(상담 시간: ".cd_chat_hours_text().')');
        sql_query(" update $T set rm_off_at = '".G5_TIME_YMDHIS."' where rm_id = '".(int)$room['rm_id']."' ");
    }
    sql_query(" update $T set rm_unread_user = 0 where rm_id = '".(int)$room['rm_id']."' ");
    cd_chat_push_agents($room, $cm_id, $text);
    cc_out(array('ok' => true, 'msgs' => cc_msgs($room['rm_id'], $after), 'need_contact' => ($mb_id === '' && empty($room['rm_hp']))));
}

/* ---- 새 메시지 확인 ---- */
if ($act === 'poll') {
    if (!$room) cc_out(array('ok' => true, 'msgs' => array(), 'unread' => 0));
    $after = (int)cc_in('after', 12);
    $msgs = cc_msgs($room['rm_id'], $after);
    if (cc_in('open', 1) === '1') sql_query(" update $T set rm_unread_user = 0 where rm_id = '".(int)$room['rm_id']."' ");
    cc_out(array('ok' => true, 'msgs' => $msgs, 'unread' => (int)$room['rm_unread_user'], 'open' => cd_chat_is_open()));
}

cc_out(array('ok' => false, 'msg' => '잘못된 요청이에요.'));

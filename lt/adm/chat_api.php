<?php
/** 채팅 고객센터 - 상담원 쪽 (목록·대화·답변) */
include_once(dirname(__DIR__).'/_common.php');
cd_chat_db();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function ca_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function ca_in($k, $max = 2000) { $v = isset($_POST[$k]) ? (string)$_POST[$k] : ''; return trim(mb_substr($v, 0, $max, 'UTF-8')); }
if (!cd_chat_is_agent($member['mb_id'])) ca_out(array('ok' => false, 'msg' => '상담원만 쓸 수 있어요.'));
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ca_out(array('ok' => false));
$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
$mh = strtolower((string)parse_url(G5_URL, PHP_URL_HOST));
if ($origin !== '' && $mh !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== $mh) ca_out(array('ok' => false));

$T = $g5['cd_chat_room_table']; $M = $g5['cd_chat_msg_table'];
$act = ca_in('act', 20);

function ca_room_row($r)
{
    return array('id' => (int)$r['rm_id'], 'name' => $r['rm_name'] !== '' ? $r['rm_name'] : ($r['mb_id'] !== '' ? $r['mb_id'] : '비회원 방문자'),
                 'mb' => $r['mb_id'], 'guest' => $r['mb_id'] === '' ? 1 : 0, 'need' => (int)$r['rm_need'], 'last' => $r['rm_last_msg'],
                 'at' => $r['rm_last_at'] ? (substr($r['rm_last_at'], 0, 10) === G5_TIME_YMD ? substr($r['rm_last_at'], 11, 5) : substr($r['rm_last_at'], 5, 5)) : '');
}

if ($act === 'list') {
    $f = ca_in('f', 10); $q = ca_in('q', 40);
    $where = " exists (select 1 from $M m where m.rm_id = r.rm_id and m.cm_from = 'user') ";
    if ($f === 'need') $where .= " and r.rm_need = 1 ";
    if ($q !== '') { $eq = sql_real_escape_string($q); $where .= " and (r.rm_name like '%$eq%' or r.mb_id like '%$eq%' or r.rm_hp like '%".preg_replace('/[^0-9]/', '', $q)."%' or r.rm_last_msg like '%$eq%') "; }
    $rows = array();
    $res = sql_query(" select r.* from $T r where $where order by r.rm_need desc, r.rm_last_at desc limit 200 ");
    while ($r = sql_fetch_array($res)) $rows[] = ca_room_row($r);
    $mx = sql_fetch(" select max(cm_id) m from $M where cm_from = 'user' ");
    ca_out(array('ok' => true, 'rooms' => $rows, 'need' => cd_chat_need_count(), 'max' => (int)$mx['m'], 'open' => cd_chat_is_open()));
}

$rm_id = (int)ca_in('rm', 12);
$room = $rm_id ? sql_fetch(" select * from $T where rm_id = '$rm_id' ") : array();
if (empty($room['rm_id'])) ca_out(array('ok' => false, 'msg' => '대화를 찾을 수 없어요.'));

function ca_msgs($rm_id, $after)
{
    global $M, $g5;
    $out = array();
    $res = sql_query(" select c.*, m.mb_name, m.mb_nick from $M c left join {$g5['member_table']} m on m.mb_id = c.mb_id
                       where c.rm_id = '".(int)$rm_id."' and c.cm_id > '".(int)$after."' order by c.cm_id asc limit 300 ");
    while ($r = sql_fetch_array($res)) $out[] = array('id' => (int)$r['cm_id'], 'from' => $r['cm_from'], 'text' => $r['cm_text'], 'at' => substr($r['cm_at'], 5, 11),
                                                     'by' => $r['cm_from'] === 'admin' ? ($r['mb_name'] ?: $r['mb_nick'] ?: $r['mb_id']) : '');
    return $out;
}

if ($act === 'room') {
    $info = array(
        array('구분', $room['mb_id'] !== '' ? '회원' : '비회원'),
        array('이름', $room['rm_name'] !== '' ? $room['rm_name'] : '-'),
        array('휴대폰', $room['rm_hp'] !== '' ? preg_replace('/^(01\d)(\d{3,4})(\d{4})$/', '$1-$2-$3', $room['rm_hp']) : '-'),
    );
    if ($room['mb_id'] !== '') {
        $m = get_member($room['mb_id'], 'mb_id, mb_name, mb_nick, mb_hp, mb_email, mb_datetime, mb_today_login');
        $info[] = array('아이디', $room['mb_id']);
        if (!empty($m['mb_email'])) $info[] = array('이메일', $m['mb_email']);
        $info[] = array('가입일', substr((string)$m['mb_datetime'], 0, 10));
        $info[] = array('최근 접속', substr((string)$m['mb_today_login'], 0, 16));
        $lm = lt_member($room['mb_id']); $pi = lt_member_plan($lm);
        $info[] = array('요금제', ($pi ? $pi['name'] : '이용 기간 끝남').(!empty($lm['expire_date']) && !lt_is_super($room['mb_id']) ? ' · '.$lm['expire_date'].'까지' : ''));
        $c = sql_fetch(" select count(*) c from lt_source where mb_id = '".sql_real_escape_string($room['mb_id'])."' ", false); if ($c) $info[] = array('연결한 양식', number_format((int)$c['c']).'개');
        if (false) {
            $sb = cd_sub_get($room['mb_id']);
            $plans = function_exists('cd_sub_plans') ? cd_sub_plans() : array();
            $pn = isset($plans[$sb['plan']]['name']) ? $plans[$sb['plan']]['name'] : ($sb['plan'] === 'free' ? '무료' : $sb['plan']);
            $info[] = array('요금제', function_exists('cd_sub_label') ? cd_sub_label($room['mb_id']) : $pn);
        }
        if (isset($g5['cd_contact_table'])) { $c = sql_fetch(" select count(*) c from {$g5['cd_contact_table']} where mb_id = '".sql_real_escape_string($room['mb_id'])."' ", false); if ($c) $info[] = array('연락처 수', number_format((int)$c['c']).'명'); }
    }
    if ($room['rm_page'] !== '') $info[] = array('문의한 화면', $room['rm_page']);
    $info[] = array('처음 문의', substr($room['rm_created'], 0, 16));
    ca_out(array('ok' => true, 'room' => ca_room_row($room), 'info' => $info, 'msgs' => ca_msgs($rm_id, 0), 'hp' => $room['rm_hp']));
}

if ($act === 'poll') ca_out(array('ok' => true, 'msgs' => ca_msgs($rm_id, (int)ca_in('after', 12)), 'need' => (int)$room['rm_need']));

if ($act === 'send') {
    $text = function_exists('cd_clean') ? cd_clean(ca_in('text', 2000), 2000) : ca_in('text', 2000);
    if ($text === '') ca_out(array('ok' => false, 'msg' => '내용을 적어주세요.'));
    $cm_id = cd_chat_add($rm_id, 'admin', $text, $member['mb_id']);
    cd_chat_push_user($room, $cm_id, $text);
    ca_out(array('ok' => true, 'msgs' => ca_msgs($rm_id, (int)ca_in('after', 12))));
}

if ($act === 'del') { // 상담 지우기 (대화 내용까지)
    sql_query(" delete from $M where rm_id = '$rm_id' ");
    sql_query(" delete from $T where rm_id = '$rm_id' ");
    ca_out(array('ok' => true));
}

if ($act === 'done') { // 답변 없이 처리 완료로
    sql_query(" update $T set rm_need = 0 where rm_id = '$rm_id' ");
    ca_out(array('ok' => true));
}

ca_out(array('ok' => false, 'msg' => '잘못된 요청이에요.'));

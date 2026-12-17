<?php
/*
 * QR 승인 로그인 - PC 가 2초마다 승인 여부를 확인하는 곳
 * QR 을 띄운 바로 그 브라우저 세션(비밀키 일치)만 로그인됩니다.
 */
include_once('./_common.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qrl_json(array('result' => 'invalid', 'message' => '잘못된 접근입니다.'));
if (!$qrl_cfg['enabled']) qrl_json(array('result' => 'invalid', 'message' => 'QR 로그인이 꺼져 있습니다.'));

$ql_id  = (int)get_session('qrl_id');
$pc_key = (string)get_session('qrl_pc_key');

if (!$ql_id || strlen($pc_key) !== 64) qrl_json(array('result' => 'invalid', 'message' => '요청 정보가 없습니다.'));

$req = sql_fetch(" select * from `".QRL_TABLE."` where ql_id = '{$ql_id}' ");
if (!$req || !$req['ql_id'] || !hash_equals($req['ql_pc_hash'], qrl_hash($pc_key))) {
    qrl_json(array('result' => 'invalid', 'message' => '요청 정보가 일치하지 않습니다.'));
}

if ($req['ql_status'] === 'denied')   qrl_json(array('result' => 'denied', 'message' => '휴대폰에서 거절되었거나 숫자가 여러 번 틀렸습니다.'));
if ($req['ql_status'] === 'canceled' || $req['ql_status'] === 'done' || $req['ql_status'] === 'expired') {
    qrl_json(array('result' => 'expired', 'message' => '이미 사용했거나 만료된 QR 입니다.'));
}
if ((int)$req['ql_expires'] < G5_SERVER_TIME) {
    sql_query(" update `".QRL_TABLE."` set ql_status = 'expired' where ql_id = '{$ql_id}' and ql_status in ('pending','approved') ", false);
    qrl_json(array('result' => 'expired', 'message' => 'QR 유효시간(2분)이 지났습니다.'));
}

if ($req['ql_status'] === 'pending') qrl_json(array('result' => 'wait'));

if ($req['ql_status'] === 'approved') {
    // 1회만 사용되도록 원자적으로 상태 변경 (동시에 두 번 와도 한 번만 성공)
    sql_query(" update `".QRL_TABLE."` set ql_status = 'done', ql_done_time = '".G5_TIME_YMDHIS."'
                where ql_id = '{$ql_id}' and ql_status = 'approved' and ql_expires >= '".G5_SERVER_TIME."' ");
    if (qrl_affected_rows() < 1) qrl_json(array('result' => 'approved_wait'));

    $mb = get_member($req['ql_mb_id']);
    $err = qrl_member_allowed($mb);
    if ($err) {
        qrl_log($ql_id, 'login_fail', $req['ql_mb_id'], $err);
        qrl_json(array('result' => 'denied', 'message' => $err));
    }

    $return = (string)get_session('qrl_return');
    set_session('qrl_id', '');
    set_session('qrl_pc_key', '');
    set_session('qrl_return', '');

    qrl_do_login($mb);
    qrl_log($ql_id, 'login', $mb['mb_id']);

    qrl_json(array('result' => 'ok', 'url' => qrl_safe_return_url($return)));
}

qrl_json(array('result' => 'wait'));

<?php
// 모바일 빌키 발급 결과 (이니시스가 보냄 · 로그인 정보 없이 와요 → 주문번호로 찾아요)
include_once(dirname(__DIR__).'/_common.php');
$oid = lt_in('orderid');
$o = $oid !== '' ? lt_bill_get($oid) : null;
$ok = false;
if ($o) {
    if (lt_in('resultcode') === '00' && lt_in('billkey') !== '' && lt_in('mid') === lt_ini_conf()['mid']) {
        $card = trim(lt_in('cardcd').' '.lt_in('cardno'));
        $res = lt_bill_first($oid, lt_in('billkey'), $card);
        $ok = $res['ok'];
    } else {
        lt_bill_set($oid, ['status' => 'fail', 'msg' => mb_substr('카드 등록 실패: '.lt_in('resultmsg'), 0, 250)]);
    }
}
header('Location: '.LT_URL.'/plan.php?oid='.urlencode($oid));
exit;

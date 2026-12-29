<?php
// 충전금 · PC 결제창 결과 (카드 등록 후 바로 충전) (이니시스가 보냄 · 로그인 정보 없이 와요 → 주문번호로 찾아요)
include_once(dirname(__DIR__).'/_common.php');
$conf = lt_ini_conf();
$oid = lt_in('orderNumber');
$go = function ($oid, $ok) {
    $u = LT_URL.'/wallet.php?oid='.urlencode($oid);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><head><meta charset="utf-8"></head><body><script>try{top.location.replace('.json_encode($u).');}catch(e){location.replace('.json_encode($u).');}</script>
<p style="font-family:sans-serif;text-align:center;padding:30px">'.($ok ? '결제가 끝났어요.' : '결제가 끝나지 않았어요.').' <a href="'.lt_h($u).'" target="_top">돌아가기</a></p></body></html>';
    exit;
};
$o = $oid !== '' ? lt_charge_get($oid) : null;
if (!$o) $go('', false);
if (lt_in('resultCode') !== '0000') { lt_charge_set($oid, ['status' => 'fail', 'msg' => mb_substr('결제창: '.lt_in('resultMsg'), 0, 250)]); $go($oid, false); }

// 승인 URL 확인: 이니시스 주소이고, 알려 준 센터(idc_name)와 같아야 해요
$authUrl = lt_in('authUrl'); $net = lt_in('netCancelUrl'); $idc = lt_in('idc_name');
$hosts = ['fc' => 'fcstdpay.inicis.com', 'ks' => 'ksstdpay.inicis.com', 'stg' => 'stgstdpay.inicis.com'];
$h = parse_url($authUrl, PHP_URL_HOST);
if (parse_url($authUrl, PHP_URL_SCHEME) !== 'https' || !preg_match('/\.inicis\.com$/', (string)$h) || (isset($hosts[$idc]) && $h !== $hosts[$idc])) {
    lt_charge_set($oid, ['status' => 'fail', 'msg' => '승인 주소 확인 실패']); $go($oid, false);
}
$ts = (string)round(microtime(true) * 1000); $tok = lt_in('authToken');
$f = ['mid' => $conf['mid'], 'authToken' => $tok, 'timestamp' => $ts,
      'signature' => hash('sha256', 'authToken='.$tok.'&timestamp='.$ts),
      'verification' => hash('sha256', 'authToken='.$tok.'&signKey='.$conf['signkey'].'&timestamp='.$ts),
      'charset' => 'UTF-8', 'format' => 'JSON', 'price' => $o['amount']];
$r = lt_ini_post($authUrl, $f);
$d = $r['ok'] ? $r['data'] : [];
$netcancel = function () use ($net, $f) {
    $nh = parse_url($net, PHP_URL_HOST);
    if ($net && parse_url($net, PHP_URL_SCHEME) === 'https' && preg_match('/\.inicis\.com$/', (string)$nh)) lt_ini_post($net, $f, 15);
};
if (!$r['ok'] || (string)($d['resultCode'] ?? '') !== '0000' || empty($d['CARD_BillKey'])) {
    if ($r['ok'] && (string)($d['resultCode'] ?? '') === '0000') $netcancel();
    lt_charge_set($oid, ['status' => 'fail', 'msg' => mb_substr('카드 등록 실패: '.($d['resultMsg'] ?? ($r['msg'] ?? '')), 0, 250)]);
    $go($oid, false);
}
$card = trim(($d['CARD_Code'] ?? '').' '.($d['CARD_Num'] ?? ''));
$res = lt_charge_pay($oid, $d['CARD_BillKey'], $card);
$go($oid, $res['ok']);

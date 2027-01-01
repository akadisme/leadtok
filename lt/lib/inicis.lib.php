<?php
// KG이니시스 카드 정기결제(빌링)
//  1) 빌키 발급: PC = 웹표준 결제창(BILLAUTH) / 모바일 = inibill_card.jsp
//  2) 결제: INIAPI 빌링승인 (첫 달은 빌키 받자마자, 그다음부터는 매달 결제일에 서버가 자동으로)
//  키(signKey·INILite·INIAPI)는 관리자 > 설정에서 넣고, 암호화해서 보관해요.
if (!defined('_GNUBOARD_')) exit;

define('LT_INI_TEST_MID', 'INIBillTst');
define('LT_INI_TEST_SIGNKEY', 'SU5JTElURV9UUklQTEVERVNfS0VZU1RS');

function lt_ini_test() { return lt_setting('ini_test', '1') === '1'; }
function lt_ini_conf()
{
    $test = lt_ini_test();
    $mid = trim(lt_setting('ini_mid', ''));
    $sk = lt_setting('ini_signkey', '') !== '' ? lt_dec(lt_setting('ini_signkey')) : '';
    if ($test && $mid === '') { $mid = LT_INI_TEST_MID; if ($sk === '') $sk = LT_INI_TEST_SIGNKEY; }
    return [
        'test'    => $test,
        'mid'     => $mid,
        'signkey' => $sk,
        'litekey' => lt_setting('ini_litekey', '') !== '' ? lt_dec(lt_setting('ini_litekey')) : '',
        'apikey'  => lt_setting('ini_apikey', '') !== '' ? lt_dec(lt_setting('ini_apikey')) : '',
    ];
}
/** 카드 정기결제를 쓸 준비가 됐는지 (안 됐으면 이유) */
function lt_ini_ready()
{
    $c = lt_ini_conf();
    if ($c['mid'] === '') return '상점 아이디(MID)가 없어요.';
    if ($c['signkey'] === '') return 'signKey가 없어요.';
    if ($c['apikey'] === '') return 'INIAPI 키가 없어요.';
    if ($c['litekey'] === '') return 'INILite 키가 없어요.';
    return '';
}
function lt_ini_is_mobile() { return (bool)preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $_SERVER['HTTP_USER_AGENT'] ?? ''); }
function lt_ini_oid($prefix = 'LT') { return $prefix.date('ymdHis').strtoupper(bin2hex(random_bytes(4))); }
function lt_ini_tel($s) { $s = preg_replace('/[^0-9\-]/', '', (string)$s); return $s !== '' ? $s : '01000000000'; }
function lt_ini_email($s) { $s = preg_replace('/[^A-Za-z0-9@._\-]/', '', (string)$s); return strpos($s, '@') ? $s : 'noreply@leadtok.kr'; }

/** 한 달 뒤 같은 날 (1월 31일 → 2월 28/29일) */
function lt_add_month($ymd, $n = 1)
{
    $t = strtotime($ymd);
    $y = (int)date('Y', $t); $m = (int)date('n', $t) + $n; $d = (int)date('j', $t);
    while ($m > 12) { $m -= 12; $y++; }
    $last = (int)date('t', mktime(0, 0, 0, $m, 1, $y));
    return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
}

function lt_ini_post($url, $fields, $timeout = 25)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded; charset=utf-8']]);
    $body = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
    if ($body === false || $body === '') return ['ok' => false, 'msg' => '이니시스 연결 실패: '.$err, 'raw' => ''];
    $j = json_decode($body, true);
    if (!is_array($j)) { parse_str($body, $j); }
    return ['ok' => true, 'data' => is_array($j) ? $j : [], 'raw' => $body];
}

/** 주문 하나 만들기 */
function lt_bill_new($mb_id, $plan, $price, $kind)
{
    $oid = lt_ini_oid($kind === 'renew' ? 'LTR' : 'LTF');
    sql_query("insert into lt_bill set oid='{$oid}', mb_id='".lt_esc($mb_id)."', plan='".lt_esc($plan)."', price='".(int)$price."', kind='".lt_esc($kind)."',
               status='ready', test='".(lt_ini_test() ? 1 : 0)."', created_at='".lt_now()."'");
    return $oid;
}
function lt_bill_get($oid) { return sql_fetch("select * from lt_bill where oid='".lt_esc($oid)."'") ?: null; }
function lt_bill_set($oid, $f) { $s = []; foreach ($f as $k => $v) $s[] = "`{$k}`=".($v === null ? 'NULL' : "'".lt_esc((string)$v)."'"); sql_query("update lt_bill set ".implode(',', $s)." where oid='".lt_esc($oid)."'"); }

/** 빌키로 결제 (INIAPI 빌링승인) */
function lt_ini_charge($billkey, $oid, $price, $goodname, $buyer)
{
    $c = lt_ini_conf();
    if ($c['apikey'] === '' || $c['mid'] === '') return ['ok' => false, 'msg' => '이니시스 키가 설정되지 않았어요.'];
    $ts = date('YmdHis');
    $ip = $_SERVER['SERVER_ADDR'] ?? '';
    if ($ip === '' || $ip === '::1') $ip = gethostbyname(gethostname());
    if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = '127.0.0.1';
    $f = ['type' => 'Billing', 'paymethod' => 'Card', 'timestamp' => $ts, 'clientIp' => $ip, 'mid' => $c['mid'], 'url' => parse_url(G5_URL, PHP_URL_HOST) ?: 'leadtok.kr',
          'moid' => $oid, 'goodName' => mb_substr($goodname, 0, 40), 'buyerName' => mb_substr($buyer['name'] ?: '회원', 0, 30), 'buyerEmail' => lt_ini_email($buyer['email']),
          'buyerTel' => lt_ini_tel($buyer['tel']), 'price' => (string)(int)$price, 'billKey' => $billkey, 'authentification' => '00', 'cardQuota' => '00', 'quotaInterest' => '0', 'currency' => 'WON'];
    $f['hashData'] = hash('sha512', $c['apikey'].$f['type'].$f['paymethod'].$f['timestamp'].$f['clientIp'].$f['mid'].$f['moid'].$f['price'].$f['billKey']);
    $r = lt_ini_post('https://iniapi.inicis.com/api/v1/billing', $f);
    if (!$r['ok']) return $r;
    $d = $r['data'];
    if ((string)($d['resultCode'] ?? '') === '00') return ['ok' => true, 'tid' => $d['tid'] ?? '', 'msg' => $d['resultMsg'] ?? '', 'data' => $d];
    return ['ok' => false, 'msg' => trim(($d['resultMsg'] ?? '결제 실패').' ('.($d['resultCode'] ?? '?').')'), 'data' => $d];
}

/** 빌키를 받은 뒤 첫 달 결제 + 회원 정보 저장 (PC·모바일 결과 화면에서 같이 써요) */
function lt_bill_first($oid, $billkey, $card)
{
    $o = lt_bill_get($oid);
    if (!$o) return ['ok' => false, 'msg' => '주문을 찾지 못했어요.'];
    // 같은 주문을 두 번 결제하지 않게: ready → charging 으로 바꿀 수 있을 때만 진행
    sql_query("update lt_bill set status='charging' where oid='".lt_esc($oid)."' and status='ready'");
    global $g5;
    if (mysqli_affected_rows($g5['connect_db']) < 1) return ['ok' => $o['status'] === 'paid', 'msg' => $o['status'] === 'paid' ? '이미 결제됐어요.' : '이미 처리한 주문이에요.'];
    $mb = get_member($o['mb_id']);
    $plans = lt_plans(); $pname = $plans[$o['plan']]['name'] ?? $o['plan'];
    $r = lt_ini_charge($billkey, $oid, $o['price'], '리드톡 '.$pname.' 월 정기결제', ['name' => $mb['mb_name'] ?? '', 'email' => $mb['mb_email'] ?? '', 'tel' => $mb['mb_hp'] ?? '']);
    if (!$r['ok']) { lt_bill_set($oid, ['status' => 'fail', 'msg' => mb_substr($r['msg'], 0, 250), 'card' => $card]); return $r; }
    $lm = lt_member($o['mb_id']);
    // 남은 기간(무료 체험 포함)이 있으면 그 뒤에 한 달을 붙여요
    $base = ($lm && $lm['expire_date'] && $lm['expire_date'] >= date('Y-m-d') && $lm['plan'] !== 'none') ? $lm['expire_date'] : date('Y-m-d');
    $exp = lt_add_month($base);
    sql_query("update lt_member set plan='".lt_esc($o['plan'])."', expire_date='{$exp}', auto_renew=1, bill_key='".lt_esc(lt_enc($billkey))."', bill_card='".lt_esc($card)."',
               bill_next='', bill_fail=0, bill_try=NULL where mb_id='".lt_esc($o['mb_id'])."'");
    lt_bill_set($oid, ['status' => 'paid', 'tid' => $r['tid'], 'card' => $card, 'msg' => '첫 결제 · '.$exp.'까지', 'paid_at' => lt_now()]);
    if (function_exists('lt_release_held')) lt_release_held($o['mb_id']); // 보관 리드 꺼내서 밀린 알림톡
    if (function_exists('lt_push')) {
        lt_push($o['mb_id'], 'paid', '💳 정기결제를 시작했어요', $pname.' · '.number_format($o['price']).'원 결제 완료 · '.$exp.'까지 이용할 수 있어요.', 'plan.php');
        lt_push_admin('adm_deposit', '💳 카드 정기결제 시작', $o['mb_id'].' 님 · '.$pname.' · '.number_format($o['price']).'원', 'adm/?tab=bills');
    }
    return ['ok' => true, 'msg' => '결제가 끝났어요.', 'expire' => $exp];
}

/** 매달 자동 결제 (하루 한 번 크론에서) — 결제일(이용 기간 마지막 날)에 결제, 실패하면 3일까지 다시 시도 */
function lt_bill_run()
{
    $today = date('Y-m-d'); $out = ['ok' => 0, 'fail' => 0];
    if (lt_ini_ready() !== '') return $out;
    $rs = sql_query("select l.* from lt_member l join ".G5_TABLE_PREFIX."member g on g.mb_id = l.mb_id
                     where l.bill_key <> '' and l.auto_renew = 1 and l.expire_date <= '{$today}' and l.bill_fail < 3
                       and (l.bill_try is null or l.bill_try < '{$today}') and g.mb_leave_date = '' and g.mb_intercept_date = ''
                       and l.mb_id <> '".LT_REVIEW_ID."'");
    $plans = lt_plans();
    while ($lm = sql_fetch_array($rs)) {
        if (lt_is_super($lm['mb_id'])) continue;
        $plan = ($lm['bill_next'] && isset($plans[$lm['bill_next']])) ? $lm['bill_next'] : $lm['plan'];
        if (!isset($plans[$plan])) continue;
        if (!empty($plans[$plan]['free'])) { // 무료 베이직으로 내려가기: 결제 없이 정기결제 멈춤
            sql_query("update lt_member set plan='basic', expire_date=NULL, auto_renew=0, bill_next='' where mb_id='".lt_esc($lm['mb_id'])."'");
            lt_push($lm['mb_id'], 'paid', '무료 요금제로 바뀌었어요', '정기결제는 멈췄어요. 언제든 나의 요금제에서 다시 올릴 수 있어요.', 'plan.php');
            continue;
        }
        $price = $plans[$plan]['price'];
        sql_query("update lt_member set bill_try='{$today}' where mb_id='".lt_esc($lm['mb_id'])."'");
        $oid = lt_bill_new($lm['mb_id'], $plan, $price, 'renew');
        sql_query("update lt_bill set status='charging' where oid='{$oid}'");
        $mb = get_member($lm['mb_id']);
        $r = lt_ini_charge(lt_dec($lm['bill_key']), $oid, $price, '리드톡 '.$plans[$plan]['name'].' 월 정기결제', ['name' => $mb['mb_name'] ?? '', 'email' => $mb['mb_email'] ?? '', 'tel' => $mb['mb_hp'] ?? '']);
        if ($r['ok']) {
            $base = ($lm['expire_date'] >= lt_add_month($today, -1)) ? $lm['expire_date'] : $today;
            $exp = lt_add_month($base);
            sql_query("update lt_member set plan='".lt_esc($plan)."', expire_date='{$exp}', bill_next='', bill_fail=0 where mb_id='".lt_esc($lm['mb_id'])."'");
            lt_bill_set($oid, ['status' => 'paid', 'tid' => $r['tid'], 'card' => $lm['bill_card'], 'msg' => $exp.'까지', 'paid_at' => lt_now()]);
            if (function_exists('lt_release_held')) lt_release_held($lm['mb_id']);
            lt_push($lm['mb_id'], 'paid', '💳 이번 달 정기결제가 끝났어요', $plans[$plan]['name'].' · '.number_format($price).'원 · '.$exp.'까지 이용할 수 있어요.', 'plan.php');
            $out['ok']++;
        } else {
            $n = (int)$lm['bill_fail'] + 1;
            sql_query("update lt_member set bill_fail='{$n}' where mb_id='".lt_esc($lm['mb_id'])."'");
            lt_bill_set($oid, ['status' => 'fail', 'card' => $lm['bill_card'], 'msg' => mb_substr($r['msg'], 0, 250)]);
            lt_push($lm['mb_id'], 'bill_fail', '⚠️ 정기결제가 안 됐어요', '카드 결제가 실패했어요('.$r['msg'].'). '.($n < 3 ? '내일 다시 시도해요. ' : '').'나의 요금제에서 카드를 확인해 주세요.', 'plan.php');
            lt_push_admin('adm_deposit', '⚠️ 정기결제 실패', $lm['mb_id'].' 님 · '.$r['msg'].' ('.$n.'번째)', 'adm/?tab=bills');
            $out['fail']++;
        }
    }
    return $out;
}

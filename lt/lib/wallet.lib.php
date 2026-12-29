<?php
/* =====================================================================
   충전금 지갑 — 알림톡 1통마다 차감 (실패하면 돌려줌)
   · 충전: 충전용 카드(이니시스 빌키, 구독 카드와 따로)로 1만~10만 원
   · 자동충전: 잔액이 정한 금액보다 적어지면 정한 금액을 자동 결제
   · 잔액 경고: 정한 금액보다 적어지면 앱 알림 (하루 한 번)
   · 최고관리자·심사 계정은 차감하지 않아요
   ===================================================================== */
if (!defined('_GNUBOARD_')) exit;

function lt_charge_units() { return [10000, 30000, 50000, 100000]; }
function lt_wallet_exempt($mb_id) { return (string)$mb_id === '' || lt_is_super($mb_id) || (defined('LT_REVIEW_ID') && $mb_id === LT_REVIEW_ID); }

function lt_wallet($mb_id)
{
    $m = lt_esc($mb_id);
    $w = sql_fetch("select * from lt_wallet where mb_id='{$m}'");
    if (!$w) {
        sql_query("insert ignore into lt_wallet set mb_id='{$m}', balance=0, updated_at='".lt_now()."'");
        $w = sql_fetch("select * from lt_wallet where mb_id='{$m}'");
    }
    return $w;
}
function lt_wallet_balance($mb_id) { return (int)(lt_wallet($mb_id)['balance'] ?? 0); }

/** 잔액 더하기/빼기 (뺄 때 모자라면 false) · 내역 남김 */
function lt_wallet_add($mb_id, $amount, $kind, $ref = '', $memo = '')
{
    global $g5;
    $m = lt_esc($mb_id); $amount = (int)$amount;
    lt_wallet($mb_id);
    if ($amount < 0) sql_query("update lt_wallet set balance = balance + ({$amount}), updated_at='".lt_now()."' where mb_id='{$m}' and balance >= ".(-$amount));
    else sql_query("update lt_wallet set balance = balance + {$amount}, updated_at='".lt_now()."'".($amount > 0 ? ", warned_at=NULL, empty_at=NULL, auto_fail=0" : '')." where mb_id='{$m}'");
    if (mysqli_affected_rows($g5['connect_db']) < 1) return false;
    $bal = lt_wallet_balance($mb_id);
    sql_query("insert into lt_wallet_log set mb_id='{$m}', kind='".lt_esc($kind)."', amount='{$amount}', balance='{$bal}', ref='".lt_esc($ref)."',
               memo='".lt_esc(mb_substr($memo, 0, 250))."', created_at='".lt_now()."'");
    return true;
}

/* ---------------- 충전 결제 ---------------- */
function lt_charge_new($mb_id, $amount, $kind = 'charge')
{
    $oid = lt_ini_oid($kind === 'auto' ? 'LTA' : 'LTW');
    sql_query("insert into lt_charge set oid='{$oid}', mb_id='".lt_esc($mb_id)."', amount='".(int)$amount."', kind='".lt_esc($kind)."', status='ready',
               test='".(lt_ini_test() ? 1 : 0)."', created_at='".lt_now()."'");
    return $oid;
}
function lt_charge_get($oid) { return sql_fetch("select * from lt_charge where oid='".lt_esc($oid)."'") ?: null; }
function lt_charge_set($oid, $f) { $s = []; foreach ($f as $k => $v) $s[] = "`{$k}`=".($v === null ? 'NULL' : "'".lt_esc((string)$v)."'"); sql_query("update lt_charge set ".implode(',', $s)." where oid='".lt_esc($oid)."'"); }

/** 주문(oid)을 충전용 카드로 결제하고 잔액에 넣기 · 같은 주문은 한 번만 */
function lt_charge_pay($oid, $billkey = null, $card = null)
{
    global $g5;
    $o = lt_charge_get($oid);
    if (!$o) return ['ok' => false, 'msg' => '주문을 찾지 못했어요.'];
    sql_query("update lt_charge set status='charging' where oid='".lt_esc($oid)."' and status='ready'");
    if (mysqli_affected_rows($g5['connect_db']) < 1) return ['ok' => $o['status'] === 'paid', 'msg' => $o['status'] === 'paid' ? '이미 충전됐어요.' : '이미 처리한 주문이에요.'];
    $w = lt_wallet($o['mb_id']);
    if ($billkey === null) { $billkey = !empty($w['card_key']) ? lt_dec($w['card_key']) : ''; $card = $w['card_name']; }
    if ($billkey === '') { lt_charge_set($oid, ['status' => 'fail', 'msg' => '충전용 카드가 없어요']); return ['ok' => false, 'msg' => '충전용 카드를 먼저 등록해 주세요.']; }
    $mb = get_member($o['mb_id']);
    $r = lt_ini_charge($billkey, $oid, $o['amount'], '리드톡 알림톡 충전 '.number_format($o['amount']).'원', ['name' => $mb['mb_name'] ?? '', 'email' => $mb['mb_email'] ?? '', 'tel' => $mb['mb_hp'] ?? '']);
    if (!$r['ok']) { lt_charge_set($oid, ['status' => 'fail', 'msg' => mb_substr($r['msg'], 0, 250), 'card' => (string)$card]); return $r; }
    // 새로 등록한 카드면 저장
    if ($billkey !== (!empty($w['card_key']) ? lt_dec($w['card_key']) : ''))
        sql_query("update lt_wallet set card_key='".lt_esc(lt_enc($billkey))."', card_name='".lt_esc((string)$card)."' where mb_id='".lt_esc($o['mb_id'])."'");
    lt_charge_set($oid, ['status' => 'paid', 'tid' => $r['tid'], 'card' => (string)$card, 'msg' => $o['kind'] === 'auto' ? '자동충전' : '충전', 'paid_at' => lt_now()]);
    lt_wallet_add($o['mb_id'], (int)$o['amount'], $o['kind'] === 'auto' ? 'auto' : 'charge', $oid, ($o['kind'] === 'auto' ? '자동충전' : '카드 충전').' · '.$card);
    if (function_exists('lt_push')) {
        lt_push($o['mb_id'], 'paid', '💰 알림톡 충전이 끝났어요', number_format($o['amount']).'원 충전 · 잔액 '.number_format(lt_wallet_balance($o['mb_id'])).'원', 'wallet.php');
        lt_push_admin('adm_deposit', '💰 알림톡 충전', $o['mb_id'].' 님 · '.number_format($o['amount']).'원'.($o['kind'] === 'auto' ? ' (자동충전)' : ''), 'adm/msg.php?tab=charges');
    }
    if (!empty($o['tax'])) lt_wallet_tax_req($oid);
    return ['ok' => true, 'msg' => number_format($o['amount']).'원을 충전했어요.'];
}

/** 세금계산서 신청 (충전 1건당 1번 · 관리자가 홈택스에서 발행) */
function lt_wallet_tax_req($oid)
{
    $o = lt_charge_get($oid);
    if (!$o || $o['status'] !== 'paid') return false;
    if (sql_fetch("select id from lt_wallet_req where kind='tax' and ref='".lt_esc($oid)."'")) return true;
    $biz = lt_wallet($o['mb_id'])['biz_info'] ?? '';
    sql_query("insert into lt_wallet_req set mb_id='".lt_esc($o['mb_id'])."', kind='tax', amount='".(int)$o['amount']."', ref='".lt_esc($oid)."', data='".lt_esc((string)$biz)."', status='req', created_at='".lt_now()."'");
    if (function_exists('lt_push_admin')) lt_push_admin('adm_deposit', '🧾 세금계산서 신청', $o['mb_id'].' 님 · '.number_format($o['amount']).'원', 'adm/msg.php?tab=reqs');
    return true;
}

/** 쓰고 난 뒤: 잔액 경고 · 자동충전 */
function lt_wallet_after_use($mb_id)
{
    if (lt_wallet_exempt($mb_id)) return;
    $w = lt_wallet($mb_id);
    $bal = (int)$w['balance'];
    $m = lt_esc($mb_id);
    // 자동충전 (10분에 한 번만 시도 · 3번 연속 실패하면 멈춤)
    if ($w['auto_on'] && !empty($w['card_key']) && $bal < (int)$w['auto_below'] && (int)$w['auto_fail'] < 3
        && (!$w['auto_try'] || strtotime($w['auto_try']) < time() - 600) && lt_ini_ready() === '') {
        sql_query("update lt_wallet set auto_try='".lt_now()."' where mb_id='{$m}'");
        $oid = lt_charge_new($mb_id, max(10000, (int)$w['auto_amount']), 'auto');
        $r = lt_charge_pay($oid);
        if ($r['ok']) return;
        sql_query("update lt_wallet set auto_fail = auto_fail + 1 where mb_id='{$m}'");
        lt_push($mb_id, 'bill_fail', '⚠️ 알림톡 자동충전이 안 됐어요', '카드 결제가 실패했어요('.$r['msg'].'). 충전 화면에서 카드를 확인해 주세요.', 'wallet.php');
    }
    if ($w['warn_on'] && $bal < (int)$w['warn_below'] && (!$w['warned_at'] || strtotime($w['warned_at']) < time() - 86400)) {
        sql_query("update lt_wallet set warned_at='".lt_now()."' where mb_id='{$m}'");
        lt_push($mb_id, 'wallet_low', '🪫 알림톡 충전금이 얼마 안 남았어요', '잔액 '.number_format($bal).'원 · 다 쓰면 알림톡이 멈춰요. 미리 충전해 두세요.', 'wallet.php');
    }
}
/** 잔액이 모자라서 못 보냈을 때 (하루 한 번 알림) */
function lt_wallet_empty_notice($mb_id)
{
    $w = lt_wallet($mb_id);
    if ($w['empty_at'] && strtotime($w['empty_at']) > time() - 86400) return;
    sql_query("update lt_wallet set empty_at='".lt_now()."' where mb_id='".lt_esc($mb_id)."'");
    lt_push($mb_id, 'wallet_low', '⛔ 충전금이 없어서 알림톡이 멈췄어요', '리드는 계속 저장돼요. 충전하면 바로 다시 보내요. (1통 '.lt_msg_price().'원)', 'wallet.php');
}

/* ---------------- 충전 카드 등록 (이니시스 빌키 · 구독 결제창과 같은 방식) ---------------- */
/** 결제창으로 보낼 필드 · 돌아오는 곳은 pay/wallet_return(_m).php */
function lt_charge_pay_form($oid, $amount, $mb)
{
    $conf = lt_ini_conf();
    $good = '리드톡 알림톡 충전 '.number_format($amount).'원';
    $name = mb_substr($mb['mb_name'] ?: $mb['mb_id'], 0, 30);
    $tel = lt_ini_tel($mb['mb_hp']); $email = lt_ini_email($mb['mb_email']);
    if (lt_ini_is_mobile()) {
        $ts = date('YmdHis');
        return ['mobile' => true, 'action' => 'https://inilite.inicis.com/inibill/inibill_card.jsp', 'fields' => [
            'mid' => $conf['mid'], 'authtype' => 'D', 'orderid' => $oid, 'price' => $amount, 'timestamp' => $ts, 'returnurl' => LT_URL.'/pay/wallet_return_m.php',
            'period' => '', 'goodname' => $good, 'buyername' => $name, 'buyertel' => $tel, 'buyeremail' => $email, 'merchantreserved' => '',
            'hashdata' => hash('sha256', $conf['mid'].$oid.$ts.$conf['litekey'])]];
    }
    $ts = (string)round(microtime(true) * 1000);
    return ['mobile' => false, 'fields' => [
        'version' => '1.0', 'gopaymethod' => '', 'mid' => $conf['mid'], 'oid' => $oid, 'price' => $amount, 'timestamp' => $ts, 'use_chkfake' => 'Y',
        'signature' => hash('sha256', 'oid='.$oid.'&price='.$amount.'&timestamp='.$ts),
        'verification' => hash('sha256', 'oid='.$oid.'&price='.$amount.'&signKey='.$conf['signkey'].'&timestamp='.$ts),
        'mKey' => hash('sha256', $conf['signkey']), 'currency' => 'WON', 'goodname' => $good, 'buyername' => $name, 'buyertel' => $tel, 'buyeremail' => $email,
        'returnUrl' => LT_URL.'/pay/wallet_return.php', 'closeUrl' => LT_URL.'/pay/close.php', 'acceptmethod' => 'BILLAUTH(Card):centerCd(Y)', 'charset' => 'UTF-8']];
}

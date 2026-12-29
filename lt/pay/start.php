<?php
// 카드 정기결제 시작: 주문 확인(결제수단·동의) → 이니시스 결제창(PC 웹표준 / 모바일)
include_once(dirname(__DIR__).'/_common.php');
$lm = lt_require_member();
if (lt_is_app()) lt_go(LT_URL.'/plan.php', '앱에서는 결제할 수 없어요. PC나 휴대폰 인터넷에서 해 주세요.', 'err');
if (lt_is_super($member['mb_id'])) lt_go(LT_URL.'/plan.php', '최고관리자는 결제하지 않아도 돼요.', 'err');
$plans = lt_plans();
$plan = lt_in('plan');
if (!isset($plans[$plan])) lt_go(LT_URL.'/plan.php', '요금제를 골라 주세요.', 'err');
if (!empty($plans[$plan]['free'])) lt_go(LT_URL.'/plan.php', '베이직은 무료라 결제하지 않아도 돼요.');
if (!empty($lm['bill_key']) && !empty($lm['auto_renew'])) lt_go(LT_URL.'/plan.php', '이미 카드 정기결제 중이에요. 요금제 변경은 나의 요금제에서 해 주세요.', 'err');
$why = lt_ini_ready();
$p = $plans[$plan];
$base = ($lm['expire_date'] && $lm['expire_date'] >= date('Y-m-d') && $lm['plan'] !== 'none') ? $lm['expire_date'] : date('Y-m-d');
$exp = lt_add_month($base);
$conf = lt_ini_conf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    if ($why !== '') lt_go(LT_URL.'/pay/start.php?plan='.$plan, '결제 준비 중이에요: '.$why, 'err');
    if (!lt_in('agree1') || !lt_in('agree2')) lt_go(LT_URL.'/pay/start.php?plan='.$plan, '필수 동의에 체크해 주세요.', 'err');
    $oid = lt_bill_new($member['mb_id'], $plan, $p['price'], 'first');
    $good = '리드톡 '.$p['name'].' 월 정기결제';
    $name = mb_substr($member['mb_name'] ?: $member['mb_id'], 0, 30);
    $tel = lt_ini_tel($member['mb_hp']); $email = lt_ini_email($member['mb_email']);
    header('Content-Type: text/html; charset=utf-8');
    if (lt_ini_is_mobile()) {
        // 모바일 빌키 발급
        $ts = date('YmdHis');
        $f = ['mid' => $conf['mid'], 'authtype' => 'D', 'orderid' => $oid, 'price' => $p['price'], 'timestamp' => $ts, 'returnurl' => LT_URL.'/pay/return_m.php',
              'period' => 'M2', 'goodname' => $good, 'buyername' => $name, 'buyertel' => $tel, 'buyeremail' => $email, 'merchantreserved' => '',
              'hashdata' => hash('sha256', $conf['mid'].$oid.$ts.$conf['litekey'])];
        echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>결제창 여는 중</title></head>
<body style="font-family:sans-serif;text-align:center;padding:40px 16px"><p>카드 결제창을 여는 중이에요…</p>
<form id="f" method="post" action="https://inilite.inicis.com/inibill/inibill_card.jsp" accept-charset="UTF-8">';
        foreach ($f as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">';
        echo '<button type="submit" style="padding:14px 24px;font-size:16px">결제창 열기</button></form><script>document.getElementById("f").submit();</script></body></html>';
        exit;
    }
    // PC 웹표준 결제창 (빌키 발급)
    $ts = (string)round(microtime(true) * 1000);
    $f = ['version' => '1.0', 'gopaymethod' => '', 'mid' => $conf['mid'], 'oid' => $oid, 'price' => $p['price'], 'timestamp' => $ts, 'use_chkfake' => 'Y',
          'signature' => hash('sha256', 'oid='.$oid.'&price='.$p['price'].'&timestamp='.$ts),
          'verification' => hash('sha256', 'oid='.$oid.'&price='.$p['price'].'&signKey='.$conf['signkey'].'&timestamp='.$ts),
          'mKey' => hash('sha256', $conf['signkey']), 'currency' => 'WON', 'goodname' => $good, 'buyername' => $name, 'buyertel' => $tel, 'buyeremail' => $email,
          'returnUrl' => LT_URL.'/pay/return.php', 'closeUrl' => LT_URL.'/pay/close.php', 'acceptmethod' => 'BILLAUTH(Card):centerCd(Y)', 'offerPeriod' => 'M2', 'charset' => 'UTF-8'];
    lt_head('결제하기', 'plan'); ?>
<div class="lt-wrap" style="max-width:560px">
  <div class="lt-card" style="text-align:center">
    <h1 class="lt-h1">카드 결제창을 여는 중이에요</h1>
    <p class="lt-desc">창이 안 열리면 아래 버튼을 눌러 주세요.</p>
    <form id="SendPayForm_id" method="post">
      <?php foreach ($f as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">'; ?>
    </form>
    <div class="lt-actions" style="justify-content:center"><button type="button" class="lt-btn" onclick="INIStdPay.pay('SendPayForm_id')">카드 결제창 열기</button>
      <a class="lt-btn gray" href="<?php echo LT_URL; ?>/plan.php">취소</a></div>
  </div>
</div>
<script src="https://stdpay.inicis.com/stdjs/INIStdPay.js" charset="UTF-8"></script>
<script>window.addEventListener('load',function(){ try{ INIStdPay.pay('SendPayForm_id'); }catch(e){} });</script>
<?php lt_tail(); exit;
}

lt_head('결제하기', 'plan');
?>
<div class="lt-wrap" style="max-width:720px">
  <h1 class="lt-h1">결제하기</h1>
  <p class="lt-desc">요금제와 결제 내용을 확인하고 카드로 정기결제를 시작해요.</p>
  <?php if ($conf['test']) { ?><div class="lt-card" style="background:#fff7d6;border-color:#e0b400"><b>🧪 테스트 결제 화면이에요.</b> 금액은 실제와 같고, 테스트로 결제된 금액은 이니시스에서 자동으로 취소돼요.</div><?php } ?>
  <?php if ($why !== '') { ?><div class="lt-card" style="background:#fff0f0;border-color:#d63c3c">카드 결제를 준비하고 있어요. 잠시 뒤에 다시 시도해 주세요.</div><?php } ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="plan" value="<?php echo lt_h($plan); ?>">
    <h2>주문 내용</h2>
    <table class="lt-table">
      <tr><th style="width:34%">상품</th><td><b>리드톡 <?php echo lt_h($p['name']); ?></b> · <?php echo lt_h($p['desc']); ?></td></tr>
      <tr><th>결제 금액</th><td><b style="font-size:20px;color:var(--pri-d)"><?php echo number_format($p['price']); ?>원</b> / 매월</td></tr>
      <tr><th>결제 방식</th><td>카드 정기결제 (매월 자동 결제)</td></tr>
      <tr><th>오늘 결제</th><td><?php echo number_format($p['price']); ?>원</td></tr>
      <tr><th>이용 기간</th><td>~ <?php echo lt_h($exp); ?><?php if ($base > date('Y-m-d')) echo ' <span class="lt-muted">(남은 기간 '.lt_h($base).'까지에 한 달을 붙였어요)</span>'; ?></td></tr>
      <tr><th>다음 결제일</th><td><?php echo lt_h($exp); ?> (그다음부터 매월 같은 날)</td></tr>
    </table>
    <h2 style="margin-top:22px">결제 수단</h2>
    <label class="lt-paym"><input type="radio" name="paym" value="card" checked> 💳 신용카드 · 체크카드</label>
    <h2 style="margin-top:22px">동의</h2>
    <label class="lt-agree"><input type="checkbox" name="agree1" value="1" required> <b>[필수]</b> 매월 <?php echo lt_h(date('j', strtotime($exp))); ?>일쯤(결제일) 등록한 카드로 <?php echo number_format($p['price']); ?>원이 자동 결제되는 것에 동의해요.</label>
    <label class="lt-agree"><input type="checkbox" name="agree2" value="1" required> <b>[필수]</b> <a href="<?php echo LT_URL; ?>/terms.php" target="_blank">이용약관</a>의 정기결제·해지·환불 규정을 확인했어요.</label>
    <p class="lt-muted" style="margin-top:10px">· 해지는 나의 요금제에서 <b>정기결제 스위치를 끄면</b> 돼요. 끈 다음부터 결제가 멈추고, 이미 결제한 기간은 끝까지 쓸 수 있어요.<br>· 이미 결제한 기간의 금액은 환불되지 않아요.</p>
    <div class="lt-actions"><button class="lt-btn lp-cta" <?php echo $why !== '' ? 'disabled' : ''; ?>>결제하기</button>
      <a class="lt-btn gray" href="<?php echo LT_URL; ?>/plan.php">취소</a></div>
  </form>
</div>
<style>.lt-paym{display:flex;gap:10px;align-items:center;border:2px solid var(--pri);border-radius:12px;padding:14px 16px;font-weight:800;background:#eef8f6}
.lt-agree{display:flex;gap:8px;align-items:flex-start;margin:10px 0;line-height:1.6}.lt-agree input{width:20px;height:20px;margin-top:3px;flex:0 0 auto}</style>
<?php lt_tail();

<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$plans = lt_plans();
$month_opts = [1 => 0, 3 => 0, 6 => 0, 12 => 0]; // 개월 => 할인% (관리자 설정에서 바꿀 수 있음)
$custom = json_decode(lt_setting('month_discounts', ''), true);
if (is_array($custom) && $custom) $month_opts = $custom;

$in_app = lt_is_app(); // 앱 안에서는 결제·신청 화면을 숨겨요 (구글·애플 정책)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    if ($in_app && lt_in('act') !== 'cancel') lt_go(LT_URL.'/plan.php', '앱에서는 요금제를 바꿀 수 없어요.', 'err');
    if (lt_in('act') === 'auto') {
        $on = lt_in('auto_renew') ? 1 : 0;
        sql_query("update lt_member set auto_renew='{$on}'".($on ? ", bill_fail=0, bill_try=NULL" : "")." where mb_id='{$mb}'");
        if (!empty($lm['bill_key'])) lt_go(LT_URL.'/plan.php', $on ? '정기결제를 다시 켰어요. 다음 결제일에 자동으로 결제돼요.' : '정기결제를 해지했어요. 다음 결제부터 멈추고, '.$lm['expire_date'].'까지는 그대로 쓸 수 있어요.');
        lt_go(LT_URL.'/plan.php', $on ? '자동 연장을 켰어요.' : '자동 연장을 껐어요. 남은 기간까지는 그대로 쓸 수 있어요.');
    }
    if (lt_in('act') === 'next') { // 정기결제 중 요금제 변경 → 다음 결제일부터
        $np = lt_in('plan');
        if (!isset($plans[$np]) || empty($lm['bill_key'])) lt_go(LT_URL.'/plan.php', '요금제를 확인해 주세요.', 'err');
        sql_query("update lt_member set bill_next='".($np === $lm['plan'] ? '' : lt_esc($np))."' where mb_id='{$mb}'");
        lt_go(LT_URL.'/plan.php', $np === $lm['plan'] ? '요금제 변경을 취소했어요.' : '다음 결제일('.$lm['expire_date'].')부터 '.$plans[$np]['name'].' 요금제로 바뀌어요.');
    }
    if (lt_setting('bank_show', '0') !== '1' && lt_in('act') !== 'cancel') lt_go(LT_URL.'/plan.php', '지금은 카드 정기결제만 받고 있어요.', 'err');
    if (lt_in('act') === 'cancel') {
        sql_query("update lt_order set status='canceled', done_at='".lt_now()."' where id='".(int)lt_in('oid')."' and mb_id='{$mb}' and status='pending'");
        lt_go(LT_URL.'/plan.php', '신청을 취소했어요.');
    }
    $plan = lt_in('plan'); $months = (int)lt_in('months'); $dep = trim(lt_in('depositor'));
    if (!isset($plans[$plan]) || !isset($month_opts[$months]) || $dep === '') lt_go(LT_URL.'/plan.php', '요금제·기간·입금자명을 확인해 주세요.', 'err');
    $amount = (int)round($plans[$plan]['price'] * $months * (100 - (int)$month_opts[$months]) / 100, -1);
    sql_query("insert into lt_order set mb_id='{$mb}', plan='".lt_esc($plan)."', months='{$months}', amount='{$amount}', depositor='".lt_esc($dep)."', status='pending', created_at='".lt_now()."'");
    lt_push_admin('adm_deposit', '💰 입금 신청', $member['mb_id'].' 님 · '.($plans[$plan]['name'] ?? $plan).' '.$months.'개월 · '.number_format($amount).'원 · 입금자 '.$dep, 'adm/?tab=orders');
    lt_go(LT_URL.'/plan.php', '신청했어요! 아래 계좌로 '.number_format($amount).'원을 입금해 주시면 확인 후 바로 열어 드릴게요.');
}

$cur = lt_member_plan($lm);
if (lt_new_plans() && $lm['plan'] !== lt_member_plan_key($lm) && !lt_is_super($member['mb_id'])) $lm['plan'] = lt_member_plan_key($lm);
$super = lt_is_super($member['mb_id']);
$billing = !empty($lm['bill_key']);               // 카드 정기결제 등록됨
$bill_on = $billing && !empty($lm['auto_renew']);  // 정기결제 켜짐
$next = ($lm['bill_next'] ?? '') !== '' && isset($plans[$lm['bill_next']]) ? $lm['bill_next'] : $lm['plan'];
$bank_show = lt_setting('bank_show', '0') === '1';
$ini_test = lt_ini_test();
$res = lt_in('oid') !== '' ? sql_fetch("select * from lt_bill where oid='".lt_esc(lt_in('oid'))."' and mb_id='{$mb}'") : null;
lt_head('나의 요금제', 'plan');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">나의 요금제</h1>
  <p class="lt-desc"><?php echo $in_app ? '지금 쓰는 요금제와 기간을 볼 수 있어요.' : '지금 쓰는 요금제와 기간을 보고, 카드 정기결제를 시작하거나 해지해요.'; ?></p>
  <?php if ($res) { ?><div class="lt-card" style="<?php echo $res['status'] === 'paid' ? 'background:#e6f6f4;border-color:var(--pri)' : 'background:#fff0f0;border-color:#d63c3c'; ?>">
    <?php echo $res['status'] === 'paid' ? '✅ <b>결제가 끝났어요!</b> '.lt_h($plans[$res['plan']]['name'] ?? '').' · '.number_format($res['price']).'원 · '.lt_h($res['msg']) : '⚠️ <b>결제가 끝나지 않았어요.</b> '.lt_h($res['msg'] ?: '결제창을 닫았거나 카드 등록이 취소됐어요.'); ?></div><?php } ?>
  <?php if (lt_new_plans() && !$in_app) echo lt_included_table_html(); ?>
  <?php if ($ini_test && !$in_app && !$super) { ?><div class="lt-card" style="background:#fff7d6;border-color:#e0b400"><b>🧪 테스트 결제 중이에요.</b> 금액은 실제와 같고, 테스트로 결제된 금액은 이니시스에서 자동으로 취소돼요.</div><?php } ?>

  <div class="lt-card">
    <div class="lt-row" style="align-items:flex-start">
      <div>
        <div class="lt-muted">지금 요금제</div>
        <div style="font-size:24px;font-weight:800;color:var(--pri-d)"><?php echo lt_h($cur['name'] ?? '이용 기간 만료'); ?></div>
        <?php if ($super) { ?>
          <div class="lt-muted">기간·폼 개수·리드 수 제한 없이 모든 기능을 쓸 수 있어요.</div>
        <?php } else { ?>
          <?php if (lt_new_plans() && lt_member_plan_key($lm) === 'basic') { $used = lt_month_lead_count($member['mb_id']); ?>
          <div>무료 · 기간 제한 없이 써요 · 이번 달 리드 <b><?php echo number_format($used); ?></b> / <?php echo number_format($cur['leads']); ?>건</div>
          <?php } else { ?>
          <div><?php echo $lm['expire_date'] ? lt_h($lm['expire_date']).'까지' : ''; ?>
            <?php echo lt_member_active($lm) ? ' · 남은 '.max(0, lt_days_left($lm)).'일' : ' <span class="lt-badge orange">기간 만료</span>'; ?></div>
          <?php } ?>
          <?php if ($cur) { ?><div class="lt-muted"><?php echo lt_h($cur['desc']); ?></div><?php } ?>
        <?php } ?>
      </div>
      <?php if (!$super && !$in_app && $billing) { ?>
      <form method="post" class="auto" style="min-width:280px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="auto">
        <div class="lt-row" style="gap:10px;align-items:center;justify-content:flex-start">
          <label class="lt-sw"><input type="checkbox" name="auto_renew" value="1" <?php echo $bill_on ? 'checked' : ''; ?> onchange="if(!this.checked && !confirm('정기결제를 해지할까요?\n다음 결제부터 멈추고, <?php echo lt_h($lm['expire_date']); ?>까지는 그대로 쓸 수 있어요.')){this.checked=true;return;} this.form.submit()"><i></i></label>
          <b>카드 정기결제 <?php echo $bill_on ? '<span style="color:var(--pri-d)">켜짐</span>' : '<span style="color:#d63c3c">꺼짐(해지)</span>'; ?></b></div>
        <p class="lt-muted" style="margin:6px 0 0">💳 <?php echo lt_h($lm['bill_card'] ?: '등록한 카드'); ?><br>
          <?php if ($bill_on) { ?>다음 결제일 <b><?php echo lt_h($lm['expire_date']); ?></b> · <?php echo lt_h($plans[$next]['name'] ?? ''); ?> <?php echo number_format($plans[$next]['price'] ?? 0); ?>원<br>스위치를 끄면 해지돼요. 이미 결제한 기간은 끝까지 쓸 수 있어요.
          <?php } else { ?><?php echo lt_h($lm['expire_date']); ?>까지 쓸 수 있고, 그다음엔 결제되지 않아요. 다시 켜면 이어서 결제돼요.<?php } ?>
          <?php if ((int)$lm['bill_fail'] > 0) echo '<br><span style="color:#d63c3c;font-weight:700">⚠️ 최근 결제가 '.(int)$lm['bill_fail'].'번 실패했어요. 카드를 확인해 주세요.</span>'; ?></p>
      </form>
      <?php } ?>
    </div>
  </div>

  <?php if ($in_app) { ?>
  <div class="lt-card"><p style="margin:0">지금은 앱에서 요금제를 바꾸거나 연장할 수 없어요.</p></div>
  <?php } else { ?>
  <div class="lt-grid c<?php echo count($plans) >= 3 ? 3 : 2; ?>">
    <?php foreach ($plans as $k => $p) { ?>
    <div class="lp-price <?php echo $k === 'pro' ? 'best' : ''; ?>">
      <h3><?php echo lt_h($p['name']); ?></h3>
      <div class="won"><?php echo !empty($p['free']) ? '무료' : number_format($p['price']).'원<span class="lt-muted"> / 월</span>'; ?></div>
      <p class="lt-muted"><?php echo lt_h($p['desc']); ?></p>
      <?php if ($super) { ?>
      <?php } elseif (!empty($p['free']) && !$bill_on) { ?>
        <?php if (lt_member_plan_key($lm) === 'basic') { ?><div class="lt-btn line" style="width:100%;text-align:center;cursor:default">✔ 지금 쓰는 요금제</div>
        <?php } else { ?><p class="lt-muted" style="text-align:center;margin:8px 0 0">유료 기간이 끝나면 자동으로 무료 요금제가 돼요</p><?php } ?>
      <?php } elseif ($bill_on) { ?>
        <?php if ($k === $next) { ?><div class="lt-btn line" style="width:100%;text-align:center;cursor:default"><?php echo $k === $lm['plan'] ? '✔ 지금 쓰는 요금제' : '✔ 다음 결제일부터 적용'; ?></div>
        <?php } else { ?><form method="post"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="next"><input type="hidden" name="plan" value="<?php echo $k; ?>">
          <button class="lt-btn gray" style="width:100%"><?php echo $k === $lm['plan'] ? '이 요금제 유지하기' : '다음 결제일부터 이 요금제로'; ?></button></form><?php } ?>
      <?php } else { ?>
        <a class="lt-btn" style="width:100%;text-align:center" href="<?php echo LT_URL; ?>/pay/start.php?plan=<?php echo $k; ?>">💳 정기결제 하기</a>
      <?php } ?>
    </div>
    <?php } ?>
  </div>

  <?php if (!$super) { ?>
  <div class="lt-card" style="margin-top:16px">
    <h2>카드 결제 내역</h2>
    <table class="lt-table"><tr><th>날짜</th><th>내용</th><th>금액</th><th>상태</th></tr>
    <?php $r = sql_query("select * from lt_bill where mb_id='{$mb}' and status in ('paid','fail') order by id desc limit 24"); $n = 0;
    while ($b = sql_fetch_array($r)) { $n++; ?>
      <tr><td><?php echo substr($b['paid_at'] ?: $b['created_at'], 0, 10); ?></td>
        <td><?php echo lt_h(($plans[$b['plan']]['name'] ?? $b['plan']).' · '.($b['kind'] === 'first' ? '첫 결제' : '매월 자동 결제')); ?><?php echo $b['test'] ? ' <span class="lt-badge orange">테스트</span>' : ''; ?></td>
        <td><?php echo number_format($b['price']); ?>원</td>
        <td><?php echo $b['status'] === 'paid' ? '<span class="lt-badge green">결제 완료</span>' : '<span class="lt-badge orange">실패</span> <span class="lt-muted">'.lt_h($b['msg']).'</span>'; ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="4" class="lt-muted">결제 내역이 없어요.</td></tr>'; ?>
    </table>
    <p class="lt-muted" style="margin:10px 0 0">· 정기결제는 매월 결제일(이용 기간 마지막 날)에 등록한 카드로 자동 결제돼요.<br>· 해지는 위의 <b>카드 정기결제 스위치</b>를 끄면 돼요. 이미 결제한 기간은 끝까지 쓸 수 있고, 남은 기간은 환불되지 않아요.</p>
  </div>
  <?php } ?>

  <?php if ($bank_show) { ?>
  <div class="lt-grid c2" style="margin-top:16px">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?>
      <h2>무통장 입금으로 신청하기</h2>
      <label>요금제</label>
      <select name="plan" id="pp" onchange="calc()"><?php foreach ($plans as $k => $p) if (empty($p['free'])) echo '<option value="'.$k.'" data-price="'.$p['price'].'" '.($k === 'pro' ? 'selected' : '').'>'.lt_h($p['name']).' · 월 '.number_format($p['price']).'원</option>'; ?></select>
      <label>기간</label>
      <select name="months" id="pm" onchange="calc()"><?php foreach ($month_opts as $m => $d) echo '<option value="'.(int)$m.'" data-dc="'.(int)$d.'">'.(int)$m.'개월'.($d ? ' ('.(int)$d.'% 할인)' : '').'</option>'; ?></select>
      <label>입금자명</label><input type="text" name="depositor" required value="<?php echo lt_h($member['mb_name']); ?>">
      <p style="font-size:18px;margin:16px 0 0">입금하실 금액 <b id="amt" style="color:var(--pri-d)"></b></p>
      <div class="lt-actions"><button class="lt-btn">신청하기</button></div>
      <p class="lt-muted">입금이 확인되면 지금 남은 기간에 이어서 늘려 드려요.</p>
    </form>
    <div class="lt-card">
      <h2>입금 계좌</h2>
      <p class="lt-pre" style="font-size:16px"><?php echo lt_h(lt_setting('bank_info', '관리자가 계좌를 등록하면 여기에 보여요.')); ?></p>
      <h3>신청 내역</h3>
      <table class="lt-table"><tr><th>신청일</th><th>내용</th><th>금액</th><th>상태</th></tr>
      <?php $r = sql_query("select * from lt_order where mb_id='{$mb}' order by id desc limit 20"); $n = 0;
      while ($o = sql_fetch_array($r)) { $n++; ?>
        <tr><td><?php echo substr($o['created_at'], 0, 10); ?></td><td><?php echo lt_h(($plans[$o['plan']]['name'] ?? $o['plan']).' '.$o['months'].'개월'); ?></td>
          <td><?php echo number_format($o['amount']); ?>원</td>
          <td><?php echo ['pending' => '<span class="lt-badge orange">입금 확인 중</span>', 'approved' => '<span class="lt-badge green">완료</span>', 'canceled' => '<span class="lt-badge gray">취소</span>'][$o['status']] ?? $o['status']; ?>
            <?php if ($o['status'] === 'pending') { ?><form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="oid" value="<?php echo (int)$o['id']; ?>"><button class="lt-btn xs gray">취소</button></form><?php } ?></td></tr>
      <?php } if (!$n) echo '<tr><td colspan="4" class="lt-muted">신청 내역이 없어요.</td></tr>'; ?>
      </table>
    </div>
  </div>
  <?php } ?>
  <?php } ?>

  <?php // 🔔 알림 설정 — 모든 앱 알림을 여기서 켜고 꺼요
  $nt_types = [];
  $r = sql_query("select * from lt_push_type where active=1".($super ? '' : ' and admin_only=0')." order by sort, code");
  while ($t = sql_fetch_array($r)) $nt_types[$t['grp'] ?: '기타'][] = $t;
  $nt_devs = (int)sql_fetch("select count(*) c from lt_app_device where mb_id='{$mb}'")['c']; ?>
  <style>
  .nt-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 2px;border-bottom:1px solid var(--line)}
  .nt-row:last-child{border-bottom:0}
  .nt-row b{font-size:16px;display:block;margin-bottom:3px}
  .nt-row span{font-size:14px;color:#000;line-height:1.5}
  .nt-grp{font-size:14px;font-weight:800;color:var(--pri);margin:14px 0 2px}
  </style>
  <div class="lt-card" id="notify" style="margin-top:16px;scroll-margin-top:80px">
    <h2>🔔 앱 알림 설정</h2>
    <p class="lt-muted" style="margin:0">리드톡 앱으로 받을 알림을 스위치로 켜고 꺼요. 바꾸면 바로 저장돼요. <a href="<?php echo LT_URL; ?>/app/inbox.php">받은 알림 보기</a></p>
    <?php if (!$nt_devs) { ?><div class="lt-alert info" style="margin-top:10px">아직 이 계정으로 로그인한 리드톡 앱이 없어요. 앱을 깔고 로그인하면 여기서 고른 알림이 휴대폰으로 와요. <a href="<?php echo LT_URL; ?>/app/">📱 앱 받기</a></div><?php } ?>
    <?php foreach ($nt_types as $g => $list) { ?>
      <p class="nt-grp"><?php echo lt_h($g); ?></p>
      <?php foreach ($list as $t) { $on = lt_push_on($member['mb_id'], $t['code']); ?>
      <div class="nt-row">
        <div><b><?php echo lt_h($t['title']); ?></b><span><?php echo lt_h($t['descr']); ?></span></div>
        <label class="lt-sw"><input type="checkbox" class="nt-sw" data-code="<?php echo lt_h($t['code']); ?>" <?php echo $on ? 'checked' : ''; ?>><i></i></label>
      </div>
      <?php } ?>
    <?php } ?>
  </div>
</div>
<script>
document.querySelectorAll('.nt-sw').forEach(function(c){
  c.addEventListener('change', function(){
    var f = new FormData(); f.append('act','set'); f.append('code', c.dataset.code); f.append('on', c.checked ? 1 : 0);
    f.append('lt_token', <?php echo json_encode(lt_token()); ?>);
    fetch(<?php echo json_encode(LT_URL.'/app/notify.php'); ?>, {method:'POST', body:f, credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){ if(!j.ok){ c.checked=!c.checked; alert('저장하지 못했어요. 다시 눌러 주세요.'); } }).catch(function(){ c.checked=!c.checked; alert('인터넷 연결을 확인해 주세요.'); });
  });
});
function calc(){
  if(!document.getElementById('pp')) return;
  var p=document.getElementById('pp'), m=document.getElementById('pm');
  var price=+p.options[p.selectedIndex].dataset.price, mo=+m.value, dc=+m.options[m.selectedIndex].dataset.dc;
  var a=Math.round(price*mo*(100-dc)/100/10)*10;
  document.getElementById('amt').textContent=a.toLocaleString()+'원';
}
calc();
</script>
<?php lt_tail();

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
        sql_query("update lt_member set auto_renew='{$on}' where mb_id='{$mb}'");
        lt_go(LT_URL.'/plan.php', $on ? '자동 연장을 켰어요.' : '자동 연장을 껐어요. 남은 기간까지는 그대로 쓸 수 있어요.');
    }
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
$super = lt_is_super($member['mb_id']);
lt_head('나의 요금제', 'plan');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">나의 요금제</h1>
  <p class="lt-desc"><?php echo $in_app ? '지금 쓰는 요금제와 기간을 볼 수 있어요.' : '지금 쓰는 요금제와 기간을 보고, 연장이나 변경을 신청해요.'; ?></p>

  <div class="lt-card">
    <div class="lt-row" style="align-items:flex-start">
      <div>
        <div class="lt-muted">지금 요금제</div>
        <div style="font-size:24px;font-weight:800;color:var(--pri-d)"><?php echo lt_h($cur['name'] ?? '이용 기간 만료'); ?></div>
        <?php if ($super) { ?>
          <div class="lt-muted">기간·폼 개수·리드 수 제한 없이 모든 기능을 쓸 수 있어요.</div>
        <?php } else { ?>
          <div><?php echo $lm['expire_date'] ? lt_h($lm['expire_date']).'까지' : ''; ?>
            <?php echo lt_member_active($lm) ? ' · 남은 '.max(0, lt_days_left($lm)).'일' : ' <span class="lt-badge orange">기간 만료</span>'; ?></div>
          <?php if ($cur) { ?><div class="lt-muted"><?php echo lt_h($cur['desc']); ?></div><?php } ?>
        <?php } ?>
      </div>
      <?php if (!$super && !$in_app) { ?>
      <form method="post" class="auto" style="min-width:260px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="auto">
        <label class="lt-toggle"><input type="checkbox" name="auto_renew" value="1" <?php echo !empty($lm['auto_renew']) ? 'checked' : ''; ?> onchange="this.form.submit()">
          <span class="lt-toggle-ui"></span><b>자동 연장 <?php echo !empty($lm['auto_renew']) ? '켜짐' : '꺼짐'; ?></b></label>
        <p class="lt-muted" style="margin:6px 0 0">언제든 껐다 켤 수 있어요. 지금은 무통장 입금으로만 결제돼서 이 스위치는 다음 결제 여부를 저장해 둬요.
          카드 정기결제가 연결되면 이 스위치대로 자동 결제돼요.</p>
      </form>
      <?php } ?>
    </div>
  </div>

  <?php if ($in_app) { ?>
  <div class="lt-card"><p style="margin:0">지금은 앱에서 요금제를 바꾸거나 연장할 수 없어요.</p></div>
  <?php } else { ?>
  <div class="lt-grid c3">
    <?php foreach ($plans as $k => $p) { ?>
    <div class="lp-price <?php echo $k === 'pro' ? 'best' : ''; ?>">
      <h3><?php echo lt_h($p['name']); ?></h3>
      <div class="won"><?php echo number_format($p['price']); ?>원<span class="lt-muted"> / 월</span></div>
      <p class="lt-muted"><?php echo lt_h($p['desc']); ?></p>
    </div>
    <?php } ?>
  </div>

  <div class="lt-grid c2" style="margin-top:16px">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?>
      <h2>무통장 입금으로 신청하기</h2>
      <label>요금제</label>
      <select name="plan" id="pp" onchange="calc()"><?php foreach ($plans as $k => $p) echo '<option value="'.$k.'" data-price="'.$p['price'].'" '.($k === 'pro' ? 'selected' : '').'>'.lt_h($p['name']).' · 월 '.number_format($p['price']).'원</option>'; ?></select>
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
</div>
<script>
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

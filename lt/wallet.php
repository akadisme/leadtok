<?php
// 결제 및 잔액 (알림톡 충전금) — 충전 · 충전용 카드 · 자동충전 · 잔액 경고 · 내역 · 세금계산서 · 환불 신청
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mbid = $member['mb_id']; $m = lt_esc($mbid);
$in_app = lt_is_app();
$tab = lt_in('tab', 'home');
$w = lt_wallet($mbid);
$units = lt_charge_units();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');
    $go = function ($msg, $t = 'ok', $tb = 'home') { lt_go(LT_URL.'/wallet.php?tab='.$tb, $msg, $t); };
    if ($in_app && in_array($act, ['charge', 'card'], true)) $go('충전은 PC나 휴대폰 인터넷(크롬·사파리)에서 리드톡에 들어와서 해 주세요.', 'err');
    if ($act === 'charge' || $act === 'card') {
        $amount = (int)lt_in('amount');
        if (!in_array($amount, $units, true)) $go('충전 금액을 골라 주세요.', 'err');
        if (($why = lt_ini_ready()) !== '') $go('카드 결제를 준비하고 있어요. 잠시 뒤에 다시 해 주세요.', 'err');
        if (lt_in('tax')) { // 세금계산서 받을 사업자 정보 저장
            $biz = ['no' => preg_replace('/[^0-9\-]/', '', lt_in('biz_no')), 'name' => trim(lt_in('biz_name')), 'ceo' => trim(lt_in('biz_ceo')), 'email' => trim(lt_in('biz_email')), 'addr' => trim(lt_in('biz_addr'))];
            if (strlen(preg_replace('/[^0-9]/', '', $biz['no'])) !== 10 || $biz['name'] === '' || $biz['email'] === '') $go('세금계산서를 받으려면 사업자번호·상호·이메일을 넣어 주세요.', 'err');
            sql_query("update lt_wallet set biz_info='".lt_esc(json_encode($biz, JSON_UNESCAPED_UNICODE))."' where mb_id='{$m}'");
        }
        $oid = lt_charge_new($mbid, $amount, 'charge');
        if (lt_in('tax')) sql_query("update lt_charge set tax=1 where oid='".lt_esc($oid)."'");
        if ($act === 'charge' && !empty($w['card_key'])) { // 등록한 카드로 바로 결제
            $r = lt_charge_pay($oid);
            if ($r['ok']) lt_wallet_tax_req($oid);
            $go($r['ok'] ? $r['msg'].' 잔액 '.number_format(lt_wallet_balance($mbid)).'원' : '충전 실패: '.$r['msg'], $r['ok'] ? 'ok' : 'err');
        }
        // 카드 등록(빌키) 결제창 → pay/wallet_return(_m).php 에서 충전까지
        $pf = lt_charge_pay_form($oid, $amount, $member);
        if ($pf['mobile']) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>결제창 여는 중</title></head>
<body style="font-family:sans-serif;text-align:center;padding:40px 16px"><p>카드 결제창을 여는 중이에요…</p><form id="f" method="post" action="'.lt_h($pf['action']).'" accept-charset="UTF-8">';
            foreach ($pf['fields'] as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">';
            echo '<button type="submit" style="padding:14px 24px;font-size:16px">결제창 열기</button></form><script>document.getElementById("f").submit();</script></body></html>';
            exit;
        }
        lt_head('충전하기', 'wallet'); ?>
<div class="lt-wrap" style="max-width:560px"><div class="lt-card" style="text-align:center">
  <h1 class="lt-h1">카드 결제창을 여는 중이에요</h1><p class="lt-desc">처음 한 번 충전용 카드를 등록하면, 다음부터는 버튼 한 번으로 충전돼요.</p>
  <form id="SendPayForm_id" method="post"><?php foreach ($pf['fields'] as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">'; ?></form>
  <div class="lt-actions" style="justify-content:center"><button type="button" class="lt-btn" onclick="INIStdPay.pay('SendPayForm_id')">카드 결제창 열기</button><a class="lt-btn gray" href="<?php echo LT_URL; ?>/wallet.php">취소</a></div>
</div></div>
<script src="https://stdpay.inicis.com/stdjs/INIStdPay.js" charset="UTF-8"></script>
<script>window.addEventListener('load',function(){ try{ INIStdPay.pay('SendPayForm_id'); }catch(e){} });</script>
<?php   lt_tail(); exit;
    }
    if ($act === 'auto') {
        $below = max(1000, (int)lt_in('auto_below')); $amt = (int)lt_in('auto_amount');
        if (!in_array($amt, $units, true)) $amt = 10000;
        $on = lt_in('auto_on') ? 1 : 0;
        if ($on && empty($w['card_key'])) $go('자동충전을 켜려면 먼저 한 번 카드로 충전해서 충전용 카드를 등록해 주세요.', 'err');
        sql_query("update lt_wallet set auto_on='{$on}', auto_below='{$below}', auto_amount='{$amt}', auto_fail=0 where mb_id='{$m}'");
        $go($on ? '자동충전을 켰어요. 잔액이 '.number_format($below).'원보다 적어지면 '.number_format($amt).'원이 충전돼요.' : '자동충전을 껐어요.');
    }
    if ($act === 'warn') {
        sql_query("update lt_wallet set warn_on='".(lt_in('warn_on') ? 1 : 0)."', warn_below='".max(0, (int)lt_in('warn_below'))."' where mb_id='{$m}'");
        $go('잔액 경고를 저장했어요.');
    }
    if ($act === 'card_del') {
        sql_query("update lt_wallet set card_key='', card_name='', auto_on=0 where mb_id='{$m}'");
        $go('충전용 카드를 지웠어요. 자동충전도 꺼졌어요.');
    }
    if ($act === 'tax_req') {
        $oid = lt_in('oid');
        $c = sql_fetch("select * from lt_charge where oid='".lt_esc($oid)."' and mb_id='{$m}' and status='paid'");
        if (!$c) $go('충전 내역을 찾지 못했어요.', 'err', 'charges');
        if (empty($w['biz_info'])) $go('먼저 아래 [세금계산서 정보]에 사업자 정보를 넣어 주세요.', 'err', 'tax');
        sql_query("update lt_charge set tax=1 where id='".(int)$c['id']."'");
        lt_wallet_tax_req($oid);
        $go('세금계산서를 신청했어요. 확인 후 이메일로 발행해 드려요.', 'ok', 'charges');
    }
    if ($act === 'biz') {
        $biz = ['no' => preg_replace('/[^0-9\-]/', '', lt_in('biz_no')), 'name' => trim(lt_in('biz_name')), 'ceo' => trim(lt_in('biz_ceo')), 'email' => trim(lt_in('biz_email')), 'addr' => trim(lt_in('biz_addr'))];
        sql_query("update lt_wallet set biz_info='".lt_esc(json_encode($biz, JSON_UNESCAPED_UNICODE))."' where mb_id='{$m}'");
        $go('세금계산서 정보를 저장했어요.', 'ok', 'tax');
    }
    if ($act === 'refund') {
        $amt = (int)lt_in('amount'); $bal = lt_wallet_balance($mbid);
        if ($amt < 1 || $amt > $bal) $go('환불받을 금액을 잔액 안에서 넣어 주세요.', 'err', 'refund');
        $d = ['bank' => trim(lt_in('bank')), 'account' => trim(lt_in('account')), 'holder' => trim(lt_in('holder')), 'reason' => trim(lt_in('reason'))];
        if ($d['bank'] === '' || $d['account'] === '' || $d['holder'] === '') $go('은행·계좌번호·예금주를 넣어 주세요.', 'err', 'refund');
        if (sql_fetch("select id from lt_wallet_req where mb_id='{$m}' and kind='refund' and status='req'")) $go('이미 접수된 환불 신청이 있어요. 처리될 때까지 기다려 주세요.', 'err', 'refund');
        sql_query("insert into lt_wallet_req set mb_id='{$m}', kind='refund', amount='{$amt}', data='".lt_esc(json_encode($d, JSON_UNESCAPED_UNICODE))."', status='req', created_at='".lt_now()."'");
        lt_push_admin('adm_deposit', '💸 충전금 환불 신청', $mbid.' 님 · '.number_format($amt).'원', 'adm/msg.php?tab=reqs');
        $go('환불 신청을 접수했어요. 확인 후 영업일 3일 안에 보내 드려요.', 'ok', 'refund');
    }
}

if (($oid = lt_in('oid')) !== '' && ($oc = lt_charge_get($oid)) && $oc['mb_id'] === $mbid) { // 결제창에서 돌아옴
    if ($oc['status'] === 'paid') lt_flash(number_format($oc['amount']).'원을 충전했어요. 다음부터는 [등록한 카드로 충전] 한 번이면 돼요.');
    elseif ($oc['status'] === 'fail') lt_flash('충전하지 못했어요: '.$oc['msg'], 'err');
}
$w = lt_wallet($mbid); $biz = (array)json_decode((string)$w['biz_info'], true);
$month_use = (int)sql_fetch("select -sum(amount) s from lt_wallet_log where mb_id='{$m}' and kind in ('use','refund') and created_at >= '".date('Y-m-01')."'")['s'];
lt_head('결제 및 잔액', 'wallet');
?>
<style>
.wl-hero{background:linear-gradient(135deg,#0e9f8e,#0b7f72);color:#fff;border-radius:18px;padding:24px;margin-bottom:16px;position:relative;overflow:hidden}
.wl-hero:after{content:'💬';position:absolute;right:-10px;bottom:-30px;font-size:150px;opacity:.12}
.wl-hero small{opacity:.85}.wl-bal{font-size:40px;font-weight:900;letter-spacing:-1px;margin:6px 0 2px}
.wl-units{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:14px 0}@media(max-width:600px){.wl-units{grid-template-columns:repeat(2,1fr)}}
.wl-unit{border:2px solid var(--line);border-radius:12px;padding:14px 6px;text-align:center;font-weight:800;font-size:17px;cursor:pointer;background:#fff}
.wl-unit input{display:none}.wl-unit:has(input:checked){border-color:var(--pri);background:#e6f6f4;color:var(--pri-d)}
.wl-kv{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #f0f2f4}
</style>
<div class="lt-wrap">
  <h1 class="lt-h1">결제 및 잔액</h1>
  <p class="lt-desc">알림톡은 충전금에서 1통 <b><?php echo number_format(lt_msg_price()); ?>원</b>씩 빠져요. 보내지 못한 알림톡은 빠지지 않아요(실패하면 돌려드려요).</p>
  <div class="lt-tabs">
    <?php foreach (['home' => '잔액 관리', 'charges' => '충전 내역', 'uses' => '사용 내역', 'tax' => '세금계산서', 'refund' => '환불'] as $k => $v) echo '<a href="?tab='.$k.'" class="'.($tab === $k ? 'on' : '').'">'.$v.'</a>'; ?>
  </div>

<?php if ($tab === 'home') { ?>
  <div class="wl-hero">
    <small>총 잔액</small><div class="wl-bal"><?php echo number_format((int)$w['balance']); ?>원</div>
    <small>약 <?php echo number_format(floor((int)$w['balance'] / lt_msg_price())); ?>통 보낼 수 있어요 · 이번 달 사용 <?php echo number_format(max(0, $month_use)); ?>원<?php echo lt_wallet_exempt($mbid) ? ' · 최고관리자는 차감하지 않아요' : ''; ?></small>
  </div>
  <?php if ($in_app) { ?>
  <div class="lt-card"><b>충전은 앱 밖에서 해 주세요.</b><p class="lt-muted" style="margin:6px 0 0">PC나 휴대폰 인터넷(크롬·사파리)에서 리드톡에 로그인하면 충전할 수 있어요.</p></div>
  <?php } else { ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?>
    <h2>충전하기</h2>
    <div class="wl-units"><?php foreach ($units as $i => $u) echo '<label class="wl-unit"><input type="radio" name="amount" value="'.$u.'" '.($i === 0 ? 'checked' : '').'>'.number_format($u).'원<br><span class="lt-muted" style="font-weight:400;font-size:13px">약 '.number_format(floor($u / lt_msg_price())).'통</span></label>'; ?></div>
    <label class="lt-toggle"><input type="checkbox" name="tax" value="1" id="taxChk" <?php echo $biz ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>세금계산서 받기 (사업자)</span></label>
    <div id="taxBox" style="<?php echo $biz ? '' : 'display:none'; ?>">
      <div class="lt-grid c2"><div><label>사업자등록번호</label><input type="text" name="biz_no" value="<?php echo lt_h($biz['no'] ?? ''); ?>" placeholder="000-00-00000"></div>
        <div><label>상호</label><input type="text" name="biz_name" value="<?php echo lt_h($biz['name'] ?? ''); ?>"></div>
        <div><label>대표자</label><input type="text" name="biz_ceo" value="<?php echo lt_h($biz['ceo'] ?? ''); ?>"></div>
        <div><label>받을 이메일</label><input type="email" name="biz_email" value="<?php echo lt_h($biz['email'] ?? ''); ?>"></div></div>
      <label>사업장 주소</label><input type="text" name="biz_addr" value="<?php echo lt_h($biz['addr'] ?? ''); ?>">
    </div>
    <div class="lt-actions">
      <?php if (!empty($w['card_key'])) { ?>
        <button class="lt-btn" name="act" value="charge" onclick="return confirm('등록한 카드(<?php echo lt_h($w['card_name']); ?>)로 충전할까요?')">💳 등록한 카드로 충전</button>
        <button class="lt-btn gray" name="act" value="card">다른 카드로 충전</button>
      <?php } else { ?><button class="lt-btn" name="act" value="card">💳 카드로 충전하기</button><?php } ?>
    </div>
    <p class="lt-muted">· 처음 충전할 때 카드를 등록하면 다음부터 버튼 한 번으로 충전돼요. 이 카드는 월 구독료 카드와 따로 관리돼요.<br>· 남은 충전금은 [환불] 탭에서 신청하면 돌려드려요. 충전금은 충전일로부터 5년 동안 쓸 수 있어요.</p>
  </form>
  <?php } ?>
  <div class="lt-grid c2">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="auto">
      <div class="lt-row"><h2 style="margin:0">자동충전</h2><label class="lt-sw"><input type="checkbox" name="auto_on" value="1" <?php echo $w['auto_on'] ? 'checked' : ''; ?>><i></i></label></div>
      <p class="lt-muted">잔액이 정한 금액보다 적어지면 충전용 카드로 자동 충전해요. 알림톡이 멈추지 않아요.</p>
      <div class="lt-grid c2"><div><label>잔액이 이보다 적으면</label><input type="number" name="auto_below" value="<?php echo (int)$w['auto_below']; ?>" step="1000" min="1000"></div>
        <div><label>이만큼 충전</label><select name="auto_amount"><?php foreach ($units as $u) echo '<option value="'.$u.'" '.((int)$w['auto_amount'] === $u ? 'selected' : '').'>'.number_format($u).'원</option>'; ?></select></div></div>
      <p class="lt-muted">💳 충전용 카드: <?php echo $w['card_key'] ? '<b>'.lt_h($w['card_name']).'</b>' : '없음 (먼저 한 번 카드로 충전해 주세요)'; ?><?php echo (int)$w['auto_fail'] > 0 ? '<br><span style="color:#d63c3c">⚠️ 최근 자동충전이 '.(int)$w['auto_fail'].'번 실패했어요.</span>' : ''; ?></p>
      <div class="lt-actions"><button class="lt-btn">저장</button><?php if ($w['card_key']) { ?><button class="lt-btn gray" name="act" value="card_del" onclick="return confirm('충전용 카드를 지울까요? 자동충전도 꺼져요.')">카드 지우기</button><?php } ?></div>
    </form>
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="warn">
      <div class="lt-row"><h2 style="margin:0">잔액 부족 알림</h2><label class="lt-sw"><input type="checkbox" name="warn_on" value="1" <?php echo $w['warn_on'] ? 'checked' : ''; ?>><i></i></label></div>
      <p class="lt-muted">잔액이 정한 금액보다 적어지면 앱으로 알려 드려요 (하루 한 번).</p>
      <label>이 금액보다 적어지면</label><input type="number" name="warn_below" value="<?php echo (int)$w['warn_below']; ?>" step="500" min="0">
      <div class="lt-wl-kv lt-muted" style="margin-top:8px">단가 조회 · 카카오 알림톡 <b><?php echo number_format(lt_msg_price()); ?>원</b>/통 (부가세 포함) · 실패 시 차감 안 함</div>
      <div class="lt-actions"><button class="lt-btn">저장</button></div>
    </form>
  </div>
<script>document.getElementById('taxChk')&&document.getElementById('taxChk').addEventListener('change',function(){document.getElementById('taxBox').style.display=this.checked?'':'none'});</script>

<?php } elseif ($tab === 'charges') {
    $r = sql_query("select * from lt_charge where mb_id='{$m}' and status in ('paid','fail') order by id desc limit 200");
    $reqs = []; $rq = sql_query("select ref, status from lt_wallet_req where mb_id='{$m}' and kind='tax'"); while ($x = sql_fetch_array($rq)) $reqs[$x['ref']] = $x['status']; ?>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>일시</th><th>내용</th><th>금액</th><th>카드</th><th>상태</th><th>세금계산서</th></tr>
    <?php $n = 0; while ($c = sql_fetch_array($r)) { $n++; ?>
    <tr><td><?php echo substr($c['paid_at'] ?: $c['created_at'], 0, 16); ?></td><td><?php echo $c['kind'] === 'auto' ? '자동충전' : '충전'; ?><?php echo $c['test'] ? ' <span class="lt-badge orange">테스트</span>' : ''; ?></td>
      <td><b><?php echo number_format($c['amount']); ?>원</b></td><td><?php echo lt_h($c['card']); ?></td>
      <td><?php echo $c['status'] === 'paid' ? '<span class="lt-badge green">완료</span>' : '<span class="lt-badge orange">실패</span> <span class="lt-muted">'.lt_h($c['msg']).'</span>'; ?></td>
      <td><?php if ($c['status'] === 'paid') { if (isset($reqs[$c['oid']])) echo $reqs[$c['oid']] === 'done' ? '<span class="lt-badge green">발행 완료</span>' : '<span class="lt-badge">신청됨</span>';
        else { ?><form method="post" class="auto"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="tax_req"><input type="hidden" name="oid" value="<?php echo lt_h($c['oid']); ?>"><button class="lt-btn xs gray">신청</button></form><?php } } ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="6" class="lt-muted">충전 내역이 없어요.</td></tr>'; ?>
  </table></div></div>

<?php } elseif ($tab === 'uses') {
    $r = sql_query("select * from lt_wallet_log where mb_id='{$m}' order by id desc limit 300");
    $kn = ['charge' => '충전', 'auto' => '자동충전', 'use' => '사용', 'refund' => '실패 환급', 'payback' => '환불', 'admin' => '관리자 조정']; ?>
  <div class="lt-card"><p class="lt-muted">최근 300건 · 알림톡 1통마다 한 줄이에요. 자세한 발송 결과는 <a href="<?php echo LT_URL; ?>/msg/log.php">발송 내역</a>에서 봐요.</p>
  <div class="lt-scroll"><table class="lt-table"><tr><th>일시</th><th>구분</th><th>내용</th><th>금액</th><th>잔액</th></tr>
    <?php $n = 0; while ($l = sql_fetch_array($r)) { $n++; ?>
    <tr><td><?php echo substr($l['created_at'], 2, 14); ?></td><td><?php echo lt_h($kn[$l['kind']] ?? $l['kind']); ?></td><td class="lt-muted"><?php echo lt_h($l['memo']); ?></td>
      <td style="color:<?php echo $l['amount'] < 0 ? '#d63c3c' : 'var(--pri-d)'; ?>;font-weight:700"><?php echo ($l['amount'] > 0 ? '+' : '').number_format($l['amount']); ?></td><td><?php echo number_format($l['balance']); ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">내역이 없어요.</td></tr>'; ?>
  </table></div></div>

<?php } elseif ($tab === 'tax') { ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="biz">
    <h2>세금계산서 정보</h2><p class="lt-muted">충전할 때 [세금계산서 받기]를 켜거나, [충전 내역]에서 신청하면 이 정보로 발행해 드려요.</p>
    <div class="lt-grid c2"><div><label>사업자등록번호</label><input type="text" name="biz_no" value="<?php echo lt_h($biz['no'] ?? ''); ?>"></div><div><label>상호</label><input type="text" name="biz_name" value="<?php echo lt_h($biz['name'] ?? ''); ?>"></div>
      <div><label>대표자</label><input type="text" name="biz_ceo" value="<?php echo lt_h($biz['ceo'] ?? ''); ?>"></div><div><label>받을 이메일</label><input type="email" name="biz_email" value="<?php echo lt_h($biz['email'] ?? ''); ?>"></div></div>
    <label>사업장 주소</label><input type="text" name="biz_addr" value="<?php echo lt_h($biz['addr'] ?? ''); ?>">
    <div class="lt-actions"><button class="lt-btn">저장</button></div></form>

<?php } elseif ($tab === 'refund') {
    $r = sql_query("select * from lt_wallet_req where mb_id='{$m}' and kind='refund' order by id desc limit 20"); ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="refund">
    <h2>남은 충전금 환불 신청</h2><p class="lt-muted">지금 잔액 <b><?php echo number_format((int)$w['balance']); ?>원</b> 안에서 신청할 수 있어요. 확인 후 영업일 3일 안에 계좌로 보내 드려요.</p>
    <div class="lt-grid c2"><div><label>환불받을 금액</label><input type="number" name="amount" value="<?php echo (int)$w['balance']; ?>" min="1" max="<?php echo (int)$w['balance']; ?>"></div>
      <div><label>은행</label><input type="text" name="bank" placeholder="예: 국민은행"></div><div><label>계좌번호</label><input type="text" name="account"></div><div><label>예금주</label><input type="text" name="holder"></div></div>
    <label>사유 (선택)</label><input type="text" name="reason">
    <div class="lt-actions"><button class="lt-btn" onclick="return confirm('환불을 신청할까요? 처리되면 그 금액만큼 잔액에서 빠져요.')">환불 신청</button></div></form>
  <div class="lt-card"><h2>신청 내역</h2><table class="lt-table"><tr><th>신청일</th><th>금액</th><th>상태</th><th>메모</th></tr>
    <?php $n = 0; while ($q = sql_fetch_array($r)) { $n++; echo '<tr><td>'.substr($q['created_at'], 0, 16).'</td><td>'.number_format($q['amount']).'원</td><td>'.($q['status'] === 'done' ? '<span class="lt-badge green">환불 완료</span>' : ($q['status'] === 'no' ? '<span class="lt-badge orange">반려</span>' : '<span class="lt-badge">접수</span>')).'</td><td class="lt-muted">'.lt_h($q['memo']).'</td></tr>'; }
    if (!$n) echo '<tr><td colspan="4" class="lt-muted">신청 내역이 없어요.</td></tr>'; ?></table></div>
<?php } ?>
</div>
<?php lt_tail();

<?php
// 메시지 보내기 — 채널·템플릿 고르기 → 변수 → 받는 사람(직접·엑셀/붙여넣기·리드) → 예상 차감 → 즉시/예약 · 카톡 미리보기
include_once(__DIR__.'/_inc.php');
$chs = lt_channels_for($MB);
$tpls = array_filter(lt_tpls_for($MB, true), function ($t) { return !$t['hidden']; });
$price = lt_wallet_exempt($MB) ? 0 : lt_msg_price();

/** 받는 사람 줄 → [['phone','name','c3','c4'...]] (쉼표·탭 구분, 엑셀에서 복사해 붙여넣어도 돼요) */
function lt_parse_rcpt($txt)
{
    $out = []; $seen = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)$txt) as $line) {
        $line = trim($line); if ($line === '') continue;
        $cols = array_map('trim', preg_split('/\t|,/', $line));
        $pi = null;
        foreach ($cols as $i => $c) if (lt_phone($c) !== '') { $pi = $i; break; }
        if ($pi === null) continue;
        $p = lt_phone($cols[$pi]); unset($cols[$pi]); $cols = array_values($cols);
        if (isset($seen[$p])) continue; $seen[$p] = 1;
        $out[] = array_merge([$p], $cols);
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $back = LT_URL.'/msg/send.php';
    $sk = lt_in('sender_key'); $t = lt_tpl_row((int)lt_in('tpl_id'));
    if (!isset($chs[$sk]) || !$t || !isset($tpls[(int)$t['id']]) || !lt_tpl_usable($t, $chs[$sk], $MB)) lt_go($back, '채널과 템플릿을 다시 골라 주세요. (내 채널 템플릿은 그 채널로만 보낼 수 있어요)', 'err');
    $txt = (string)lt_in('rcpt');
    if (!empty($_FILES['xls']['tmp_name']) && is_uploaded_file($_FILES['xls']['tmp_name'])) { // CSV 파일
        $raw = file_get_contents($_FILES['xls']['tmp_name'], false, null, 0, 2 * 1024 * 1024);
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'CP949');
        $txt .= "\n".preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    }
    $rows = lt_parse_rcpt($txt);
    if (!$rows) lt_go($back, '받는 사람 전화번호를 넣어 주세요.', 'err');
    if (count($rows) > 5000) lt_go($back, '한 번에 5,000명까지 보낼 수 있어요.', 'err');
    $vsrc = (array)($_POST['vsrc'] ?? []); $vval = (array)($_POST['vval'] ?? []);
    $sched = trim((string)lt_in('sched_at'));
    $is_sched = lt_in('when') === 'sched';
    if ($is_sched) {
        $ts = strtotime($sched);
        if (!$ts || $ts < time() + 300 || $ts > time() + 30 * 86400) lt_go($back, '예약 시간은 5분 뒤부터 30일 안으로 골라 주세요.', 'err');
    }
    if ($price > 0 && !$is_sched && lt_wallet_balance($MB) < $price * count($rows)) lt_go($back, '충전금이 모자라요. 필요 '.number_format($price * count($rows)).'원 · 잔액 '.number_format(lt_wallet_balance($MB)).'원', 'err');
    $items = [];
    foreach ($rows as $row) {
        $vars = [];
        foreach (lt_tpl_vars($t) as $i => $v) {
            $s = $vsrc[$i] ?? 'fixed';
            $vars[$v] = $s === 'name' ? ($row[1] ?? '') : (preg_match('/^c(\d+)$/', $s, $mm) ? ($row[(int)$mm[1] - 1] ?? '') : (string)($vval[$i] ?? ''));
        }
        $items[] = ['tpl' => $t, 'sender_key' => $sk, 'phone' => $row[0], 'who' => $row[1] ?? '', 'vars' => $vars];
    }
    $title = trim(lt_in('title')) ?: $t['name'].' · '.count($rows).'명';
    $gid = lt_msg_group_new($MB, 'web', $title, ['channel_name' => lt_channel_label($chs[$sk]), 'tpl_name' => $t['name'],
                                                  'status' => $is_sched ? 'sched' : 'wait', 'sched_at' => $is_sched ? date('Y-m-d H:i:00', $ts) : null]);
    lt_msg_group_log($gid, ($is_sched ? date('n/j H:i', $ts).' 예약 · ' : '').count($rows).'명 접수 (IP '.($_SERVER['REMOTE_ADDR'] ?? '').')');
    $r = lt_msg_send($MB, $gid, $items, !$is_sched);
    lt_go(LT_URL.'/msg/group.php?gid='.urlencode($gid), $is_sched ? count($rows).'명에게 '.date('n월 j일 H:i', $ts).'에 보내도록 예약했어요. (보낼 때 충전금이 빠져요)' : '보냈어요! 접수 '.$r['ok'].'건'.($r['fail'] ? ' · 실패 '.$r['fail'].'건' : ''), $r['fail'] && !$r['ok'] ? 'err' : 'ok');
}

// 재발송 · 리드에서 불러오기 → 받는 사람 칸 채우기
$prefill = '';
if (($rg = lt_in('resend')) !== '') {
    $r = sql_query("select phone, who from lt_msg where gid='".lt_esc($rg)."' and mb_id='{$M}'".(lt_in('only') === 'fail' ? " and status='fail'" : ''));
    while ($x = sql_fetch_array($r)) $prefill .= $x['phone'].($x['who'] !== '' ? ', '.$x['who'] : '')."\n";
}
if (lt_in('from_leads')) {
    $w = "mb_id='{$M}'";
    if ((int)lt_in('sid')) $w .= " and source_id='".(int)lt_in('sid')."'";
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d1'))) $w .= " and received_at>='".lt_in('d1')."'";
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d2'))) $w .= " and received_at<'".date('Y-m-d', strtotime(lt_in('d2').' +1 day'))."'";
    $r = sql_query("select phone, name from lt_lead where {$w} and phone<>'' order by id desc limit 5000");
    while ($x = sql_fetch_array($r)) $prefill .= $x['phone'].($x['name'] ? ', '.$x['name'] : '')."\n";
}
$forms = sql_query("select id, name from lt_source where mb_id='{$M}' order by name");
$tjs = [];
foreach ($tpls as $t) $tjs[$t['id']] = ['name' => $t['name'], 'content' => $t['content'], 'title' => $t['emph_type'] === 'TEXT' ? $t['title'] : '', 'sub' => $t['emph_type'] === 'TEXT' ? $t['subtitle'] : '',
    'extra' => $t['extra'], 'vars' => lt_tpl_vars($t), 'btns' => array_map(function ($b) { return $b['name'] ?? ''; }, lt_tpl_buttons($t)), 'mine' => $t['mb_id'] !== '', 'sk' => $t['sender_key']];
$cjs = []; foreach ($chs as $sk => $c) $cjs[$sk] = ['label' => $c['yellow_id'] ?: ($c['name'] ?: '리드톡'), 'grp' => (int)$c['in_group']];

lt_head('메시지 보내기', 'mdash'); lt_console_css(); ?>
<div class="lt-wrap">
  <h1 class="lt-h1">메시지 보내기</h1>
  <?php lt_console_tabs('send'); ?>
  <?php if (!$chs || !$tpls) { ?><div class="lt-alert warn">보내려면 카카오 채널과 승인된 템플릿이 있어야 해요. <a class="lt-btn xs" href="<?php echo LT_URL; ?>/kakao.php">채널·템플릿 →</a></div><?php } ?>
  <form method="post" enctype="multipart/form-data" id="sf"><?php echo lt_token_field(); ?>
  <div class="mc-row2 wide">
    <div>
      <div class="lt-card lt-form"><h2>① 채널과 템플릿</h2>
        <label>보낼 채널</label><select name="sender_key" id="sk"><?php foreach ($chs as $sk => $c) echo '<option value="'.lt_h($sk).'">'.lt_h(lt_channel_label($c)).'</option>'; ?></select>
        <label>템플릿 <span class="hint">· 승인된 것만</span></label><select name="tpl_id" id="tp"><option value="">선택해 주세요</option><?php foreach ($tpls as $t) echo '<option value="'.(int)$t['id'].'">'.lt_h($t['name']).($t['mb_id'] === '' ? ' (리드톡 공용)' : '').'</option>'; ?></select>
        <p class="lt-alert warn" id="tpWarn" style="display:none;margin-top:8px">이 템플릿은 고른 채널에서 쓸 수 없어요. 내 채널 템플릿은 만든 채널로만 보낼 수 있어요.</p>
        <div id="vbox"></div>
      </div>
      <div class="lt-card lt-form"><h2>② 받는 사람</h2>
        <label>직접 입력 · 엑셀에서 복사해 붙여넣기 <span class="hint">· 한 줄에 한 명 "전화번호, 이름, 칸3, 칸4…"</span></label>
        <textarea name="rcpt" id="rc" rows="8" placeholder="010-1234-5678, 홍길동&#10;010-2222-3333, 김철수"><?php echo lt_h($prefill); ?></textarea>
        <div class="lt-row" style="justify-content:flex-start;gap:12px;margin-top:6px"><span class="lt-muted" id="rcN">0명</span><span class="lt-muted">같은 번호는 한 번만 보내요</span></div>
        <label>CSV 파일 올리기 <span class="hint">· 엑셀에서 [다른 이름으로 저장 → CSV]</span></label><input type="file" name="xls" accept=".csv,.txt">
        <details style="margin-top:10px"><summary><b>리드에서 불러오기</b></summary>
          <div class="mc-filter" style="margin-top:8px"><div><label>양식</label><select id="lsid"><option value="0">전체</option><?php while ($f = sql_fetch_array($forms)) echo '<option value="'.(int)$f['id'].'">'.lt_h($f['name']).'</option>'; ?></select></div>
            <div><label>시작일</label><input type="date" id="ld1" value="<?php echo date('Y-m-d', strtotime('-7 day')); ?>"></div><div><label>종료일</label><input type="date" id="ld2" value="<?php echo date('Y-m-d'); ?>"></div>
            <button type="button" class="lt-btn gray" onclick="location.href='?from_leads=1&sid='+lsid.value+'&d1='+ld1.value+'&d2='+ld2.value">불러오기</button></div></details>
      </div>
      <div class="lt-card lt-form"><h2>③ 보내기</h2>
        <label>발송 이름 <span class="hint">· 발송 내역에서 찾기 쉽게 (선택)</span></label><input type="text" name="title" maxlength="100">
        <style>.mc-seg{display:inline-flex;border:1px solid var(--line);border-radius:10px;overflow:hidden;margin:10px 0}.mc-seg label{margin:0;padding:9px 18px;cursor:pointer;font-weight:700}.mc-seg input{display:none}.mc-seg label:has(input:checked){background:var(--pri);color:#fff}</style>
        <div class="mc-seg"><label><input type="radio" name="when" value="now" checked onchange="sa.style.display='none'">바로 보내기</label><label><input type="radio" name="when" value="sched" onchange="sa.style.display=''">예약 보내기</label></div>
        <div id="sa" style="display:none"><input type="datetime-local" name="sched_at" value="<?php echo date('Y-m-d\TH:i', strtotime('+1 hour')); ?>"></div>
        <div class="lt-card" style="background:var(--pri-l);border-color:var(--pri);margin:12px 0 0">예상 차감 <b id="cost">0원</b> <span class="lt-muted">· 1통 <?php echo number_format($price ?: lt_msg_price()); ?>원<?php echo $price ? '' : ' (최고관리자 차감 없음)'; ?> · 잔액 <?php echo number_format(lt_wallet_balance($MB)); ?>원 · 실패하면 돌려드려요</span></div>
        <div class="lt-actions"><button class="lt-btn" onclick="return confirm(rcN.textContent+'에게 보낼까요?')">보내기</button></div>
      </div>
    </div>
    <div><div class="lt-card" style="position:sticky;top:80px"><h2>미리보기</h2>
      <div class="mc-bubble"><div class="who" id="pvCh">채널</div><div class="bx"><div class="bh">알림톡 도착</div><div class="bb"><div class="bt" id="pvT" style="display:none"></div><span id="pvB" class="lt-muted">템플릿을 고르면 여기에 보여요.</span></div><div id="pvBtn"></div></div></div>
      <p class="lt-muted" style="margin-top:8px">첫 번째 받는 사람 기준이에요.</p></div></div>
  </div>
  </form>
</div>
<script>
var T=<?php echo json_encode($tjs, JSON_UNESCAPED_UNICODE); ?>, C=<?php echo json_encode($cjs, JSON_UNESCAPED_UNICODE); ?>, PRICE=<?php echo (int)$price; ?>;
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function rows(){var o=[],seen={};rc.value.split(/\n/).forEach(function(l){var c=l.split(/\t|,/).map(function(x){return x.trim()}),pi=-1;c.forEach(function(x,i){if(pi<0&&x.replace(/[^0-9]/g,'').match(/^01\d{8,9}$/))pi=i});if(pi<0)return;var p=c.splice(pi,1)[0].replace(/[^0-9]/g,'');if(seen[p])return;seen[p]=1;o.push([p].concat(c))});return o}
function vbuild(){var t=T[tp.value],h='';if(t&&t.vars.length){h='<h3>템플릿 칸에 넣을 내용</h3>';t.vars.forEach(function(v,i){h+='<label>#{'+esc(v)+'}</label><div class="lt-row" style="gap:6px"><select name="vsrc['+i+']" data-native style="max-width:170px" onchange="this.nextElementSibling.style.display=this.value==\'fixed\'?\'\':\'none\';pv()"><option value="fixed">직접 입력</option><option value="name"'+(/이름|성함|고객/.test(v)?' selected':'')+'>받는 사람 이름</option><option value="c3">칸3</option><option value="c4">칸4</option><option value="c5">칸5</option></select><input type="text" name="vval['+i+']" oninput="pv()" style="'+(/이름|성함|고객/.test(v)?'display:none':'')+'"></div>'})}vbox.innerHTML=h;pv()}
function pv(){var t=T[tp.value],r=rows(),f=r[0]||[];rcN.textContent=r.length+'명';cost.textContent=(r.length*PRICE).toLocaleString()+'원';
 var c=C[sk.value];pvCh.textContent=c?c.label:'';tpWarn.style.display=(t&&t.mine&&t.sk!==sk.value)||(t&&!t.mine&&c&&!c.grp)?'':'none';
 if(!t){pvB.innerHTML='<span class="lt-muted">템플릿을 고르면 여기에 보여요.</span>';pvT.style.display='none';pvBtn.innerHTML='';return}
 var val={};t.vars.forEach(function(v,i){var s=document.querySelector('[name="vsrc['+i+']"]'),x=document.querySelector('[name="vval['+i+']"]');s=s?s.value:'fixed';val[v]=s==='fixed'?(x?x.value:''):s==='name'?(f[1]||''):(f[+s.slice(1)-1]||'')});
 var rep=function(s){return esc(s||'').replace(/#\{([^}]+)\}/g,function(m,k){return val[k]?'<b>'+esc(val[k])+'</b>':'<span style="color:#d63c3c">'+m+'</span>'})};
 pvT.style.display=t.title?'':'none';pvT.innerHTML=rep(t.title)+(t.sub?'<div style="font-size:12px;font-weight:400;color:#666">'+rep(t.sub)+'</div>':'');
 pvB.innerHTML=rep(t.content)+(t.extra?'\n\n<span style="color:#666">'+rep(t.extra)+'</span>':'');pvBtn.innerHTML=t.btns.map(function(b){return'<span class="bn">'+esc(b)+'</span>'}).join('')}
tp.addEventListener('change',vbuild);sk.addEventListener('change',pv);rc.addEventListener('input',pv);vbuild();
</script>
<?php lt_tail();

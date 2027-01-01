<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$plan = lt_member_plan($lm);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $lid = (int)lt_in('lid');
    $lead = sql_fetch("select * from lt_lead where id='{$lid}' and mb_id='{$mb}'");
    if (!$lead) lt_go(LT_URL.'/leads.php', '리드를 찾을 수 없어요.', 'err');
    if (lt_in('act') === 'resend') {
        $r = lt_process_lead($lid, true);
        lt_go($_SERVER['HTTP_REFERER'] ?? LT_URL.'/leads.php', $r['ok'] ? '알림톡을 다시 보냈어요.' : '보내지 못했어요: '.$r['msg'], $r['ok'] ? 'ok' : 'err');
    }
    if (lt_in('act') === 'memo') {
        sql_query("update lt_lead set memo='".lt_esc(mb_substr(lt_in('memo'), 0, 500))."' where id='{$lid}'");
        lt_go($_SERVER['HTTP_REFERER'] ?? LT_URL.'/leads.php', '메모를 저장했어요.');
    }
}

$sid = (int)lt_in('sid');
$st = lt_in('st');
$q = trim(lt_in('q'));
$d1 = lt_in('d1'); $d2 = lt_in('d2');
$pf = lt_in('pf'); $pfl = meta_platform_list(); if (!isset($pfl[$pf]) && $pf !== 'daangn') $pf = '';
$where = "l.mb_id='{$mb}'";
if ($pf === 'daangn') $where .= " and l.source_id in (select id from lt_source where mb_id='{$mb}' and type='daangn')"; // 당근 리드 전체
elseif ($pf) $where .= " and l.platform in ('".implode("','", array_map('lt_esc', $pfl[$pf][1]))."')"; // 노출 위치
if ($sid) $where .= " and l.source_id='{$sid}'";
if ($st === 'fail') $where .= " and l.send_status in ('fail','partial')";
elseif ($st) $where .= " and l.send_status='".lt_esc($st)."'";
if ($q !== '') { $e = lt_esc($q); $where .= " and (l.name like '%{$e}%' or l.phone like '%".lt_esc(preg_replace('/[^0-9]/', '', $q) ?: $q)."%' or l.answers like '%{$e}%' or l.assigned like '%{$e}%')"; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1)) $where .= " and l.received_at >= '{$d1} 00:00:00'";
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2)) $where .= " and l.received_at <= '{$d2} 23:59:59'";

/* 엑셀(.xlsx) 받기 — 카톡·드라이브로 바로 보낼 수 있어요 */
if (lt_in('excel')) {
    if (!$plan || !$plan['excel']) lt_go(LT_URL.'/leads.php', '엑셀 받기는 프로 요금제부터 쓸 수 있어요.', 'err');
    include_once(LT_PATH.'/lib/xlsx.lib.php');
    $xr = [['받은시간', '매체', '유입 경로', '폼', '캠페인', '광고 세트', '고객명', '전화번호', '질문·답변', '배정 담당자', '알림톡', '메모', '상담 결과']];
    $r = sql_query("select l.*, s.name sname, s.type stype from lt_lead l left join lt_source s on s.id=l.source_id where {$where} order by l.id desc limit 20000");
    while ($row = sql_fetch_array($r)) {
        $qa = [];
        foreach ((array)json_decode($row['answers'], true) as $a) $qa[] = $a['label'].': '.$a['value'];
        $xr[] = [$row['received_at'], $row['stype'] === 'meta' ? '메타' : '당근', meta_platform_label($row['platform'] ?? '', false), $row['sname'], $row['campaign_name'] ?? '', $row['adset_name'] ?? '', $row['name'], lt_phone_fmt($row['phone']),
            implode("\n", $qa), $row['assigned'], lt_status_label($row['send_status'])[0], $row['memo'], !empty($row['fb_result']) ? $row['fb_result'].'번 '.(lt_fb_options()[(int)$row['fb_result']][0] ?? '') : ''];
    }
    lt_xlsx_send('리드목록_'.date('Ymd_His').'.xlsx', $xr, '리드 목록', [17, 7, 11, 24, 22, 22, 10, 15, 50, 12, 9, 20, 16]);
}

$page = max(1, (int)lt_in('page'));
$rows = 30;
$total = (int)sql_fetch("select count(*) c from lt_lead l where {$where}")['c'];
$pages = max(1, (int)ceil($total / $rows));
$r = sql_query("select l.*, s.name sname, s.type stype from lt_lead l left join lt_source s on s.id=l.source_id
                where {$where} order by l.id desc limit ".(($page - 1) * $rows).", {$rows}");
$srcs = sql_query("select id, name, type from lt_source where mb_id='{$mb}' order by name");
/* 📊 양식별 현황: 오늘 · 고른 기간(없으면 누적) — 리드가 없는 양식은 빼요 */
$dw = '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1)) $dw .= " and received_at >= '{$d1} 00:00:00'";
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2)) $dw .= " and received_at <= '{$d2} 23:59:59'";
$plabel = $dw === '' ? '누적' : (($d1 ?: '처음').' ~ '.($d2 ?: '오늘'));
$today0 = date('Y-m-d 00:00:00');
$fst = [];
$fr = sql_query("select l.source_id, s.name, s.type, count(*) c, max(l.received_at) last_at from lt_lead l left join lt_source s on s.id=l.source_id
                 where l.mb_id='{$mb}'".str_replace('received_at', 'l.received_at', $dw)." group by l.source_id order by c desc");
while ($x = sql_fetch_array($fr)) $fst[(int)$x['source_id']] = $x + ['today' => 0];
$tr = sql_query("select source_id, count(*) c from lt_lead where mb_id='{$mb}' and received_at >= '{$today0}' group by source_id");
$tsum = 0;
while ($x = sql_fetch_array($tr)) { $tsum += (int)$x['c']; if (isset($fst[(int)$x['source_id']])) $fst[(int)$x['source_id']]['today'] = (int)$x['c']; }
$psum = array_sum(array_map(function ($x) { return (int)$x['c']; }, $fst));
$qs = function ($extra = []) { return '?'.http_build_query(array_merge(['sid' => lt_in('sid'), 'st' => lt_in('st'), 'q' => lt_in('q'), 'd1' => lt_in('d1'), 'd2' => lt_in('d2'), 'pf' => $pf], $extra)); };

lt_head('리드 목록', 'leads');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">리드 목록</h1>
  <p class="lt-desc">메타·당근 리드폼에 고객이 남긴 답변이 그대로 쌓여요. 총 <?php echo number_format($total); ?>건</p>

  <form class="lt-card lt-form" method="get" style="padding:14px 16px">
    <div class="lt-row">
      <select name="sid"><option value="">모든 폼</option>
        <?php while ($s = sql_fetch_array($srcs)) { ?><option value="<?php echo (int)$s['id']; ?>" <?php echo $sid === (int)$s['id'] ? 'selected' : ''; ?>><?php echo ($s['type'] === 'meta' ? '[메타] ' : '[당근] ').lt_h($s['name']); ?></option><?php } ?>
      </select>
      <select name="st"><option value="">알림톡 전체</option>
        <?php foreach (['sent' => '발송', 'fail' => '실패', 'off' => '꺼짐', 'limit' => '한도 초과', 'expired' => '기간 만료', 'import' => '가져옴'] as $k => $v) { ?>
          <option value="<?php echo $k; ?>" <?php echo $st === $k ? 'selected' : ''; ?>><?php echo $v; ?></option><?php } ?>
      </select>
      <select name="pf"><option value="">노출 위치 전체</option>
        <option value="daangn"<?php echo meta_platform_icon_attr('daangn').($pf === 'daangn' ? ' selected' : ''); ?>>당근</option>
        <?php foreach ($pfl as $k => $v) { ?><option value="<?php echo $k; ?>"<?php echo meta_platform_icon_attr($k).($pf === $k ? ' selected' : ''); ?>><?php echo $v[0]; ?></option><?php } ?>
      </select>
      <input type="text" name="q" value="<?php echo lt_h($q); ?>" placeholder="이름·전화·답변 검색">
      <input type="date" name="d1" value="<?php echo lt_h($d1); ?>" class="lt-input"><input type="date" name="d2" value="<?php echo lt_h($d2); ?>" class="lt-input">
      <button class="lt-btn sm auto">찾기</button>
      <a class="lt-btn sm line auto" href="<?php echo $qs(['excel' => 1]); ?>">엑셀 받기</a>
    </div>
  </form>

  <?php if ($fst) { ?>
  <div class="lt-card" style="padding:14px 16px">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:10px"><b>📊 양식별 현황 <span class="lt-muted" style="font-weight:400">· <?php echo lt_h($plabel); ?></span></b>
      <span class="lt-muted">오늘 <b style="color:var(--pri-d)"><?php echo number_format($tsum); ?></b>건 · <?php echo lt_h($plabel); ?> <b><?php echo number_format($psum); ?></b>건</span></div>
    <div class="lt-fst">
      <?php foreach ($fst as $fid => $x) { ?>
      <a class="lt-fst-i<?php echo $sid === $fid ? ' on' : ''; ?>" href="<?php echo $qs(['sid' => $sid === $fid ? '' : $fid, 'page' => 1]); ?>">
        <span class="lt-badge <?php echo $x['type'] === 'meta' ? 'blue' : 'orange'; ?>"><?php echo $x['type'] === 'meta' ? '메타' : '당근'; ?></span>
        <div class="nm"><?php echo lt_h($x['name'] ?: '(지운 양식)'); ?></div>
        <div class="nums"><span>오늘 <b><?php echo number_format($x['today']); ?></b></span><span><?php echo $dw === '' ? '누적' : '기간'; ?> <b><?php echo number_format($x['c']); ?></b></span></div>
        <div class="lt-muted" style="font-size:12px">마지막 <?php echo substr($x['last_at'], 5, 11); ?></div>
      </a>
      <?php } ?>
    </div>
  </div>
  <style>
  .lt-fst{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px}
  .lt-fst-i{display:block;padding:12px;border:1px solid var(--line,#e5e7eb);border-radius:12px;text-decoration:none;color:inherit;background:#fff}
  .lt-fst-i:hover{border-color:var(--pri,#10B981)}
  .lt-fst-i.on{border-color:var(--pri,#10B981);background:#ecfdf5}
  .lt-fst-i .nm{font-weight:700;margin:6px 0 4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .lt-fst-i .nums{display:flex;gap:12px;font-size:14px}
  .lt-fst-i .nums b{font-size:18px;color:var(--pri-d,#047857)}
  </style>
  <?php } ?>

  <div class="lt-card">
    <div class="lt-scroll"><table class="lt-table">
      <tr><th>받은 시간</th><th>폼</th><th>고객</th><th>질문·답변</th><th>배정</th><th>알림톡</th></tr>
      <?php $n = 0; while ($row = sql_fetch_array($r)) { $n++; $ans = (array)json_decode($row['answers'], true); ?>
      <tr>
        <td style="white-space:nowrap"><?php echo substr($row['received_at'], 0, 16); ?>
          <?php if ($row['lead_time'] && substr($row['lead_time'], 0, 16) !== substr($row['received_at'], 0, 16)) echo '<div class="lt-muted">접수 '.substr($row['lead_time'], 5, 11).'</div>'; ?></td>
        <td><span class="lt-badge <?php echo $row['stype'] === 'meta' ? 'blue' : 'orange'; ?>"><?php echo $row['stype'] === 'meta' ? '메타' : '당근'; ?></span>
          <?php echo ' '.meta_platform_badge($row['platform'] ?? ''); ?>
          <div><?php echo lt_h($row['sname']); ?></div>
          <?php if (!empty($row['campaign_name']) || !empty($row['adset_name'])) echo '<div class="lt-muted">'.lt_h(trim($row['campaign_name'].' · '.$row['adset_name'], ' ·')).'</div>'; ?></td>
        <td style="white-space:nowrap"><b><?php echo lt_h($row['name'] ?: '-'); ?></b>
          <div><a href="tel:<?php echo lt_h($row['phone']); ?>"><?php echo lt_phone_fmt($row['phone']); ?></a></div></td>
        <td><ul class="lt-qa">
          <?php foreach ($ans as $a) { if (trim((string)$a['value']) === '' || lt_skip_field($a['label'])) continue;
            if (lt_is_name_field($a['key'], $a['label'], $a['type'] ?? '') || lt_is_phone_field($a['key'], $a['label'], $a['type'] ?? '')) continue; ?>
            <li><b><?php echo lt_h($a['label']); ?></b> <?php echo lt_h($a['value']); ?></li>
          <?php } ?></ul>
          <form method="post" class="lt-row" style="margin-top:6px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="memo"><input type="hidden" name="lid" value="<?php echo (int)$row['id']; ?>">
            <input class="lt-input" type="text" name="memo" value="<?php echo lt_h($row['memo']); ?>" placeholder="메모 (상담 결과 등)" style="padding:6px 10px;font-size:13.5px">
            <button class="lt-btn xs gray auto">저장</button></form></td>
        <td><?php echo lt_h($row['assigned']); ?><?php if (!empty($row['fb_result'])) { $fo = lt_fb_options()[(int)$row['fb_result']] ?? null; if ($fo) echo '<br><span class="lt-badge '.($fo[1] === 'yes' ? 'green' : 'orange').'" title="'.lt_h(substr((string)$row['fb_at'], 0, 16)).'">'.(int)$row['fb_result'].'번 '.lt_h($fo[0]).'</span>'; } elseif (!empty($row['fb_token'])) echo '<br><span class="lt-muted" style="font-size:12px">결과 기다리는 중</span>'; ?></td>
        <td style="white-space:nowrap"><?php echo lt_badge($row['send_status']); ?>
          <?php if ($row['send_msg']) echo '<div class="lt-muted" style="max-width:200px;white-space:normal">'.lt_h($row['send_msg']).'</div>'; ?>
          <form method="post" style="margin-top:4px" data-confirm-submit="이 리드 알림톡을 다시 보낼까요? (담당자 순번도 다음 차례로 넘어가요)"><?php echo lt_token_field(); ?>
            <input type="hidden" name="act" value="resend"><input type="hidden" name="lid" value="<?php echo (int)$row['id']; ?>"><button class="lt-btn xs line">다시 보내기</button></form></td>
      </tr>
      <?php } if (!$n) echo '<tr><td colspan="6" class="lt-muted">조건에 맞는 리드가 없어요.</td></tr>'; ?>
    </table></div>
    <?php if ($pages > 1) { ?><div class="lt-pager">
      <?php for ($p = max(1, $page - 5); $p <= min($pages, $page + 5); $p++) echo $p === $page ? '<b>'.$p.'</b>' : '<a href="'.$qs(['page' => $p]).'">'.$p.'</a>'; ?>
    </div><?php } ?>
  </div>
</div>
<?php lt_tail();

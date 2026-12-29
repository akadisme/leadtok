<?php
// 발송 통계 — 기간 KPI · 일별 · 시간대별 · 요일별 · 일별 비용 · 템플릿 TOP5 · 실패 사유 · 전반/후반 비교 · 이상 감지 · 한 줄 요약 · 엑셀(CSV)
include_once(__DIR__.'/_inc.php');
$d2 = preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d2')) ? lt_in('d2') : date('Y-m-d');
$d1 = preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d1')) ? lt_in('d1') : date('Y-m-d', strtotime($d2.' -29 day'));
$min = date('Y-m-d', strtotime('-3 month')); if ($d1 < $min) $d1 = $min; if ($d1 > $d2) $d1 = $d2;
$end = date('Y-m-d', strtotime($d2.' +1 day'));
$w = "mb_id='{$M}' and created_at>='{$d1}' and created_at<'{$end}'";
$wm = "m.mb_id='{$M}' and m.created_at>='{$d1}' and m.created_at<'{$end}'";
$days = [];
for ($t = strtotime($d1); $t <= strtotime($d2); $t += 86400) $days[date('Y-m-d', $t)] = ['c' => 0, 'ok' => 0, 'fail' => 0, 'cost' => 0];
$r = sql_query("select date(created_at) d, count(*) c, sum(status='ok') ok, sum(status='fail') fail, sum(cost) cost from lt_msg where {$w} group by d");
while ($x = sql_fetch_array($r)) if (isset($days[$x['d']])) $days[$x['d']] = ['c' => (int)$x['c'], 'ok' => (int)$x['ok'], 'fail' => (int)$x['fail'], 'cost' => (int)$x['cost']];

if (lt_in('csv')) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="leadtok_stats_'.$d1.'_'.$d2.'.csv"');
    echo "\xEF\xBB\xBF날짜,전체,성공,실패,성공률(%),차감금액(원)\n";
    foreach ($days as $d => $v) echo $d.','.$v['c'].','.$v['ok'].','.$v['fail'].','.($v['ok'] + $v['fail'] ? round($v['ok'] / ($v['ok'] + $v['fail']) * 100, 1) : 0).','.$v['cost']."\n";
    exit;
}
$tot = ['c' => 0, 'ok' => 0, 'fail' => 0, 'cost' => 0];
foreach ($days as $v) foreach ($tot as $k => $_) $tot[$k] += $v[$k];
$rate = $tot['ok'] + $tot['fail'] ? round($tot['ok'] / ($tot['ok'] + $tot['fail']) * 100, 1) : 0;
$nd = count($days);
$hv = array_fill(0, 24, 0); $r = sql_query("select hour(created_at) h, count(*) c from lt_msg where {$w} group by h"); while ($x = sql_fetch_array($r)) $hv[(int)$x['h']] = (int)$x['c'];
$wk = ['일', '월', '화', '수', '목', '금', '토']; $wv = array_fill(0, 7, 0);
$r = sql_query("select dayofweek(created_at)-1 d, count(*) c from lt_msg where {$w} group by d"); while ($x = sql_fetch_array($r)) $wv[(int)$x['d']] = (int)$x['c'];
$top = sql_query("select g.tpl_name n, count(*) c, sum(m.status='ok') ok from lt_msg m join lt_msg_group g on g.gid=m.gid where {$wm} group by g.tpl_name order by c desc limit 5");
$fr = sql_query("select alt_msg, count(*) c from lt_msg where {$w} and status='fail' group by alt_msg order by c desc limit 5");
$bysrc = sql_query("select g.src, count(*) c from lt_msg m join lt_msg_group g on g.gid=m.gid where {$wm} group by g.src order by c desc");
// 전반/후반
$keys = array_keys($days); $half = (int)floor($nd / 2);
$sum = function ($ks) use ($days) { $o = ['c' => 0, 'ok' => 0, 'fail' => 0, 'cost' => 0]; foreach ($ks as $k) foreach ($o as $f => $_) $o[$f] += $days[$k][$f]; return $o; };
$h1 = $sum(array_slice($keys, 0, $half)); $h2 = $sum(array_slice($keys, $half));
$chg = function ($a, $b) { return $a ? round(($b - $a) / $a * 100) : ($b ? 100 : 0); };
// 이상 감지: 하루 발송이 평균의 2.5배 이상이거나, 실패율이 평균보다 크게 높은 날
$avg = $nd ? $tot['c'] / $nd : 0; $avg_txt = $avg < 10 ? number_format($avg, 1) : number_format(round($avg)); $frate = $tot['c'] ? $tot['fail'] / $tot['c'] : 0; $odd = [];
foreach ($days as $d => $v) {
    if ($v['c'] >= 10 && $avg > 0 && $v['c'] >= $avg * 2.5) $odd[] = date('n/j', strtotime($d)).' 발송이 평소의 '.round($v['c'] / $avg, 1).'배('.number_format($v['c']).'건)';
    if ($v['c'] >= 10 && $v['fail'] / $v['c'] >= max(0.2, $frate * 2)) $odd[] = date('n/j', strtotime($d)).' 실패율 '.round($v['fail'] / $v['c'] * 100).'% (평소 '.round($frate * 100).'%)';
}
$busy_h = array_search(max($hv), $hv); $busy_w = array_search(max($wv), $wv);
$summary = $tot['c'] ? $nd.'일 동안 '.number_format($tot['c']).'건을 보내 '.$rate.'%가 성공했고 '.number_format($tot['cost']).'원을 썼어요. 하루 평균 '.number_format(round($avg)).'건이고, '.$wk[$busy_w].'요일 '.$busy_h.'시대에 가장 많이 보냈어요. 후반은 전반보다 발송이 '.($chg($h1['c'], $h2['c']) >= 0 ? $chg($h1['c'], $h2['c']).'% 늘었어요.' : abs($chg($h1['c'], $h2['c'])).'% 줄었어요.') : '이 기간에 보낸 알림톡이 없어요.';

lt_head('발송 통계', 'mdash'); lt_console_css(); ?>
<div class="lt-wrap">
  <h1 class="lt-h1">발송 통계</h1>
  <?php lt_console_tabs('stats'); ?>
  <form class="mc-filter lt-card lt-form" method="get">
    <div><label>시작일</label><input type="date" name="d1" value="<?php echo $d1; ?>" min="<?php echo $min; ?>"></div>
    <div><label>종료일</label><input type="date" name="d2" value="<?php echo $d2; ?>"></div>
    <button class="lt-btn">보기</button>
    <?php foreach ([7 => '7일', 30 => '30일', 90 => '90일'] as $n => $l) echo '<a class="lt-btn xs gray" href="?d1='.date('Y-m-d', strtotime('-'.($n - 1).' day')).'&d2='.date('Y-m-d').'">'.$l.'</a>'; ?>
    <a class="lt-btn xs gray" href="?d1=<?php echo $d1; ?>&d2=<?php echo $d2; ?>&csv=1">⬇ 엑셀(CSV)</a>
  </form>
  <div class="lt-card" style="background:var(--pri-l);border-color:var(--pri)">💡 <?php echo lt_h($summary); ?></div>
  <div class="mc-kpi">
    <div class="lt-stat"><b><?php echo number_format($tot['c']); ?></b><span>전체 발송</span><small>하루 평균 <?php echo $avg_txt; ?>건</small></div>
    <div class="lt-stat"><b><?php echo $rate; ?>%</b><span>성공률</span><small>성공 <?php echo number_format($tot['ok']); ?></small></div>
    <div class="lt-stat"><b style="color:#d63c3c"><?php echo number_format($tot['fail']); ?></b><span>실패</span><small>차감 안 됨</small></div>
    <div class="lt-stat"><b><?php echo number_format($tot['cost']); ?>원</b><span>차감 금액</span><small>1통 <?php echo number_format(lt_msg_price()); ?>원</small></div>
  </div>
  <?php if ($odd) { ?><div class="lt-alert warn">🔎 <b>눈에 띄는 날</b> · <?php echo lt_h(implode(' · ', array_slice($odd, 0, 5))); ?></div><?php } ?>
  <div class="lt-card"><h2>일별 발송</h2><?php echo lt_bars(array_map(function ($d) { return date('n/j', strtotime($d)); }, $keys), array_column($days, 'c')); ?></div>
  <div class="mc-row2">
    <div class="lt-card"><h2>시간대별</h2><?php echo lt_bars(array_map(function ($h) { return $h.'시'; }, range(0, 23)), $hv); ?></div>
    <div class="lt-card"><h2>요일별</h2><?php echo lt_bars($wk, $wv); ?></div>
  </div>
  <div class="lt-card"><h2>일별 비용</h2><?php echo lt_bars(array_map(function ($d) { return date('n/j', strtotime($d)); }, $keys), array_column($days, 'cost'), '원', 110); ?></div>
  <div class="mc-row2">
    <div class="lt-card"><h2>많이 쓴 템플릿 TOP 5</h2><ul class="mc-list"><?php $n = 0; while ($x = sql_fetch_array($top)) { $n++; echo '<li><span>'.$n.'. '.lt_h($x['n'] ?: '-').'</span><b>'.number_format($x['c']).'건 <span class="lt-muted">· 성공 '.($x['c'] ? round($x['ok'] / $x['c'] * 100) : 0).'%</span></b></li>'; } if (!$n) echo '<li class="lt-muted">없어요</li>'; ?></ul></div>
    <div class="lt-card"><h2>실패 사유 TOP 5</h2><ul class="mc-list"><?php $n = 0; while ($x = sql_fetch_array($fr)) { $n++; echo '<li><span>'.lt_h($x['alt_msg'] ?: '알 수 없음').'</span><b>'.number_format($x['c']).'건</b></li>'; } if (!$n) echo '<li class="lt-muted">실패가 없어요 👍</li>'; ?></ul></div>
  </div>
  <div class="mc-row2">
    <div class="lt-card"><h2>기간 요약 · 전반 vs 후반</h2><table class="lt-table"><tr><th></th><th>전반</th><th>후반</th><th>변화</th></tr>
      <?php foreach (['c' => '발송', 'ok' => '성공', 'fail' => '실패', 'cost' => '금액(원)'] as $k => $l) echo '<tr><td>'.$l.'</td><td>'.number_format($h1[$k]).'</td><td>'.number_format($h2[$k]).'</td><td>'.($chg($h1[$k], $h2[$k]) > 0 ? '▲ ' : ($chg($h1[$k], $h2[$k]) < 0 ? '▼ ' : '')).abs($chg($h1[$k], $h2[$k])).'%</td></tr>'; ?></table></div>
    <div class="lt-card"><h2>종류별</h2><ul class="mc-list"><?php $n = 0; while ($x = sql_fetch_array($bysrc)) { $n++; echo '<li><span>'.lt_src_label($x['src']).'</span><b>'.number_format($x['c']).'건 <span class="lt-muted">· '.($tot['c'] ? round($x['c'] / $tot['c'] * 100) : 0).'%</span></b></li>'; } if (!$n) echo '<li class="lt-muted">없어요</li>'; ?></ul></div>
  </div>
</div>
<?php lt_tail();

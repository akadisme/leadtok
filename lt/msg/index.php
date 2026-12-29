<?php
// 발송 현황 (대시보드)
include_once(__DIR__.'/_inc.php');
$today = date('Y-m-d');
$t = sql_fetch("select count(*) c, sum(status='ok') ok, sum(status='fail') fail, sum(status in ('wait','sent')) ing, sum(cost) cost from lt_msg where mb_id='{$M}' and created_at>='{$today}'");
$y = sql_fetch("select count(*) c from lt_msg where mb_id='{$M}' and created_at>='".date('Y-m-d', strtotime('-1 day'))."' and created_at<'{$today}'");
$m30 = sql_fetch("select count(*) c, sum(status='ok') ok, sum(status='fail') fail from lt_msg where mb_id='{$M}' and created_at>='".date('Y-m-d', strtotime('-29 day'))."'");
$rate = (int)$m30['ok'] + (int)$m30['fail'] > 0 ? round($m30['ok'] / ($m30['ok'] + $m30['fail']) * 100, 1) : 0;
$bal = lt_wallet_balance($MB);
// 시간대별 (오늘)
$hv = array_fill(0, 24, 0);
$r = sql_query("select hour(created_at) h, count(*) c from lt_msg where mb_id='{$M}' and created_at>='{$today}' group by h");
while ($x = sql_fetch_array($r)) $hv[(int)$x['h']] = (int)$x['c'];
// 최근 14일 추세
$dl = []; $dv = [];
for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-{$i} day")); $dl[$d] = date('n/j', strtotime($d)); $dv[$d] = 0; }
$r = sql_query("select date(created_at) d, count(*) c from lt_msg where mb_id='{$M}' and created_at>='".array_key_first($dv)."' group by d");
while ($x = sql_fetch_array($r)) if (isset($dv[$x['d']])) $dv[$x['d']] = (int)$x['c'];
// 알림 · 운영 점검
$chs = lt_channels_for($MB); $tpls = lt_tpls_for($MB);
$apr = count(array_filter($tpls, function ($x) { return $x['insp'] === 'APR'; }));
$rej = array_filter($tpls, function ($x) use ($MB) { return $x['insp'] === 'REJ' && $x['mb_id'] === $MB && !$x['hidden']; });
$bad_ch = array_filter($chs, function ($c) { return $c['status'] !== 'A'; });
$linked = (int)sql_fetch("select count(*) c from lt_source where mb_id='{$M}' and active=1 and template_id like 'wt:%'")['c'];
$exempt = lt_wallet_exempt($MB);
$checks = [
    ['카카오 채널', (bool)$chs, $chs ? count($chs).'개 연결' : '채널이 없어요', 'kakao.php?tab=ch'],
    ['승인된 템플릿', $apr > 0, $apr.'개', 'kakao.php?tab=tpl'],
    ['충전금', $exempt || $bal >= lt_msg_price() * 20, $exempt ? '차감 없음' : number_format($bal).'원', 'wallet.php'],
    ['리드 알림 연결', $linked > 0, $linked ? $linked.'개 양식' : '연결한 양식이 없어요', 'forms.php'],
];
$alerts = [];
if (!$exempt && $bal < lt_msg_price()) $alerts[] = ['err', '충전금이 없어서 알림톡이 멈췄어요.', 'wallet.php', '충전'];
elseif (!$exempt && $bal < lt_msg_price() * 50) $alerts[] = ['warn', '충전금이 얼마 안 남았어요 ('.number_format($bal).'원).', 'wallet.php', '충전'];
foreach ($rej as $x) $alerts[] = ['err', "'".$x['name']."' 템플릿이 반려됐어요.", 'kakao.php?tab=tpl&st=REJ', '확인'];
foreach ($bad_ch as $c) $alerts[] = ['warn', lt_channel_label($c).' 채널 상태를 확인해 주세요.', 'kakao.php?tab=ch', '확인'];
if ((int)$t['fail'] >= 5 && (int)$t['fail'] > (int)$t['c'] * 0.3) $alerts[] = ['warn', '오늘 실패가 많아요 ('.(int)$t['fail'].'건). 실패 사유를 확인해 보세요.', 'msg/log.php?view=msg&st=fail', '보기'];
$notice = trim((string)lt_setting('console_notice', ''));
$recent = sql_query("select * from lt_msg_group where mb_id='{$M}' order by id desc limit 5");

lt_head('발송 현황', 'mdash'); lt_console_css(); ?>
<div class="lt-wrap">
  <h1 class="lt-h1">발송 현황</h1>
  <?php lt_console_tabs('index'); ?>
  <?php foreach ($alerts as $a) echo '<div class="lt-alert '.$a[0].'">'.lt_h($a[1]).((lt_is_app() && $a[2] === 'wallet.php') ? '' : ' <a class="lt-btn xs" href="'.LT_URL.'/'.$a[2].'">'.$a[3].' →</a>').'</div>'; ?>
  <div class="mc-kpi">
    <div class="lt-stat"><b><?php echo number_format((int)$t['c']); ?></b><span>오늘 보낸 알림톡</span><small>어제 <?php echo number_format((int)$y['c']); ?>건</small></div>
    <div class="lt-stat"><b><?php echo $rate; ?>%</b><span>성공률 (최근 30일)</span><small>성공 <?php echo number_format((int)$m30['ok']); ?> · 실패 <?php echo number_format((int)$m30['fail']); ?></small></div>
    <div class="lt-stat"><b><?php echo $exempt ? '무제한' : number_format($bal).'원'; ?></b><span>충전금 잔액</span><small><?php echo $exempt ? '최고관리자' : '약 '.number_format(floor($bal / lt_msg_price())).'통'; ?></small></div>
    <div class="lt-stat"><b><?php echo number_format((int)$t['cost']); ?>원</b><span>오늘 쓴 금액</span><small>처리 중 <?php echo number_format((int)$t['ing']); ?>건</small></div>
  </div>
  <div class="mc-row2">
    <div class="lt-card"><h2>오늘 시간대별</h2><?php echo lt_bars(array_map(function ($h) { return $h.'시'; }, range(0, 23)), $hv); ?></div>
    <div class="lt-card"><h2>최근 14일 추세</h2><?php echo lt_bars(array_values($dl), array_values($dv)); ?></div>
  </div>
  <div class="mc-row2">
    <div class="lt-card"><div class="lt-row"><h2 style="margin:0">최근 발송</h2><a href="<?php echo LT_URL; ?>/msg/log.php">전체 보기 →</a></div>
      <ul class="mc-list"><?php $n = 0; while ($g = sql_fetch_array($recent)) { $n++; ?>
        <li><a href="<?php echo LT_URL; ?>/msg/group.php?gid=<?php echo urlencode($g['gid']); ?>" style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><b><?php echo lt_h($g['title'] ?: lt_src_label($g['src'])); ?></b><br><span class="lt-muted"><?php echo substr($g['created_at'], 5, 11); ?> · <?php echo lt_src_label($g['src']); ?></span></a>
          <span style="text-align:right;white-space:nowrap"><?php echo lt_msg_status_badge($g['status']); ?><br><span class="lt-muted"><?php echo (int)$g['ok']; ?>/<?php echo (int)$g['total']; ?>건</span></span></li>
      <?php } if (!$n) echo '<li class="lt-muted">아직 보낸 알림톡이 없어요.</li>'; ?></ul></div>
    <div>
      <div class="lt-card"><h2>운영 점검</h2><ul class="mc-list">
        <?php foreach ($checks as $c) echo '<li><span>'.($c[1] ? '✅' : '⚠️').' '.lt_h($c[0]).'</span><a href="'.LT_URL.'/'.$c[3].'">'.lt_h($c[2]).'</a></li>'; ?></ul></div>
      <div class="lt-card"><h2>공지</h2><p style="margin:0;white-space:pre-wrap"><?php echo $notice !== '' ? lt_h($notice) : '<span class="lt-muted">새 공지가 없어요.</span>'; ?></p>
        <p class="lt-muted" style="margin:8px 0 0">알림톡 단가 1통 <?php echo number_format(lt_msg_price()); ?>원 · 실패하면 차감하지 않아요 · 발송 내역은 3개월 보관해요</p></div>
    </div>
  </div>
</div>
<?php lt_tail();

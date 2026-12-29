<?php
// 그룹 자세히 — 요약(타임라인·비용) · 정보 · 메시지 목록(번호 가림, 본문 확인) · 이력(IP) · 실패 재발송
include_once(__DIR__.'/_inc.php');
$gid = lt_in('gid');
$g = sql_fetch("select * from lt_msg_group where gid='".lt_esc($gid)."' and mb_id='{$M}'");
if (!$g) lt_go(LT_URL.'/msg/log.php', '발송 내역을 찾지 못했어요.', 'err');
$tab = lt_in('tab', 'sum');
if (in_array($g['status'], ['sending', 'wait'], true) && $tab === 'sum') lt_msg_group_refresh($g['gid']);
$G = lt_esc($g['gid']);
$fails = sql_query("select alt_msg, count(*) c from lt_msg where gid='{$G}' and status='fail' group by alt_msg order by c desc limit 6");
$log = (array)json_decode((string)$g['log'], true);
lt_head('발송 자세히', 'mdash'); lt_console_css(); ?>
<div class="lt-wrap">
  <h1 class="lt-h1"><?php echo lt_h($g['title'] ?: '발송 자세히'); ?></h1>
  <?php lt_console_tabs('log'); ?>
  <div class="lt-row" style="margin:-4px 0 10px"><div class="lt-tabs" style="margin:0">
    <?php foreach (['sum' => '요약', 'info' => '정보', 'list' => '메시지 목록', 'hist' => '이력'] as $k => $v) echo '<a href="?gid='.urlencode($gid).'&tab='.$k.'" class="'.($tab === $k ? 'on' : '').'">'.$v.'</a>'; ?></div>
    <div class="lt-actions" style="margin:0"><?php if ((int)$g['fail'] && $g['src'] !== 'lead') { ?><a class="lt-btn xs" href="<?php echo LT_URL; ?>/msg/send.php?resend=<?php echo urlencode($gid); ?>&only=fail">실패만 다시 보내기</a><?php } ?>
      <?php if ($g['src'] !== 'lead') { ?><a class="lt-btn xs gray" href="<?php echo LT_URL; ?>/msg/send.php?resend=<?php echo urlencode($gid); ?>">전체 다시 보내기</a><?php } ?></div></div>

<?php if ($tab === 'sum') { $rate = (int)$g['ok'] + (int)$g['fail'] ? round($g['ok'] / ($g['ok'] + $g['fail']) * 100, 1) : 0; ?>
  <div class="mc-kpi">
    <div class="lt-stat"><b><?php echo number_format($g['total']); ?></b><span>전체</span><small><?php echo lt_msg_status_badge($g['status']); ?></small></div>
    <div class="lt-stat"><b><?php echo number_format($g['ok']); ?></b><span>성공</span><small>성공률 <?php echo $rate; ?>%</small></div>
    <div class="lt-stat"><b style="color:#d63c3c"><?php echo number_format($g['fail']); ?></b><span>실패</span><small>처리 중 <?php echo number_format($g['wait']); ?></small></div>
    <div class="lt-stat"><b><?php echo number_format($g['cost']); ?>원</b><span>차감 금액</span><small>실패 <?php echo number_format($g['fail']); ?>건은 돌려드렸어요</small></div>
  </div>
  <div class="mc-row2">
    <div class="lt-card"><h2>진행</h2><ul class="mc-tl">
      <li><b>접수</b> <span class="lt-muted"><?php echo $g['created_at']; ?></span></li>
      <?php if ($g['sched_at']) echo '<li><b>예약</b> <span class="lt-muted">'.$g['sched_at'].'</span></li>'; ?>
      <?php if ($g['sent_at']) echo '<li><b>발송 요청</b> <span class="lt-muted">'.$g['sent_at'].'</span></li>'; ?>
      <?php if ($g['done_at']) echo '<li><b>완료</b> <span class="lt-muted">'.$g['done_at'].'</span></li>'; elseif ($g['status'] === 'cancel') echo '<li><b>예약 취소</b></li>'; else echo '<li class="lt-muted">결과를 기다리는 중…</li>'; ?></ul></div>
    <div class="lt-card"><h2>실패 사유</h2><ul class="mc-list"><?php $n = 0; while ($f = sql_fetch_array($fails)) { $n++; echo '<li><span>'.lt_h($f['alt_msg'] ?: '알 수 없음').'</span><b>'.number_format($f['c']).'건</b></li>'; } if (!$n) echo '<li class="lt-muted">실패가 없어요 👍</li>'; ?></ul></div>
  </div>
<?php } elseif ($tab === 'info') { ?>
  <div class="lt-card"><ul class="mc-list">
    <li><span>그룹 아이디</span><code><?php echo lt_h($g['gid']); ?></code></li>
    <li><span>종류</span><b><?php echo lt_src_label($g['src']); ?></b></li>
    <li><span>채널</span><b><?php echo lt_h($g['channel_name'] ?: '-'); ?></b></li>
    <li><span>템플릿</span><b><?php echo lt_h($g['tpl_name'] ?: '-'); ?></b></li>
    <li><span>단가</span><b><?php echo number_format(lt_msg_price()); ?>원 / 통</b></li>
    <li><span>요청 IP</span><b><?php echo lt_h($g['req_ip'] ?: '-'); ?></b></li>
    <li><span>요청 일시</span><b><?php echo $g['created_at']; ?></b></li></ul></div>
<?php } elseif ($tab === 'list') { $st = lt_in('st'); $w = "gid='{$G}'".(in_array($st, ['ok', 'fail', 'sent', 'wait'], true) ? " and status='{$st}'" : '');
    $r = sql_query("select * from lt_msg where {$w} order by id limit 2000"); ?>
  <div class="lt-tabs"><?php foreach (['' => '전체', 'ok' => '성공', 'fail' => '실패', 'sent' => '처리 중'] as $k => $v) echo '<a href="?gid='.urlencode($gid).'&tab=list&st='.$k.'" class="'.($st === $k ? 'on' : '').'">'.$v.'</a>'; ?></div>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>받는 사람</th><th>상태</th><th>결과 시각</th><th>금액</th><th>본문</th></tr>
  <?php $n = 0; while ($m = sql_fetch_array($r)) { $n++; ?>
    <tr><td style="white-space:nowrap"><?php echo lt_mask_phone($m['phone']); ?><br><span class="lt-muted"><?php echo lt_h($m['who']); ?></span></td>
      <td><?php echo lt_msg_status_badge($m['status']); ?><?php echo $m['status'] === 'fail' ? '<br><span class="lt-muted">'.lt_h($m['alt_msg']).'</span>' : ''; ?></td>
      <td class="lt-muted"><?php echo $m['done_at'] ? substr($m['done_at'], 5, 11) : '-'; ?></td><td><?php echo number_format($m['cost']); ?></td>
      <td><button type="button" class="lt-btn xs gray" onclick="var d=this.nextElementSibling;d.style.display=d.style.display?'':'none'">본문 확인</button><div style="display:none;white-space:pre-wrap;background:#f6f8fa;border-radius:8px;padding:10px;margin-top:6px;font-size:13px;max-width:420px"><?php echo $m['title'] !== '' ? '<b>'.lt_h($m['title'])."</b>\n" : ''; ?><?php echo lt_h($m['content']); ?></div></td></tr>
  <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">메시지가 없어요.</td></tr>'; ?></table></div></div>
<?php } else { ?>
  <div class="lt-card"><ul class="mc-tl"><?php foreach (array_reverse($log) as $l) echo '<li><span class="lt-muted">'.lt_h($l['t'] ?? '').'</span><br>'.lt_h($l['m'] ?? '').'</li>'; if (!$log) echo '<li class="lt-muted">이력이 없어요.</li>'; ?></ul></div>
<?php } ?>
</div>
<?php lt_tail();

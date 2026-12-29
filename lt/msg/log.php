<?php
// 발송 내역 — 요청별(묶음) / 건별 · 기간·상태·번호 검색 · 예약 취소 · 3개월 보관
include_once(__DIR__.'/_inc.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    if (lt_in('act') === 'cancel') {
        $g = sql_fetch("select * from lt_msg_group where gid='".lt_esc(lt_in('gid'))."' and mb_id='{$M}' and status='sched'");
        if ($g) {
            sql_query("update lt_msg set status='fail', alt_msg='예약 취소', done_at='".lt_now()."' where gid='".lt_esc($g['gid'])."' and status='wait'");
            sql_query("update lt_msg_group set status='cancel' where id='".(int)$g['id']."'");
            lt_msg_group_log($g['gid'], '예약 취소 (IP '.($_SERVER['REMOTE_ADDR'] ?? '').')');
            sql_query("update lt_msg_group set status='cancel' where id='".(int)$g['id']."'");
        }
        lt_go(LT_URL.'/msg/log.php?view=sched', $g ? '예약을 취소했어요. (충전금은 빠지지 않았어요)' : '취소할 예약이 없어요.', $g ? 'ok' : 'err');
    }
}
$view = lt_in('view', 'group');
$d1 = preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d1')) ? lt_in('d1') : date('Y-m-d', strtotime('-6 day'));
$d2 = preg_match('/^\d{4}-\d{2}-\d{2}$/', lt_in('d2')) ? lt_in('d2') : date('Y-m-d');
$min = date('Y-m-d', strtotime('-3 month')); if ($d1 < $min) $d1 = $min;
$st = lt_in('st'); $q = preg_replace('/[^0-9]/', '', lt_in('q')); $src = lt_in('src');
$page = max(1, (int)lt_in('page')); $per = 50; $off = ($page - 1) * $per;
$rng = "created_at>='{$d1}' and created_at<'".date('Y-m-d', strtotime($d2.' +1 day'))."'";

if ($view === 'msg') {
    $w = "mb_id='{$M}' and {$rng}";
    if (in_array($st, ['ok', 'fail', 'sent', 'wait'], true)) $w .= " and status='{$st}'";
    if ($q !== '') $w .= " and phone like '%".lt_esc($q)."%'";
    $total = (int)sql_fetch("select count(*) c from lt_msg where {$w}")['c'];
    $r = sql_query("select * from lt_msg where {$w} order by id desc limit {$off},{$per}");
} else {
    $w = "mb_id='{$M}' and {$rng}";
    if ($view === 'sched') $w = "mb_id='{$M}' and status='sched'";
    elseif (in_array($st, ['done', 'sending', 'sched', 'cancel'], true)) $w .= " and status='{$st}'";
    if (in_array($src, ['web', 'lead', 'api', 'notice', 'test'], true)) $w .= " and src='{$src}'";
    if ($q !== '') $w .= " and gid in (select gid from lt_msg where mb_id='{$M}' and phone like '%".lt_esc($q)."%')";
    $total = (int)sql_fetch("select count(*) c from lt_msg_group where {$w}")['c'];
    $r = sql_query("select * from lt_msg_group where {$w} order by id desc limit {$off},{$per}");
}
$nsched = (int)sql_fetch("select count(*) c from lt_msg_group where mb_id='{$M}' and status='sched'")['c'];
$qs = function ($o = []) use ($view, $d1, $d2, $st, $q, $src) { return '?'.http_build_query(array_merge(compact('view', 'd1', 'd2', 'st', 'q', 'src'), $o)); };

lt_head('발송 내역', 'mdash'); lt_console_css(); ?>
<div class="lt-wrap">
  <h1 class="lt-h1">발송 내역</h1>
  <?php lt_console_tabs('log'); ?>
  <div class="lt-tabs" style="margin-top:-6px">
    <a href="?view=group" class="<?php echo $view === 'group' ? 'on' : ''; ?>">요청별</a>
    <a href="?view=msg" class="<?php echo $view === 'msg' ? 'on' : ''; ?>">건별</a>
    <a href="?view=sched" class="<?php echo $view === 'sched' ? 'on' : ''; ?>">예약 대기 <?php echo $nsched ? '<span class="lt-badge orange">'.$nsched.'</span>' : ''; ?></a>
  </div>
  <?php if ($view !== 'sched') { ?>
  <form class="mc-filter lt-card lt-form" method="get"><input type="hidden" name="view" value="<?php echo lt_h($view); ?>">
    <div><label>시작일</label><input type="date" name="d1" value="<?php echo $d1; ?>" min="<?php echo $min; ?>"></div>
    <div><label>종료일</label><input type="date" name="d2" value="<?php echo $d2; ?>"></div>
    <div><label>상태</label><select name="st"><option value="">전체</option><?php foreach ($view === 'msg' ? ['ok' => '성공', 'fail' => '실패', 'sent' => '처리 중'] : ['done' => '완료', 'sending' => '보내는 중', 'cancel' => '예약 취소'] as $k => $v) echo '<option value="'.$k.'" '.($st === $k ? 'selected' : '').'>'.$v.'</option>'; ?></select></div>
    <?php if ($view === 'group') { ?><div><label>종류</label><select name="src"><option value="">전체</option><?php foreach (['lead' => '리드 알림', 'web' => '직접 발송', 'api' => 'API', 'notice' => '리드톡 안내'] as $k => $v) echo '<option value="'.$k.'" '.($src === $k ? 'selected' : '').'>'.$v.'</option>'; ?></select></div><?php } ?>
    <div><label>받는 번호</label><input type="text" name="q" value="<?php echo lt_h($q); ?>" placeholder="뒷자리도 돼요"></div>
    <button class="lt-btn">검색</button>
  </form>
  <?php } ?>
  <p class="lt-muted"><?php echo number_format($total); ?>건 · 발송 내역은 3개월 동안 보관해요</p>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table">
  <?php if ($view === 'msg') { ?>
    <tr><th>일시</th><th>받는 사람</th><th>상태</th><th>내용</th><th>금액</th></tr>
    <?php $n = 0; while ($m = sql_fetch_array($r)) { $n++; ?>
    <tr><td style="white-space:nowrap"><?php echo substr($m['created_at'], 5, 11); ?></td><td style="white-space:nowrap"><?php echo lt_mask_phone($m['phone']); ?><br><span class="lt-muted"><?php echo lt_h($m['who']); ?></span></td>
      <td><?php echo lt_msg_status_badge($m['status']); ?><?php echo $m['status'] === 'fail' ? '<br><span class="lt-muted">'.lt_h($m['alt_msg']).'</span>' : ''; ?></td>
      <td><a href="<?php echo LT_URL; ?>/msg/group.php?gid=<?php echo urlencode($m['gid']); ?>" class="lt-muted"><?php echo lt_h(mb_strimwidth(str_replace("\n", ' ', (string)$m['content']), 0, 60, '…')); ?></a></td>
      <td><?php echo number_format($m['cost']); ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">내역이 없어요.</td></tr>'; ?>
  <?php } else { ?>
    <tr><th>요청 일시</th><th>발송</th><th>채널 · 템플릿</th><th>상태</th><th>성공/전체</th><th>금액</th><th></th></tr>
    <?php $n = 0; while ($g = sql_fetch_array($r)) { $n++; ?>
    <tr><td style="white-space:nowrap"><?php echo substr($g['created_at'], 5, 11); ?><?php echo $g['sched_at'] ? '<br><span class="lt-muted">예약 '.substr($g['sched_at'], 5, 11).'</span>' : ''; ?></td>
      <td><a href="<?php echo LT_URL; ?>/msg/group.php?gid=<?php echo urlencode($g['gid']); ?>"><b><?php echo lt_h($g['title'] ?: '-'); ?></b></a><br><span class="lt-muted"><?php echo lt_src_label($g['src']); ?></span></td>
      <td class="lt-muted"><?php echo lt_h($g['channel_name']); ?><br><?php echo lt_h($g['tpl_name']); ?></td>
      <td><?php echo lt_msg_status_badge($g['status']); ?></td>
      <td><?php echo (int)$g['ok']; ?> / <?php echo (int)$g['total']; ?><?php echo (int)$g['fail'] ? ' <span style="color:#d63c3c">실패 '.(int)$g['fail'].'</span>' : ''; ?></td>
      <td><?php echo number_format($g['cost']); ?></td>
      <td><?php if ($g['status'] === 'sched') { ?><form method="post" class="auto"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="gid" value="<?php echo lt_h($g['gid']); ?>"><button class="lt-btn xs gray" onclick="return confirm('이 예약을 취소할까요?')">예약 취소</button></form><?php } ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="7" class="lt-muted">내역이 없어요.</td></tr>'; ?>
  <?php } ?>
  </table></div>
  <?php if ($total > $per) { echo '<div class="lt-actions" style="justify-content:center">'; if ($page > 1) echo '<a class="lt-btn xs gray" href="'.$qs(['page' => $page - 1]).'">← 이전</a>'; echo '<span class="lt-muted">'.$page.' / '.ceil($total / $per).'</span>'; if ($off + $per < $total) echo '<a class="lt-btn xs gray" href="'.$qs(['page' => $page + 1]).'">다음 →</a>'; echo '</div>'; } ?>
  </div>
</div>
<?php lt_tail();

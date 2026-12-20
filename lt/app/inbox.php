<?php
// 📬 받은 알림 (최근 100개) — 들어오면 모두 읽음으로
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$rows = [];
$r = sql_query("select * from lt_push_log where mb_id='{$mb}' order by id desc limit 100");
while ($x = sql_fetch_array($r)) $rows[] = $x;
sql_query("update lt_push_log set read_at='".lt_now()."' where mb_id='{$mb}' and read_at is null");
lt_head('받은 알림', 'inbox');
?>
<style>
.ib-item{display:block;padding:14px 4px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none}
.ib-item:last-child{border-bottom:0}
.ib-item b{display:block;font-size:16px;margin-bottom:4px;line-height:1.45}
.ib-item p{margin:0;font-size:14.5px;color:#55606a;line-height:1.6;white-space:pre-line}
.ib-item small{display:block;margin-top:6px;color:#8a949c;font-size:13px}
.ib-new b:before{content:"";display:inline-block;width:8px;height:8px;border-radius:50%;background:#e5484d;margin-right:6px;vertical-align:middle}
</style>
<div class="lt-wrap" style="max-width:720px">
  <h1 class="lt-h1">📬 받은 알림</h1>
  <p class="lt-desc">리드톡이 보낸 알림이 최근 100개까지 남아요. <a href="<?php echo LT_URL; ?>/app/notify.php">🔔 알림 설정</a></p>
  <div class="lt-card">
    <?php foreach ($rows as $x) { $href = $x['link'] && strpos($x['link'], 'http') === 0 ? $x['link'] : '#'; ?>
      <a class="ib-item<?php echo $x['read_at'] ? '' : ' ib-new'; ?>" href="<?php echo lt_h($href); ?>">
        <b><?php echo lt_h($x['title']); ?></b>
        <?php if ($x['body'] !== '') echo '<p>'.lt_h($x['body']).'</p>'; ?>
        <small><?php echo date('m/d H:i', strtotime($x['created_at'])); ?></small>
      </a>
    <?php } if (!$rows) echo '<p class="lt-muted" style="text-align:center;padding:24px 0">아직 받은 알림이 없어요.</p>'; ?>
  </div>
</div>
<?php lt_tail();

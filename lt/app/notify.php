<?php
// 🔔 앱 알림 설정 — 항목마다 켜고 끄기 (웹 화면이라 항목이 늘어도 앱 업데이트가 필요 없어요)
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = $member['mb_id'];
$super = lt_is_super($mb);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && lt_in('act') === 'set') {
    lt_check_token();
    $code = preg_replace('/[^a-z0-9_]/', '', (string)lt_in('code'));
    $t = lt_push_type($code);
    if (!$t || !$t['active'] || ($t['admin_only'] && !$super)) lt_json(['ok' => false]);
    $on = lt_in('on') ? 1 : 0;
    sql_query("insert into lt_push_pref set mb_id='".lt_esc($mb)."', code='".lt_esc($code)."', `on`='{$on}' on duplicate key update `on`=values(`on`)");
    lt_json(['ok' => true, 'on' => $on]);
}

$types = [];
$r = sql_query("select * from lt_push_type where active=1".($super ? '' : ' and admin_only=0')." order by sort, code");
while ($t = sql_fetch_array($r)) $types[$t['grp'] ?: '기타'][] = $t;
$devs = (int)sql_fetch("select count(*) c from lt_app_device where mb_id='".lt_esc($mb)."'")['c'];
lt_head('알림 설정', 'notify');
?>
<style>
.nt-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 2px;border-bottom:1px solid var(--line)}
.nt-row:last-child{border-bottom:0}
.nt-row b{font-size:16px;display:block;margin-bottom:3px}
.nt-row span{font-size:14px;color:#6b7680;line-height:1.5}
.nt-sw{position:relative;flex:0 0 52px;width:52px;height:30px}
.nt-sw input{opacity:0;width:0;height:0}
.nt-sw i{position:absolute;inset:0;background:#cfd6dc;border-radius:99px;transition:.2s;cursor:pointer}
.nt-sw i:before{content:"";position:absolute;left:3px;top:3px;width:24px;height:24px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}
.nt-sw input:checked+i{background:var(--pri)}
.nt-sw input:checked+i:before{transform:translateX(22px)}
.nt-grp{font-size:14px;font-weight:800;color:var(--pri);margin:0 0 2px}
</style>
<div class="lt-wrap" style="max-width:720px">
  <h1 class="lt-h1">🔔 알림 설정</h1>
  <p class="lt-desc">리드톡 앱으로 받을 알림을 골라요. 바꾸면 바로 저장돼요.</p>
  <?php if (!$devs) { ?>
  <div class="lt-alert info">아직 이 계정으로 로그인한 리드톡 앱이 없어요. 앱을 깔고 로그인하면 여기서 고른 알림이 휴대폰으로 와요. <a href="<?php echo LT_URL; ?>/app/">📱 앱 받기</a></div>
  <?php } ?>
  <?php foreach ($types as $g => $list) { ?>
  <div class="lt-card">
    <p class="nt-grp"><?php echo lt_h($g); ?></p>
    <?php foreach ($list as $t) { $on = lt_push_on($mb, $t['code']); ?>
    <div class="nt-row">
      <div><b><?php echo lt_h($t['title']); ?></b><span><?php echo lt_h($t['descr']); ?></span></div>
      <label class="nt-sw"><input type="checkbox" data-code="<?php echo lt_h($t['code']); ?>" <?php echo $on ? 'checked' : ''; ?>><i></i></label>
    </div>
    <?php } ?>
  </div>
  <?php } ?>
  <p style="text-align:center"><a class="lt-btn line" href="<?php echo LT_URL; ?>/app/inbox.php">받은 알림 보기</a></p>
</div>
<script>
document.querySelectorAll('.nt-sw input').forEach(function(c){
  c.addEventListener('change', function(){
    var f = new FormData(); f.append('act','set'); f.append('code', c.dataset.code); f.append('on', c.checked ? 1 : 0);
    f.append('lt_token', <?php echo json_encode(lt_token()); ?>);
    fetch(location.pathname, {method:'POST', body:f, credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){ if(!j.ok){ c.checked=!c.checked; alert('저장하지 못했어요. 다시 눌러 주세요.'); } }).catch(function(){ c.checked=!c.checked; alert('인터넷 연결을 확인해 주세요.'); });
  });
});
</script>
<?php lt_tail();

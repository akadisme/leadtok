<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$plan = lt_member_plan($lm);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $sid = (int)lt_in('sid');
    $src = sql_fetch("select * from lt_source where id='{$sid}' and mb_id='{$mb}'");
    if (!$src) lt_go(LT_URL.'/forms.php', '폼을 찾을 수 없어요.', 'err');
    if (lt_in('act') === 'toggle') {
        $on = $src['active'] ? 0 : 1;
        if ($on) {
            if (!$src['template_id']) lt_go(LT_URL.'/form_edit.php?id='.$sid, '먼저 템플릿과 받을 번호를 설정해 주세요.', 'err');
            $lim = $plan ? (int)$plan['forms'] : 0;
            if ($lim > 0) {
                $c = sql_fetch("select count(*) c from lt_source where mb_id='{$mb}' and active=1")['c'];
                if ($c >= $lim) lt_go(LT_URL.'/forms.php', '지금 요금제는 알림톡을 폼 '.$lim.'개까지 켤 수 있어요. 프로 요금제는 무제한이에요.', 'err');
            }
        }
        sql_query("update lt_source set active='{$on}'".($on ? ", box=2" : '')." where id='{$sid}'");
        lt_go(LT_URL.'/forms.php', $src['name'].' 알림톡을 '.($on ? '켰어요' : '껐어요').'.');
    }
    if (lt_in('act') === 'box') { // 보관함으로
        sql_query("update lt_source set box=1, active=0 where id='{$sid}'");
        lt_go(LT_URL.'/forms.php', $src['name'].' 양식을 보관함으로 옮겼어요.'.($src['active'] ? ' 알림톡도 꺼졌어요.' : ''));
    }
    if (lt_in('act') === 'unbox') { // 다시 사용
        sql_query("update lt_source set box=2 where id='{$sid}'");
        lt_go(LT_URL.'/forms.php', $src['name'].' 양식을 다시 목록으로 꺼냈어요. 알림톡을 쓰려면 [꺼짐]을 눌러 켜 주세요.');
    }
}

$filter = lt_in('type');
$show_all = lt_in('all') ? 1 : 0; // 1이면 보관함
$where = "mb_id='{$mb}'".($filter === 'meta' || $filter === 'daangn' ? " and type='".lt_esc($filter)."'" : '');
$main_cond = "(box=2 or (box<>1 and (active=1 or form_status not in ('ARCHIVED','DRAFT','DELETED'))))";
$hidden_cnt = (int)sql_fetch("select count(*) c from lt_source where {$where} and not {$main_cond}")['c'];
$where .= $show_all ? " and not {$main_cond}" : " and {$main_cond}";
$q = trim((string)lt_in('q'));
if ($q !== '') {
    $e = lt_esc($q);
    $where .= " and (name like '%{$e}%' or form_id like '%{$e}%' or page_name like '%{$e}%' or sheet_tab like '%{$e}%')";
}
$limit = max(10, (int)lt_in('limit', 10));
$total = (int)sql_fetch("select count(*) c from lt_source where {$where}")['c'];
$qs = function ($extra = []) use ($filter, $show_all, $q) {
    return '?'.http_build_query(array_merge(array_filter(['type' => $filter, 'all' => $show_all ?: '', 'q' => $q]), $extra));
};
$has_fb = (int)sql_fetch("select count(*) c from lt_fb_page where mb_id='{$mb}' and active=1")['c'];
lt_head('폼·발송 설정', 'forms');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">폼·발송 설정</h1>
  <p class="lt-desc">리드폼마다 어떤 템플릿으로, 누구에게 알림톡을 보낼지 정해요.</p>
  <div class="lt-tabs">
    <a href="?" class="<?php echo !$filter ? 'on' : ''; ?>">전체</a>
    <a href="?type=meta" class="<?php echo $filter === 'meta' ? 'on' : ''; ?>">메타</a>
    <a href="?type=daangn" class="<?php echo $filter === 'daangn' ? 'on' : ''; ?>">당근</a>
  </div>
  <?php if ($has_fb && $filter !== 'daangn') { ?>
  <div class="lt-alert info lt-sync">
    <div><b>📥 메타에서 새 양식을 만들었나요?</b><br>새 양식은 10분 안에 자동으로 여기에 들어와요. 바로 보려면 [메타 양식 불러오기]를 눌러 주세요.</div>
    <form method="post" action="<?php echo LT_URL; ?>/fb_action.php"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="sync_all">
      <button class="lt-btn sm">🔄 메타 양식 불러오기</button></form>
  </div>
  <?php } ?>
  <form method="get" class="lt-form" style="margin:0 0 12px" id="fSearch">
    <?php if ($filter) echo '<input type="hidden" name="type" value="'.lt_h($filter).'">'; ?>
    <?php if ($show_all) echo '<input type="hidden" name="all" value="1">'; ?>
    <div class="lt-row" style="gap:8px">
      <input type="text" name="q" id="fq" value="<?php echo lt_h($q); ?>" placeholder="🔍 양식 이름, 양식 ID, 페이지 이름으로 찾기" autocomplete="off">
      <button class="lt-btn sm auto">찾기</button>
      <?php if ($q !== '') { ?><a class="lt-btn sm gray auto" href="<?php echo $qs(['q' => null]); ?>">지우기</a><?php } ?>
    </div>
  </form>
  <p class="lt-muted" style="margin:-6px 0 12px">
    <?php if ($show_all) { ?>📦 <b>보관함</b>이에요. 직접 보관한 양식과 메타에서 보관·임시 저장된 양식이 있어요. [사용]을 누르면 다시 목록에 보여요. <a class="lt-pill" href="<?php echo $qs(['all' => null]); ?>">← 사용 중인 양식 보기</a>
    <?php } else { ?>안 쓰는 양식은 [보관]을 누르면 보관함으로 옮겨져요. <a class="lt-pill" href="<?php echo $qs(['all' => 1]); ?>">📦 보관함 <?php echo $hidden_cnt; ?>개</a><?php } ?>
  </p>
  <div class="lt-card">
    <div class="lt-scroll"><table class="lt-table">
      <tr><th>폼</th><th>템플릿</th><th>받는 사람</th><th>리드</th><th>알림톡</th><th></th></tr>
      <?php
      $r = sql_query("select s.*, (select max(coalesce(l.lead_time, l.received_at)) from lt_lead l where l.source_id = s.id) last_lead
                      from lt_source s where {$where} order by coalesce(s.form_created, s.created_at) desc, s.id desc limit {$limit}");
      $n = 0;
      while ($s = sql_fetch_array($r)) { $n++;
        $cnt = sql_fetch("select count(*) c from lt_lead where source_id='".(int)$s['id']."'")['c'];
        $admins = (array)json_decode($s['admins'], true); $staff = (array)json_decode($s['staff'], true); ?>
      <tr>
        <td><span class="lt-badge <?php echo $s['type'] === 'meta' ? 'blue' : 'orange'; ?>"><?php echo $s['type'] === 'meta' ? '메타' : '당근'; ?></span>
            <b><?php echo lt_h($s['name']); ?></b>
            <?php $fs = lt_form_status_label($s['form_status'] ?? ''); if ($fs) echo ' <span class="lt-badge '.$fs[1].'">'.$fs[0].'</span>'; ?>
            <div class="lt-muted"><?php echo $s['type'] === 'meta' ? lt_h($s['page_name']).' · 양식 ID '.lt_h($s['form_id']).(!empty($s['form_created']) ? ' · 만든 날짜 '.date('Y.m.d H:i', strtotime($s['form_created'])) : '') : '시트 탭: '.lt_h($s['sheet_tab']); ?></div></td>
        <td><?php echo $s['template_name'] ? lt_h($s['template_name']) : '<span class="lt-muted">미설정</span>'; ?></td>
        <td class="lt-muted">관리자 <?php echo count($admins); ?> · 담당자 <?php echo count($staff); ?></td>
        <td style="white-space:nowrap"><a href="<?php echo LT_URL; ?>/leads.php?sid=<?php echo (int)$s['id']; ?>"><?php echo number_format($cnt); ?>건</a>
          <div class="lt-muted"><?php echo $s['last_lead'] ? '마지막 리드: '.date('m/d H:i', strtotime($s['last_lead'])) : '아직 리드 없음'; ?></div></td>
        <td><?php if ($show_all) { ?><span class="lt-muted" style="white-space:nowrap">📦 보관함</span><?php } else { ?><form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>">
            <button class="lt-btn xs <?php echo $s['active'] ? '' : 'gray'; ?>" style="white-space:nowrap"><?php echo $s['active'] ? '켜짐' : '꺼짐'; ?></button></form><?php } ?></td>
        <td style="white-space:nowrap"><a class="lt-btn xs line" href="<?php echo LT_URL; ?>/form_edit.php?id=<?php echo (int)$s['id']; ?>">설정</a>
          <?php if ($s['type'] === 'meta') { ?>
          <a class="lt-btn xs line" href="<?php echo LT_URL; ?>/form_preview.php?id=<?php echo (int)$s['id']; ?>">양식 보기</a>
          <form method="post" action="<?php echo LT_URL; ?>/fb_action.php" style="display:inline" data-confirm-submit="최근 90일 리드를 가져올까요? 알림톡은 보내지 않아요."><?php echo lt_token_field(); ?>
            <input type="hidden" name="act" value="import"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>"><button class="lt-btn xs gray">지난 리드 가져오기</button></form>
          <?php } ?>
          <?php if ($show_all) { ?>
          <form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="unbox"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>"><button class="lt-btn xs">사용</button></form>
          <?php } else { ?>
          <form method="post" style="display:inline"<?php if ($s['active']) echo ' data-confirm-submit="보관하면 이 양식의 알림톡도 꺼져요. 보관할까요?"'; ?>><?php echo lt_token_field(); ?><input type="hidden" name="act" value="box"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>"><button class="lt-btn xs gray">보관</button></form>
          <?php } ?></td>
      </tr>
      <?php } if (!$n && $show_all && $q === '') echo '<tr><td colspan="6" class="lt-muted">보관함이 비어 있어요.</td></tr>';
      elseif (!$n && $q !== '') echo '<tr><td colspan="6" class="lt-muted">"'.lt_h($q).'"(으)로 찾은 양식이 없어요.</td></tr>';
      elseif (!$n) echo '<tr><td colspan="6" class="lt-muted">아직 연결된 폼이 없어요. <a href="'.LT_URL.'/connect.php">메타 연결</a> 또는 <a href="'.LT_URL.'/daangn.php">당근 연결</a>부터 해 주세요.</td></tr>'; ?>
    </table></div>
    <?php if ($total > $limit) { ?>
    <div style="text-align:center;margin-top:14px">
      <a class="lt-btn line" href="<?php echo $qs(['limit' => $limit + 10]); ?>#more">더보기 (<?php echo number_format($total - $limit); ?>개 더)</a>
    </div>
    <?php } ?>
    <p class="lt-muted" style="text-align:right;margin:8px 0 0" id="more">최근에 만든 양식부터 보여요 · 전체 <?php echo number_format($total); ?>개 중 <?php echo number_format(min($total, $limit)); ?>개</p>
  </div>
</div>
<script>
// 검색어를 치다 멈추면 바로 찾기
(function(){ var t, f=document.getElementById('fSearch'), q=document.getElementById('fq'), first=q.value;
  q.addEventListener('input', function(){ clearTimeout(t); t=setTimeout(function(){ if (q.value!==first) f.submit(); }, 600); });
  if (first) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); }
})();
</script>
<?php lt_tail();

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
        sql_query("update lt_source set active='{$on}' where id='{$sid}'");
        lt_go(LT_URL.'/forms.php', $src['name'].' 알림톡을 '.($on ? '켰어요' : '껐어요').'.');
    }
}

$filter = lt_in('type');
$show_all = lt_in('all') ? 1 : 0;
$where = "mb_id='{$mb}'".($filter === 'meta' || $filter === 'daangn' ? " and type='".lt_esc($filter)."'" : '');
$hidden_cnt = (int)sql_fetch("select count(*) c from lt_source where {$where} and active=0 and form_status in ('ARCHIVED','DRAFT','DELETED')")['c'];
if (!$show_all) $where .= " and (active=1 or form_status not in ('ARCHIVED','DRAFT','DELETED'))";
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
  <?php if ($hidden_cnt || $show_all) { ?>
  <div class="lt-row" style="gap:10px;margin:-4px 0 14px;flex-wrap:wrap">
    <a class="lt-btn sm auto <?php echo $show_all ? 'line' : ''; ?>" href="?type=<?php echo lt_h($filter); ?>">사용 중인 양식만 보기</a>
    <a class="lt-btn sm auto <?php echo $show_all ? '' : 'line'; ?>" href="?type=<?php echo lt_h($filter); ?>&all=1">모두 보기<?php echo $hidden_cnt ? ' ('.$hidden_cnt.'개 더)' : ''; ?></a>
    <span class="lt-muted auto"><?php echo $show_all ? '보관됨·임시 저장 양식까지 모두 보고 있어요.' : '메타에서 보관됐거나 임시 저장된 양식은 숨겨 두었어요.'; ?></span>
  </div>
  <?php } ?>
  <div class="lt-card">
    <div class="lt-scroll"><table class="lt-table">
      <tr><th>폼</th><th>템플릿</th><th>받는 사람</th><th>리드</th><th>알림톡</th><th></th></tr>
      <?php
      $r = sql_query("select * from lt_source where {$where} order by active desc, (form_status in ('ARCHIVED','DRAFT','DELETED')) asc, id desc");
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
        <td><a href="<?php echo LT_URL; ?>/leads.php?sid=<?php echo (int)$s['id']; ?>"><?php echo number_format($cnt); ?>건</a></td>
        <td><form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>">
            <button class="lt-btn xs <?php echo $s['active'] ? '' : 'gray'; ?>"><?php echo $s['active'] ? '켜짐' : '꺼짐'; ?></button></form></td>
        <td style="white-space:nowrap"><a class="lt-btn xs line" href="<?php echo LT_URL; ?>/form_edit.php?id=<?php echo (int)$s['id']; ?>">설정</a>
          <?php if ($s['type'] === 'meta') { ?>
          <form method="post" action="<?php echo LT_URL; ?>/fb_action.php" style="display:inline" data-confirm-submit="최근 90일 리드를 가져올까요? 알림톡은 보내지 않아요."><?php echo lt_token_field(); ?>
            <input type="hidden" name="act" value="import"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>"><button class="lt-btn xs gray">지난 리드 가져오기</button></form>
          <?php } ?></td>
      </tr>
      <?php } if (!$n) echo '<tr><td colspan="6" class="lt-muted">아직 연결된 폼이 없어요. <a href="'.LT_URL.'/connect.php">메타 연결</a> 또는 <a href="'.LT_URL.'/daangn.php">당근 연결</a>부터 해 주세요.</td></tr>'; ?>
    </table></div>
  </div>
</div>
<?php lt_tail();

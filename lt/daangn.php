<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb_id = $member['mb_id'];
$mb = lt_esc($mb_id);
$sa_email = gs_sa_email();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');

    if ($act === 'add') {
        $sheet_id = gs_sheet_id(lt_in('sheet_url'));
        $name = trim(lt_in('name'));
        if (!$sheet_id) lt_go(LT_URL.'/daangn.php', '시트 주소를 다시 확인해 주세요. (https://docs.google.com/spreadsheets/d/... 형태)', 'err');
        $meta = gs_meta($sheet_id);
        if (!$meta['ok']) lt_go(LT_URL.'/daangn.php', $meta['msg'], 'err');
        $tab = trim(lt_in('tab')) ?: ($meta['tabs'][0] ?? '');
        if (!in_array($tab, $meta['tabs'], true)) lt_go(LT_URL.'/daangn.php', '"'.$tab.'" 탭이 시트에 없어요. 있는 탭: '.implode(', ', $meta['tabs']), 'err');
        if ($name === '') $name = $meta['title'];
        if (sql_fetch("select id from lt_source where mb_id='{$mb}' and type='daangn' and sheet_id='".lt_esc($sheet_id)."' and sheet_tab='".lt_esc($tab)."'")) {
            lt_go(LT_URL.'/daangn.php', '이미 등록한 시트예요.', 'err');
        }
        sql_query("insert into lt_source set mb_id='{$mb}', type='daangn', name='".lt_esc($name)."', sheet_id='".lt_esc($sheet_id)."',
                   sheet_tab='".lt_esc($tab)."', questions='[]', active=0, var_map='{}', admins='[]', staff='[]', last_row=0, created_at='".lt_now()."'");
        $sid = (int)sql_insert_id();
        $src = sql_fetch("select * from lt_source where id='{$sid}'");
        // 지금 있는 행은 '가져옴'으로만 저장 (알림톡 안 보냄)
        $r = lt_check_daangn_source($src, false);
        lt_go(LT_URL.'/form_edit.php?id='.$sid, '당근 시트를 연결했어요. 지금까지 쌓인 '.(int)$r['new']."건은 리드 목록에 넣어 두었어요.\n이제 템플릿과 받을 번호를 넣고 알림톡을 켜 주세요.");
    }

    if ($act === 'check') {
        $src = sql_fetch("select * from lt_source where id='".(int)lt_in('sid')."' and mb_id='{$mb}' and type='daangn'");
        if (!$src) lt_go(LT_URL.'/daangn.php', '시트를 찾을 수 없어요.', 'err');
        $r = lt_check_daangn_source($src, true);
        lt_go(LT_URL.'/daangn.php', $r['ok'] ? '확인 완료 · 새 리드 '.$r['new'].'건' : $r['msg'], $r['ok'] ? 'ok' : 'err');
    }

    if ($act === 'del') {
        $sid = (int)lt_in('sid');
        sql_query("delete from lt_source where id='{$sid}' and mb_id='{$mb}' and type='daangn'");
        lt_go(LT_URL.'/daangn.php', '시트 연결을 지웠어요. (받은 리드는 남아 있어요)');
    }
}

lt_head('당근 연결', 'daangn');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">당근 리드폼 연결</h1>
  <p class="lt-desc">당근 리드폼이 쌓이는 구글 시트를 연결하면, <?php echo (int)lt_setting('daangn_interval', 5); ?>분마다 새 문의를 확인해 알림톡을 보내요.</p>

  <?php if (!$sa_email) { ?>
    <div class="lt-alert warn">관리자가 아직 구글 연결 설정을 마치지 않았어요.</div>
  <?php } else { ?>
  <div class="lt-card">
    <h2>새 시트 연결하기</h2>
    <ol class="lt-steps">
      <li>당근 광고에서 연결한 <b>구글 시트</b>를 열고 오른쪽 위 <b>[공유]</b>를 눌러요.</li>
      <li>아래 이메일을 붙여넣고 <b>뷰어</b>로 공유해요. (알림 보내기는 꺼도 돼요)
        <div class="lt-row" style="margin-top:6px"><input class="lt-input" id="saMail" type="text" readonly value="<?php echo lt_h($sa_email); ?>">
          <button type="button" class="lt-btn sm auto" onclick="navigator.clipboard.writeText(document.getElementById('saMail').value);this.textContent='복사됨';">복사</button></div></li>
      <li>시트 주소를 아래에 붙여넣고 [연결하기]를 눌러요.</li>
    </ol>
    <form method="post" class="lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="add">
      <label>시트 주소</label>
      <input type="url" name="sheet_url" required placeholder="https://docs.google.com/spreadsheets/d/...">
      <div class="lt-grid c2">
        <div><label>이름 <span class="hint">(비우면 시트 제목으로)</span></label><input type="text" name="name" placeholder="예: 봄 이벤트 당근 광고"></div>
        <div><label>탭 이름 <span class="hint">(비우면 첫 번째 탭)</span></label><input type="text" name="tab" placeholder="예: 시트1"></div>
      </div>
      <div class="lt-actions"><button class="lt-btn">연결하기</button></div>
      <p class="lt-muted">당근은 광고(폼)마다 새 시트를 만들어요. 폼이 늘어나면 새 시트도 이렇게 한 번씩 연결해 주세요.</p>
    </form>
  </div>
  <?php } ?>

  <div class="lt-card">
    <h2>연결된 당근 시트</h2>
    <div class="lt-scroll"><table class="lt-table">
      <tr><th>이름</th><th>탭</th><th>알림톡</th><th>마지막 확인</th><th></th></tr>
      <?php
      $r = sql_query("select * from lt_source where mb_id='{$mb}' and type='daangn' order by id desc");
      $n = 0;
      while ($s = sql_fetch_array($r)) { $n++; ?>
      <tr>
        <td><b><?php echo lt_h($s['name']); ?></b>
          <div class="lt-muted"><a href="https://docs.google.com/spreadsheets/d/<?php echo lt_h($s['sheet_id']); ?>" target="_blank" rel="noopener">시트 열기</a></div>
          <?php if ($s['last_error']) echo '<div class="lt-muted" style="color:var(--err)">'.lt_h($s['last_error']).'</div>'; ?></td>
        <td><?php echo lt_h($s['sheet_tab']); ?></td>
        <td><?php echo $s['active'] ? '<span class="lt-badge green">켜짐</span>' : '<span class="lt-badge gray">꺼짐</span>'; ?></td>
        <td class="lt-muted"><?php echo $s['last_checked'] ? substr($s['last_checked'], 5, 11) : '-'; ?></td>
        <td style="white-space:nowrap">
          <a class="lt-btn xs" href="<?php echo LT_URL; ?>/form_edit.php?id=<?php echo (int)$s['id']; ?>">발송 설정</a>
          <form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="check"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>">
            <button class="lt-btn xs line">지금 확인</button></form>
          <form method="post" style="display:inline" data-confirm-submit="이 시트 연결을 지울까요?"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="del"><input type="hidden" name="sid" value="<?php echo (int)$s['id']; ?>">
            <button class="lt-btn xs red">삭제</button></form>
        </td>
      </tr>
      <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">아직 연결된 시트가 없어요.</td></tr>'; ?>
    </table></div>
  </div>
</div>
<?php lt_tail();

<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$ready = lt_setting('meta_app_id') && lt_setting('meta_app_secret');

lt_head('메타 연결', 'meta');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">메타(페이스북·인스타그램) 리드폼 연결</h1>
  <p class="lt-desc">페이스북으로 로그인해서 페이지를 고르면, 그 페이지의 리드폼이 모두 자동으로 들어와요.</p>

  <div class="lt-card">
    <?php if (!$ready) { ?>
      <div class="lt-alert warn">관리자가 아직 메타 앱 설정을 마치지 않았어요. 잠시 후 다시 시도해 주세요.</div>
    <?php } else { ?>
      <a class="lt-btn fb" href="<?php echo LT_URL; ?>/fb_login.php">페이스북으로 연결하기</a>
      <div class="lt-alert info" style="margin:14px 0 0">
        💡 페이스북 화면에서 <b>"모든 현재 및 향후 페이지에 옵트 인"</b>을 그대로 두고 <b>[계속]</b>을 누르세요.
        나중에 새 페이지를 만들어도 다시 연결할 필요가 없어서 편해요.<br>
        다음 화면에 나오는 권한은 모두 그대로 두고 <b>[저장]</b>을 누르면 리드톡으로 돌아와요.
      </div>
      <p class="lt-muted" style="margin-top:10px">페이지를 추가하거나 권한을 다시 받을 때도 이 버튼을 누르면 돼요.</p>
    <?php } ?>
  </div>

  <div class="lt-card">
    <h2>연결된 페이지</h2>
    <div class="lt-scroll"><table class="lt-table">
      <tr><th>페이지</th><th>리드폼</th><th>상태</th><th></th></tr>
      <?php
      $r = sql_query("select * from lt_fb_page where mb_id='{$mb}' order by id");
      $n = 0;
      while ($pg = sql_fetch_array($r)) { $n++;
        $cnt = sql_fetch("select count(*) c, sum(active) a from lt_source where mb_id='{$mb}' and type='meta' and page_id='".lt_esc($pg['page_id'])."'"); ?>
        <tr>
          <td><div class="lt-row" style="gap:10px;flex-wrap:nowrap"><span class="auto"><?php echo meta_page_avatar($pg['page_id'], 40); ?></span>
            <span><b><?php echo lt_h($pg['page_name']); ?></b><div class="lt-muted">ID <?php echo lt_h($pg['page_id']); ?></div></span></div></td>
          <td><?php echo (int)$cnt['c']; ?>개 (알림톡 켜짐 <?php echo (int)$cnt['a']; ?>)</td>
          <td><?php
            if (!$pg['active']) echo '<span class="lt-badge gray">연결 해제됨</span>';
            elseif (!empty($pg['broken_at'])) echo '<span class="lt-badge red">⚠️ 다시 연결 필요</span><div class="lt-muted" style="color:var(--err)">'.date('m/d H:i', strtotime($pg['broken_at'])).'부터 메타 권한이 끊겨 리드를 못 받고 있어요. 위의 [페이스북으로 연결하기]를 눌러 주세요.</div>';
            elseif ($pg['subscribed']) echo '<span class="lt-badge green">리드 받는 중</span>';
            else echo '<span class="lt-badge red">리드 알림 연결 안 됨</span>';
            if ($pg['last_error']) echo '<div class="lt-muted" style="color:var(--err)">'.lt_h($pg['last_error']).'</div>'; ?></td>
          <td style="white-space:nowrap">
            <?php if ($pg['active']) { ?>
            <form method="post" action="<?php echo LT_URL; ?>/fb_action.php" style="display:inline"><?php echo lt_token_field(); ?>
              <input type="hidden" name="act" value="sync"><input type="hidden" name="pid" value="<?php echo (int)$pg['id']; ?>">
              <button class="lt-btn xs line">양식 불러오기</button></form>
            <form method="post" action="<?php echo LT_URL; ?>/fb_action.php" style="display:inline" data-confirm-submit="이 페이지 연결을 끊을까요? (받은 리드는 그대로 남아요)"><?php echo lt_token_field(); ?>
              <input type="hidden" name="act" value="off"><input type="hidden" name="pid" value="<?php echo (int)$pg['id']; ?>">
              <button class="lt-btn xs red">연결 끊기</button></form>
            <?php } ?>
          </td>
        </tr>
      <?php } if (!$n) echo '<tr><td colspan="4" class="lt-muted">아직 연결된 페이지가 없어요.</td></tr>'; ?>
    </table></div>
    <p class="lt-muted">리드폼별 알림톡 설정은 <a href="<?php echo LT_URL; ?>/forms.php">폼·발송 설정</a>에서 해요.</p>
  </div>

  <div class="lt-card">
    <h2>리드가 안 들어올 때 확인해 주세요</h2>
    <ol class="lt-steps">
      <li>페이스북 연결 때 <b>모든 권한을 허용</b>했는지 확인해 주세요. 하나라도 끄면 리드를 못 받아요.</li>
      <li>메타 비즈니스 설정 → <b>연동 → 리드 액세스</b>에서 해당 페이지에 <b>리드톡</b> 앱이 허용돼 있는지 확인해 주세요.</li>
      <li>리드폼에 다른 CRM 연결이 걸려 있어도 리드톡은 함께 받을 수 있어요. 그래도 안 되면 [양식 불러오기]를 눌러 주세요.</li>
    </ol>
  </div>
</div>
<?php lt_tail();

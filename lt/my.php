<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    if (in_array(lt_in('act'), ['key', 'key_del'], true) && !lt_show_key($lm)) lt_go(LT_URL.'/my.php', lt_key_hidden_msg(), 'err');
    if (lt_in('act') === 'key') {
        $key = trim(lt_in('api_key')); $sec = trim(lt_in('api_secret')); $from = preg_replace('/[^0-9]/', '', lt_in('sender_from'));
        $set = "solapi_key='".lt_esc($key)."', sender_from='".lt_esc($from)."'";
        if ($sec !== '') $set .= ", solapi_secret='".lt_esc(lt_enc($sec))."'";
        sql_query("update lt_member set {$set} where mb_id='{$mb}'");
        $lm = lt_member($member['mb_id']);
        $r = sol_request($lm, 'GET', 'kakao/v2/channels', null, ['limit' => 1]);
        if ($r['ok']) lt_go(LT_URL.'/my.php', '알림톡 API가 연결됐어요! 이제 카카오 채널과 템플릿을 확인해 보세요.', 'ok', ['알림톡 메뉴로 가기' => LT_URL.'/kakao.php']);
        lt_go(LT_URL.'/my.php', '저장했지만 연결 확인에 실패했어요: '.$r['msg'], 'err');
    }
    $wt_on = lt_setting('wt_on') === '1';
    if (lt_in('act') === 'api_new' && $wt_on) {
        if ((int)sql_fetch("select count(*) c from lt_api_key where mb_id='{$mb}' and active=1")['c'] >= 5) lt_go(LT_URL.'/my.php#api', 'API 키는 5개까지 만들 수 있어요.', 'err');
        if (!lt_in('agree')) lt_go(LT_URL.'/my.php#api', '이용약관(스팸 금지 등)에 동의해 주세요.', 'err');
        [$k, $sec] = lt_api_key_new($member['mb_id'], trim(lt_in('name')) ?: 'API 키');
        set_session('lt_api_new', json_encode([$k, $sec]));
        lt_go(LT_URL.'/my.php#api', 'API 키를 만들었어요. 시크릿은 지금 한 번만 보여요. 꼭 복사해 두세요!');
    }
    if (lt_in('act') === 'api_reissue' && $wt_on) {
        $o = sql_fetch("select * from lt_api_key where id='".(int)lt_in('id')."' and mb_id='{$mb}' and active=1");
        if ($o) { sql_query("update lt_api_key set active=0 where id='".(int)$o['id']."'"); [$k, $sec] = lt_api_key_new($member['mb_id'], $o['name']); set_session('lt_api_new', json_encode([$k, $sec])); }
        lt_go(LT_URL.'/my.php#api', $o ? '키를 다시 만들었어요. 예전 키는 바로 멈췄어요.' : '키를 찾지 못했어요.', $o ? 'ok' : 'err');
    }
    if (lt_in('act') === 'api_del') {
        sql_query("update lt_api_key set active=0 where id='".(int)lt_in('id')."' and mb_id='{$mb}'");
        lt_go(LT_URL.'/my.php#api', 'API 키를 지웠어요. 이 키로 오는 요청은 바로 막혀요.');
    }
    if (lt_in('act') === 'otp') {
        $on = lt_in('otp_on') ? 1 : 0;
        if ($on && !lt_otp_ready()) lt_go(LT_URL.'/my.php#security', '2단계 인증을 준비하고 있어요. 조금 뒤에 다시 켜 주세요.', 'err');
        if ($on && lt_phone($member['mb_hp']) === '') lt_go(LT_URL.'/my.php#security', '회원정보에 휴대폰 번호를 먼저 넣어 주세요. 인증번호가 그 번호로 가요.', 'err');
        sql_query("update lt_member set otp_on='{$on}' where mb_id='{$mb}'");
        if ($on && isset($_COOKIE['lt_dev'])) sql_query("update lt_login_log set ok=1 where mb_id='{$mb}' and fp='".lt_esc(sha1('ltdev|'.$_COOKIE['lt_dev']))."'");
        lt_go(LT_URL.'/my.php#security', $on ? '2단계 인증을 켰어요. 새 기기에서 로그인하면 '.(lt_otp_via() === 'mail' ? '메일' : '카카오톡').' 인증번호를 한 번 더 확인해요.' : '2단계 인증을 껐어요.');
    }
    if (lt_in('act') === 'key_del') {
        sql_query("update lt_member set solapi_key='', solapi_secret='' where mb_id='{$mb}'");
        lt_go(LT_URL.'/my.php', 'API 연결을 지웠어요. 알림톡 발송이 멈춰요.');
    }
}

$has_key = !empty($lm['solapi_key']) && !empty($lm['solapi_secret']);
$plan = lt_member_plan($lm);
lt_head('내 정보', 'my');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">내 정보</h1>
  <p class="lt-desc">계정 정보<?php echo lt_show_key($lm) ? '와 알림톡 API 연결을' : '를'; ?> 관리해요. <a href="<?php echo LT_URL; ?>/plan.php#notify">🔔 앱 알림 설정</a></p>

  <div class="lt-grid c2">
    <div class="lt-card">
      <h2>계정</h2>
      <table class="lt-table">
        <tr><th style="width:110px">아이디</th><td><?php echo lt_h($member['mb_id']); ?></td></tr>
        <tr><th>이름</th><td><?php echo lt_h($member['mb_name']); ?></td></tr>
        <tr><th>이메일</th><td><?php echo lt_h($member['mb_email']); ?></td></tr>
        <tr><th>휴대폰</th><td><?php echo lt_h($member['mb_hp']); ?></td></tr>
        <tr><th>요금제</th><td><b><?php echo lt_h($plan['name'] ?? '이용 기간 만료'); ?></b>
          <?php if (!lt_is_super($member['mb_id']) && $lm['expire_date']) echo ' · '.lt_h($lm['expire_date']).'까지'; ?>
          <a class="lt-btn xs line" href="<?php echo LT_URL; ?>/plan.php" style="margin-left:6px">나의 요금제</a></td></tr>
      </table>
      <div class="lt-actions"><a class="lt-btn sm gray" href="<?php echo G5_BBS_URL; ?>/member_confirm.php?url=<?php echo urlencode(G5_BBS_URL.'/register_form.php'); ?>">회원정보·비밀번호 바꾸기</a>
        <?php if (!lt_is_super($member['mb_id'])) { ?><a class="lt-btn sm line" style="color:#d63c3c;border-color:#d63c3c" href="<?php echo G5_BBS_URL; ?>/member_confirm.php?url=member_leave.php" onclick="return confirm('회원 탈퇴할까요?\n탈퇴하면 카드 정기결제도 멈추고, 연결한 정보와 리드를 더 이상 쓸 수 없어요.')">회원 탈퇴</a><?php } ?></div>
    </div>

    <?php if (!lt_show_key($lm)) { ?>
    <div class="lt-card">
      <h2>알림톡 발송</h2>
      <p class="lt-muted"><?php echo lt_h(lt_key_hidden_msg()); ?></p>
      <div class="lt-actions"><a class="lt-btn sm line" href="<?php echo LT_URL; ?>/plan.php#notify">🔔 앱 알림 설정</a></div>
    </div>
    <?php } else { ?>
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="key">
      <h2>알림톡 API 연결 <?php echo $has_key ? '<span class="lt-badge green">연결됨</span>' : '<span class="lt-badge gray">연결 전</span>'; ?></h2>
      <p class="lt-muted">사용 중인 알림톡 발송 서비스에서 받은 API 키를 넣어 주세요. 알림톡은 내 계정으로 발송되고, 발송비도 그 서비스에서 결제돼요.</p>
      <label>API Key</label><input type="text" name="api_key" value="<?php echo lt_h($lm['solapi_key']); ?>" required>
      <label>API Secret <span class="hint"><?php echo $lm['solapi_secret'] ? '(저장되어 있어요 · 바꿀 때만 입력)' : ''; ?></span></label>
      <input type="password" name="api_secret" autocomplete="new-password" <?php echo $lm['solapi_secret'] ? '' : 'required'; ?>>
      <label>발신번호 <span class="hint">(선택 · 발송 서비스에 등록된 번호)</span></label>
      <input type="text" name="sender_from" value="<?php echo lt_h($lm['sender_from']); ?>" placeholder="010-0000-0000">
      <div class="lt-actions"><button class="lt-btn">저장하고 연결 확인</button>
        <?php if ($has_key) { ?><button class="lt-btn red" name="act" value="key_del" data-confirm="API 연결을 지울까요? 알림톡 발송이 멈춰요.">연결 지우기</button><?php } ?></div>
      <p class="lt-muted" style="margin-top:12px">키 발급 방법이 궁금하면 고객센터로 문의해 주세요. 리드톡 자체 발송 서비스도 준비하고 있어요.</p>
    </form>
    <?php } ?>
  </div>

  <?php $logs = sql_query("select * from lt_login_log where mb_id='{$mb}' and ok=1 order by id desc limit 8"); $otp_ready = lt_otp_ready(); ?>
  <div class="lt-grid c2" id="security" style="scroll-margin-top:80px">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="otp">
      <div class="lt-row"><h2 style="margin:0">🔐 2단계 인증</h2><label class="lt-sw"><input type="checkbox" name="otp_on" value="1" <?php echo !empty($lm['otp_on']) ? 'checked' : ''; ?> onchange="this.form.submit()" <?php echo !$otp_ready && empty($lm['otp_on']) ? 'disabled' : ''; ?>><i></i></label></div>
      <p class="lt-muted">켜 두면 처음 보는 기기에서 로그인할 때 <?php echo lt_otp_via() === 'mail' ? '가입 메일('.lt_h($member['mb_email'] ?: '메일 없음').')로' : '휴대폰('.lt_h(lt_phone_fmt($member['mb_hp']) ?: '번호 없음').') 카카오톡으로'; ?> 인증번호를 한 번 더 확인해요. 한 번 인증한 기기는 다시 묻지 않아요.<?php echo !$otp_ready ? '<br>· 지금은 준비 중이에요.' : ''; ?></p>
      <p class="lt-muted">새 기기에서 로그인하면 2단계 인증과 상관없이 알려 드려요. 앱을 깔았으면 앱으로, 아니면 메일로 가요.</p>
    </form>
    <div class="lt-card"><h2>최근 로그인</h2>
      <table class="lt-table"><?php $n = 0; while ($l = sql_fetch_array($logs)) { $n++; echo '<tr><td>'.substr($l['created_at'], 2, 14).'</td><td>'.lt_h(lt_ua_label($l['ua'])).'</td><td class="lt-muted">'.lt_h($l['ip']).'</td></tr>'; } if (!$n) echo '<tr><td class="lt-muted">기록이 없어요.</td></tr>'; ?></table>
      <p class="lt-muted" style="margin-top:8px">모르는 기록이 있으면 바로 <a href="<?php echo G5_BBS_URL; ?>/member_confirm.php?url=<?php echo urlencode(G5_BBS_URL.'/register_form.php'); ?>">비밀번호를 바꿔</a> 주세요.</p></div>
  </div>

  <?php if (lt_setting('wt_on') === '1' && !lt_is_app()) { $keys = sql_query("select * from lt_api_key where mb_id='{$mb}' and active=1 order by id desc"); $nk = json_decode((string)get_session('lt_api_new'), true); set_session('lt_api_new', ''); ?>
  <div class="lt-card lt-form" id="api" style="scroll-margin-top:80px">
    <div class="lt-row"><h2 style="margin:0">🧩 알림톡 API</h2><a class="lt-btn xs line" href="<?php echo LT_URL; ?>/developers.php">개발자 문서 →</a></div>
    <p class="lt-muted">내 프로그램·홈페이지에서 리드톡 알림톡을 보낼 수 있어요. 발송비는 충전금에서 1통 <?php echo number_format(lt_msg_price()); ?>원씩 빠져요.</p>
    <?php if ($nk) { ?><div class="lt-alert ok" style="word-break:break-all"><b>새 API 키</b><br>API Key: <code><?php echo lt_h($nk[0]); ?></code><br>API Secret: <code><?php echo lt_h($nk[1]); ?></code><br><b>⚠️ 시크릿은 다시 볼 수 없어요. 지금 복사해 두세요.</b></div><?php } ?>
    <table class="lt-table"><tr><th>이름</th><th>API Key</th><th>만든 날</th><th>마지막 사용</th><th></th></tr>
      <?php $n = 0; while ($k = sql_fetch_array($keys)) { $n++; ?>
      <tr><td><?php echo lt_h($k['name']); ?></td><td><code><?php echo lt_h($k['api_key']); ?></code></td><td><?php echo substr($k['created_at'], 0, 10); ?></td><td class="lt-muted"><?php echo $k['last_used'] ? substr($k['last_used'], 0, 16) : '-'; ?></td>
        <td style="white-space:nowrap"><form method="post" class="auto" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
          <button class="lt-btn xs gray" name="act" value="api_reissue" onclick="return confirm('키를 다시 만들까요? 예전 키는 바로 멈춰요.')">다시 만들기</button>
          <button class="lt-btn xs gray" name="act" value="api_del" onclick="return confirm('이 키를 지울까요?')">지우기</button></form></td></tr>
      <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">아직 API 키가 없어요.</td></tr>'; ?></table>
    <form method="post" style="margin-top:12px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="api_new">
      <div class="lt-row" style="gap:8px;justify-content:flex-start"><input type="text" name="name" placeholder="키 이름 (예: 우리 홈페이지)" style="max-width:260px"><button class="lt-btn">새 API 키 만들기</button></div>
      <label class="lt-toggle" style="margin-top:8px"><input type="checkbox" name="agree" value="1"><span class="lt-toggle-ui"></span><span><a href="<?php echo LT_URL; ?>/terms.php" target="_blank">이용약관</a>에 동의해요 · 사업자(또는 권한 있는 채널)로만 보내고, 광고·스팸은 보내지 않아요</span></label>
    </form>
  </div>
  <?php } ?>
</div>
<?php lt_tail();

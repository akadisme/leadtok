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
</div>
<?php lt_tail();

<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가
// 리드톡 로그인 화면 (로그인 유지 기본 켜짐 · 10년 동안 로그인 그대로)
include_once(G5_PATH.'/lt/_common.php');
add_stylesheet(lt_head_tags(), 0);
add_stylesheet('<link rel="stylesheet" href="'.$member_skin_url.'/lt_member.css?v='.@filemtime(__DIR__.'/lt_member.css').'">', 1);
$site = lt_setting('site_name', '리드톡');
?>
<div class="ltm-page">
  <div class="ltm-box">
    <a class="ltm-brand" href="<?php echo G5_URL; ?>/lt/?home=1"><img src="<?php echo G5_URL; ?>/lt/assets/icon/icon192.png" alt=""><?php echo lt_h($site); ?></a>
    <p class="ltm-lead">들어온 리드를 알림톡으로 바로 받아 보세요</p>

    <form name="flogin" action="<?php echo $login_action_url ?>" onsubmit="return flogin_submit(this);" method="post" class="ltm-card">
      <input type="hidden" name="url" value="<?php echo $login_url ?>">
      <label class="ltm-lb" for="login_id">아이디</label>
      <input type="text" name="mb_id" id="login_id" required class="ltm-in" maxLength="20" placeholder="아이디" autocomplete="username">
      <label class="ltm-lb" for="login_pw">비밀번호</label>
      <input type="password" name="mb_password" id="login_pw" required class="ltm-in" maxLength="20" placeholder="비밀번호" autocomplete="current-password">

      <div class="ltm-row">
        <label class="ltm-keep"><input type="checkbox" name="auto_login" id="login_auto_login" value="1" checked> 로그인 유지</label>
        <a href="<?php echo G5_BBS_URL ?>/password_lost.php">아이디·비밀번호 찾기</a>
      </div>
      <p class="ltm-keep-help">켜 두면 직접 로그아웃할 때까지 로그인이 풀리지 않아요. 카페 등 여럿이 쓰는 PC에서는 끄거나 <b>QR코드 로그인</b>을 써 주세요.</p>

      <button type="submit" class="ltm-btn">로그인</button>
    </form>
    <?php @include_once(get_social_skin_path().'/social_login.skin.php'); ?>

    <p class="ltm-join">아직 회원이 아니신가요? <a href="<?php echo G5_BBS_URL ?>/register.php">14일 무료로 시작하기 →</a></p>
  </div>
</div>
<script>
function flogin_submit(f)
{
    if ($(document.body).triggerHandler('login_sumit', [f, 'flogin']) !== false) return true;
    return false;
}
</script>

<?php include_once(__DIR__.'/pwshow.inc.php'); ?>

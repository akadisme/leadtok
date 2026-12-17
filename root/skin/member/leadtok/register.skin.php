<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가
// 리드톡 회원가입 약관 동의 (이용약관 · 개인정보처리방침 전문)
add_stylesheet('<link rel="stylesheet" href="'.$member_skin_url.'/lt_member.css?v='.@filemtime(__DIR__.'/lt_member.css').'">', 1);
?>
<div class="ltm-reg">
  <h1 class="ltm-h1">리드톡 회원가입</h1>
  <p class="ltm-sub">가입하면 <b>14일 동안 모든 기능을 무료</b>로 써 볼 수 있어요. 아래 약관을 읽고 동의해 주세요.</p>

  <form name="fregister" id="fregister" action="<?php echo $register_action_url ?>" onsubmit="return fregister_submit(this);" method="POST" autocomplete="off">
    <?php @include_once(get_social_skin_path().'/social_register.skin.php'); ?>

    <label class="ltm-all"><input type="checkbox" name="chk_all" id="chk_all"> <b>약관에 모두 동의합니다</b></label>

    <section class="ltm-term">
      <h2>(필수) 이용약관</h2>
      <div class="ltm-term-txt"><?php echo lt_terms_body(); ?></div>
      <label class="ltm-agree"><input type="checkbox" name="agree" value="1" id="agree11"> 이용약관에 동의합니다</label>
    </section>

    <section class="ltm-term">
      <h2>(필수) 개인정보 수집 및 이용</h2>
      <div class="ltm-term-txt"><?php echo lt_privacy_body(); ?></div>
      <label class="ltm-agree"><input type="checkbox" name="agree2" value="1" id="agree21"> 개인정보 수집 및 이용에 동의합니다</label>
    </section>

    <div class="ltm-btns">
      <a href="<?php echo G5_URL ?>/lt/?home=1" class="ltm-btn line">취소</a>
      <button type="submit" class="ltm-btn">동의하고 다음으로</button>
    </div>
  </form>
</div>
<script>
function fregister_submit(f)
{
    if (!f.agree.checked) { alert("이용약관에 동의해 주셔야 가입할 수 있어요."); f.agree.focus(); return false; }
    if (!f.agree2.checked) { alert("개인정보 수집 및 이용에 동의해 주셔야 가입할 수 있어요."); f.agree2.focus(); return false; }
    return true;
}
jQuery(function($){
    $("#chk_all").on('click', function(){ $("input[name^=agree]").prop('checked', this.checked); });
    $("input[name^=agree]").on('click', function(){ $("#chk_all").prop('checked', $("input[name^=agree]:checked").length === 2); });
});
</script>

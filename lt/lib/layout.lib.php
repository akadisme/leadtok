<?php
if (!defined('_GNUBOARD_')) exit;

function lt_head($title = '', $active = '')
{
    global $is_member, $is_admin, $member;
    $site = lt_setting('site_name', '리드톡');
    $menu = [
        'landing'=> ['🏠 홈페이지', LT_URL.'/?home=1'],
        'dash'   => ['대시보드', LT_URL.'/'],
        'leads'  => ['리드 목록', LT_URL.'/leads.php'],
        'forms'  => ['폼·발송 설정', LT_URL.'/forms.php'],
        'meta'   => ['메타 연결', LT_URL.'/connect.php'],
        'daangn' => ['당근 연결', LT_URL.'/daangn.php'],
        'kakao'  => ['알림톡', LT_URL.'/kakao.php'],
        'my'     => ['내 정보', LT_URL.'/my.php'],
        'plan'   => ['나의 요금제', LT_URL.'/plan.php'],
    ];
    ?><!doctype html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo lt_h(($title ? $title.' · ' : '').$site); ?></title>
<meta name="description" content="메타·당근 리드폼으로 들어온 소중한 고객 문의를 카카오 알림톡으로 바로 받아보는 리드톡">
<link rel="icon" href="<?php echo LT_URL; ?>/assets/icon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo LT_URL; ?>/assets/icon/icon192.png">
<link rel="apple-touch-icon" href="<?php echo LT_URL; ?>/assets/icon/apple-touch-icon.png">
<meta property="og:image" content="<?php echo LT_URL; ?>/assets/icon/icon512.png">
<link rel="stylesheet" href="<?php echo LT_URL; ?>/assets/lt.css?v=8">
<script src="<?php echo LT_URL; ?>/assets/lt.js?v=4"></script>
</head><body>
<header class="lt-top">
  <div class="lt-wrap lt-top-in">
    <a class="lt-logo" href="<?php echo LT_URL; ?>/"><img class="lt-logo-img" src="<?php echo LT_URL; ?>/assets/icon/icon192.png" alt=""><?php echo lt_h($site); ?></a>
    <?php if ($is_member) { ?>
    <button class="lt-menu-btn" onclick="document.body.classList.toggle('lt-open')">메뉴</button>
    <nav class="lt-nav">
      <?php foreach ($menu as $k => $m) { ?>
        <a href="<?php echo $m[1]; ?>" class="<?php echo $active === $k ? 'on' : ''; ?>"><?php echo $m[0]; ?></a>
      <?php } ?>
      <?php if ($is_admin === 'super') { ?><a href="<?php echo LT_URL; ?>/adm/" class="adm <?php echo $active === 'adm' ? 'on' : ''; ?>">관리자</a><?php } ?>
      <a href="<?php echo G5_BBS_URL; ?>/logout.php?url=<?php echo urlencode(LT_URL); ?>" class="out">로그아웃</a>
    </nav>
    <?php } else { ?>
    <nav class="lt-nav lt-nav-guest">
      <a href="<?php echo LT_URL; ?>/#price">요금</a>
      <a href="<?php echo LT_URL; ?>/guide.php">연결 안내</a>
      <a href="<?php echo G5_BBS_URL; ?>/login.php?url=<?php echo urlencode(LT_URL.'/'); ?>">로그인</a>
      <a class="lt-btn sm" href="<?php echo G5_BBS_URL; ?>/register.php">무료로 시작하기</a>
    </nav>
    <?php } ?>
  </div>
</header>
<main class="lt-main">
<?php
    if ($is_member && $active !== 'landing') {
        $lm = lt_member($member['mb_id']);
        if (lt_is_super($lm['mb_id'])) {
            // 최고관리자는 안내 띠 없음
        } elseif (!lt_member_active($lm)) {
            echo '<div class="lt-wrap"><div class="lt-alert warn">이용 기간이 끝났어요. 리드는 계속 저장되지만 알림톡은 보내지 않아요. <a href="'.LT_URL.'/plan.php">요금제 선택하기 →</a></div></div>';
        } elseif ($lm['plan'] === 'trial') {
            echo '<div class="lt-wrap"><div class="lt-alert info">무료 체험 중이에요 · '.lt_h($lm['expire_date']).'까지 (남은 '.max(0, lt_days_left($lm)).'일) <a href="'.LT_URL.'/plan.php">요금제 보기 →</a></div></div>';
        }
    }
    $f = lt_flash();
    if ($f) {
        $btns = '';
        foreach ((array)($f['l'] ?? []) as $txt => $url) $btns .= ' <a class="lt-btn xs" href="'.lt_h($url).'">'.lt_h($txt).' →</a>';
        echo '<div class="lt-wrap"><div class="lt-alert '.($f['t'] === 'err' ? 'err' : 'ok').'">'.nl2br(lt_h($f['m'])).$btns.'</div></div>';
    }
}

function lt_tail()
{
    $site = lt_setting('site_name', '리드톡');
    ?>
</main>
<footer class="lt-foot">
  <div class="lt-wrap">
    <div class="lt-foot-links">
      <a href="<?php echo LT_URL; ?>/terms.php">이용약관</a>
      <a href="<?php echo LT_URL; ?>/privacy.php"><b>개인정보처리방침</b></a>
      <a href="<?php echo LT_URL; ?>/data_deletion.php">데이터 삭제 안내</a>
      <a href="<?php echo LT_URL; ?>/guide.php">연결 안내</a>
    </div>
    <?php
    $parts1 = array_filter([lt_setting('company_name', '(주)금와'), lt_setting('company_ceo') ? '대표 '.lt_setting('company_ceo') : '',
                            lt_setting('company_bizno') ? '사업자등록번호 '.lt_setting('company_bizno') : '']);
    $parts2 = array_filter([lt_setting('company_addr'), lt_setting('company_tel') ? '고객센터 '.lt_setting('company_tel') : '', lt_setting('company_email')]);
    ?>
    <p><?php echo lt_h(implode(' · ', $parts1)); ?><?php if ($parts2) echo '<br>'.lt_h(implode(' · ', $parts2)); ?></p>
    <p class="cp">© <?php echo date('Y'); ?> <?php echo lt_h($site); ?></p>
  </div>
</footer>
<script>
document.querySelectorAll('[data-confirm]').forEach(function(el){
  el.addEventListener('click', function(e){ if(!confirm(el.getAttribute('data-confirm'))) e.preventDefault(); });
});
document.querySelectorAll('form[data-confirm-submit]').forEach(function(f){
  f.addEventListener('submit', function(e){ if(!confirm(f.getAttribute('data-confirm-submit'))) e.preventDefault(); });
});
</script>
</body></html>
<?php
}

function lt_badge($status)
{
    list($t, $c) = lt_status_label($status);
    return '<span class="lt-badge '.$c.'">'.lt_h($t).'</span>';
}

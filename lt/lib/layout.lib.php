<?php
if (!defined('_GNUBOARD_')) exit;

/** <head> 안에 들어갈 파비콘·CSS (그누보드 테마에서도 씀) */
function lt_head_tags()
{
    return '<link rel="icon" href="'.LT_URL.'/assets/icon/favicon.ico" sizes="any">'
        .'<link rel="icon" type="image/png" sizes="192x192" href="'.LT_URL.'/assets/icon/icon192.png">'
        .'<link rel="apple-touch-icon" href="'.LT_URL.'/assets/icon/apple-touch-icon.png">'
        .'<meta property="og:image" content="'.LT_URL.'/assets/icon/icon512.png">'
        .'<link rel="stylesheet" href="'.LT_URL.'/assets/lt.css?v=31">';
}

function lt_head($title = '', $active = '')
{
    $site = lt_setting('site_name', '리드톡');
    ?><!doctype html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo lt_h(($title ? $title.' · ' : '').$site); ?></title>
<?php echo lt_seo_tags($title); ?>
<?php echo lt_head_tags(); ?>
<script src="<?php echo LT_URL; ?>/assets/lt.js?v=10"></script>
</head><body>
<?php
    lt_top_nav($active);
    echo '<main class="lt-main">';
    lt_notice_bars($active);
}

/** 맨 위 로고·메뉴 */
function lt_top_nav($active = '')
{
    global $is_member, $is_admin, $member;
    $site = lt_setting('site_name', '리드톡');
    $menu = [
        'landing'=> ['🏠 홈페이지', LT_URL.'/?home=1'],
        'dash'   => ['대시보드', LT_URL.'/'],
        'kakao'  => ['알림톡', LT_URL.'/kakao.php'],
        'meta'   => ['메타 연결', LT_URL.'/connect.php'],
        'daangn' => ['당근 연결', LT_URL.'/daangn.php'],
        'forms'  => ['폼·발송 설정', LT_URL.'/forms.php'],
        'leads'  => ['리드 목록', LT_URL.'/leads.php'],
        'my'     => ['내 정보', LT_URL.'/my.php'],
        'plan'   => ['나의 요금제', LT_URL.'/plan.php'],
    ];
    if ($is_member && lt_setting('wt_on') === '1') { // 딜러사 알림톡이 켜지면: 발송 콘솔 · 충전금
        $menu = array_slice($menu, 0, 3, true) + ['mdash' => ['발송·통계', LT_URL.'/msg/']] + array_slice($menu, 3, null, true);
        $menu['wallet'] = ['충전금', LT_URL.'/wallet.php'];
    }
    $need = ($is_admin === 'super' && function_exists('cd_chat_need_count')) ? cd_chat_need_count() : 0;
    // 앱: 새 버전이 있으면 메뉴 버튼과 메뉴에 N 표시
    $app_new = false;
    if ($is_member && lt_is_app()) { $al = lt_app_latest(); $app_new = $al['version'] !== '' && lt_ver_cmp(lt_app_version(), $al['version']) < 0; }
    ?>
<header class="lt-top">
  <div class="lt-wrap lt-top-in">
    <a class="lt-logo" href="<?php echo LT_URL; ?>/"><span class="lt-logo-wrap"><img class="lt-logo-img" src="<?php echo LT_URL; ?>/assets/icon/icon192.png" alt=""></span><?php echo lt_h($site); ?></a>
    <?php if ($is_member) { ?>
    <button class="lt-menu-btn" onclick="document.body.classList.toggle('lt-open')">메뉴<?php echo $app_new ? ' <span class="lt-badge red">N</span>' : ''; ?></button>
    <nav class="lt-nav">
      <?php foreach ($menu as $k => $m) { ?>
        <a href="<?php echo $m[1]; ?>" class="<?php echo $active === $k ? 'on' : ''; ?>"><?php echo $m[0]; ?></a>
      <?php } ?>
      <?php $unread = (int)sql_fetch("select count(*) c from lt_push_log where mb_id='".lt_esc($member['mb_id'])."' and read_at is null", false)['c']; ?>
      <a href="<?php echo LT_URL; ?>/app/inbox.php" class="<?php echo in_array($active, ['inbox', 'notify'], true) ? 'on' : ''; ?>" title="받은 알림">🔔<span class="lt-only-m"> 받은 알림</span><?php echo $unread ? ' <span class="lt-badge red">'.$unread.'</span>' : ''; ?></a>
      <?php if (lt_is_app()) { ?>
        <a href="leadtok://qr">📷 PC QR 로그인</a>
        <?php if ($app_new) { ?><a href="<?php echo LT_URL; ?>/app/" class="<?php echo $active === 'app' ? 'on' : ''; ?>">⬆️ 앱 업데이트 v<?php echo lt_h($al['version']); ?> <span class="lt-badge red">N</span></a>
        <?php } else { ?><a href="<?php echo LT_URL; ?>/app/" class="<?php echo $active === 'app' ? 'on' : ''; ?>">📱 앱 v<?php echo lt_h(lt_app_version()); ?> <span class="lt-muted" style="font-size:12px">최신</span></a><?php } ?>
      <?php } else { ?>
        <a href="<?php echo LT_URL; ?>/app/" class="<?php echo $active === 'app' ? 'on' : ''; ?>">📱 앱</a>
      <?php } ?>
      <?php if ($is_admin !== 'super' && function_exists('cd_chat_is_agent') && cd_chat_is_agent($member['mb_id'])) { ?><a href="<?php echo LT_URL; ?>/adm/chat.php" class="adm <?php echo $active === 'adm' ? 'on' : ''; ?>">💬 고객센터 답변</a><?php } ?>
      <?php if ($is_admin === 'super') { ?><a href="<?php echo LT_URL; ?>/adm/<?php echo $need ? 'chat.php' : ''; ?>" class="adm <?php echo $active === 'adm' ? 'on' : ''; ?>">관리자<?php echo $need ? ' <span class="lt-badge red">💬 '.$need.'</span>' : ''; ?></a><?php } ?>
      <a href="<?php echo G5_BBS_URL; ?>/logout.php?url=<?php echo urlencode(lt_is_app() ? '/bbs/login.php?url=%2Flt%2F' : '/lt/'); ?>" class="out">로그아웃</a>
    </nav>
    <?php } else { ?>
    <nav class="lt-nav lt-nav-guest">
      <a href="<?php echo LT_URL; ?>/#price">요금</a>
      <a href="<?php echo LT_URL; ?>/guide.php">연결 안내</a>
      <a href="<?php echo LT_URL; ?>/help/">이용 안내</a>
      <?php if (!lt_is_app()) { ?><a href="<?php echo LT_URL; ?>/app/">📱 앱</a><?php } ?>
      <a class="lt-login" href="<?php echo G5_BBS_URL; ?>/login.php?url=<?php echo urlencode('/lt/'); ?>">로그인</a>
      <a class="lt-btn sm" href="<?php echo G5_BBS_URL; ?>/register.php">무료로 시작하기</a>
    </nav>
    <?php } ?>
  </div>
</header>
<?php
}

/** 체험·만료 안내 띠 + 저장 결과 알림 */
function lt_notice_bars($active = '')
{
    global $is_member, $member;
    if ($is_member && $active !== 'landing') {
        $bk = sql_fetch("select group_concat(page_name separator ', ') n from lt_fb_page where mb_id = '".lt_esc($member['mb_id'])."' and active = 1 and broken_at is not null", false);
        if (!empty($bk['n'])) echo '<div class="lt-wrap"><div class="lt-alert err">⚠️ <b>'.lt_h($bk['n']).'</b> 페이지의 메타 연결이 끊겨서 새 리드를 받을 수 없어요. <a class="lt-btn xs" href="'.LT_URL.'/connect.php">다시 연결하기 →</a></div></div>';
        $lm = lt_member($member['mb_id']);
        if (lt_is_super($lm['mb_id'])) {
            // 최고관리자는 안내 띠 없음
        } elseif (lt_new_plans()) { // 새 요금제: 베이직 리드 한도 · 충전금 띠
            if (function_exists('lt_release_held')) lt_release_held($lm['mb_id']); // 요금제를 올렸으면 보관 리드 꺼내기
            $pl = lt_member_plan($lm);
            $held = function_exists('lt_held_count') ? lt_held_count($lm['mb_id']) : 0;
            if ($held) echo '<div class="lt-wrap"><div class="lt-alert err">📦 이번 달 리드 구간을 넘어 보관 중인 리드가 <b>'.number_format($held).'건</b> 있어요. 요금제를 올리면 바로 리드 목록에 보여 드리고 밀린 알림톡도 보내요.'.(lt_is_app() ? '' : ' <a class="lt-btn xs" href="'.LT_URL.'/plan.php">요금제 보기 →</a>').'</div></div>';
            elseif ($pl && $pl['leads'] > 0) {
                $u = lt_month_lead_count($lm['mb_id']);
                $up = lt_is_app() ? '' : ' <a class="lt-btn xs" href="'.LT_URL.'/plan.php">요금제 보기 →</a>';
                if ($u >= $pl['leads']) echo '<div class="lt-wrap"><div class="lt-alert err">⛔ 이번 달 리드 '.number_format($pl['leads']).'건을 다 써서 지금부터 들어오는 리드는 보관만 하고 알림톡·앱 알림은 가지 않아요.'.$up.'</div></div>';
                elseif ($u >= (int)ceil($pl['leads'] * 0.9)) echo '<div class="lt-wrap"><div class="lt-alert warn">📈 이번 달 리드 '.number_format($u).' / '.number_format($pl['leads']).'건 · 다 차면 새 리드는 보관만 하고 알림톡·앱 알림은 멈춰요.'.$up.'</div></div>';
            }
            if (lt_setting('wt_on') === '1' && function_exists('lt_wallet_balance') && !lt_wallet_exempt($lm['mb_id']) && lt_wallet_balance($lm['mb_id']) < lt_msg_price() && $active !== 'wallet'
                && sql_fetch("select id from lt_source where mb_id='".lt_esc($lm['mb_id'])."' and active=1 and template_id like 'wt:%' limit 1"))
                echo '<div class="lt-wrap"><div class="lt-alert err">⛔ 충전금이 없어서 알림톡을 보내지 못하고 있어요. 리드는 계속 저장돼요.'.(lt_is_app() ? '' : ' <a class="lt-btn xs" href="'.LT_URL.'/wallet.php">충전하기 →</a>').'</div></div>';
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
    echo '</main>';
    lt_footer();
    ?>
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

/** 아래 회사 정보 + 💬 고객센터 + [↩ 관리자] (그누보드 테마에서도 씀) */
function lt_footer()
{
    $site = lt_setting('site_name', '리드톡');
    ?>
<footer class="lt-foot">
  <div class="lt-wrap">
    <div class="lt-foot-links">
      <a href="<?php echo LT_URL; ?>/terms.php">이용약관</a>
      <a href="<?php echo LT_URL; ?>/privacy.php"><b>개인정보처리방침</b></a>
      <a href="<?php echo LT_URL; ?>/data_deletion.php">데이터 삭제 안내</a>
      <a href="<?php echo LT_URL; ?>/guide.php">연결 안내</a>
      <a href="<?php echo LT_URL; ?>/help/">이용 안내</a>
      <a href="<?php echo LT_URL; ?>/app/">📱 <?php echo lt_is_app() ? '앱 v'.lt_h(lt_app_version()) : '앱 받기'; ?></a>
    </div>
    <?php
    $parts1 = array_filter([lt_setting('company_name', '(주)금와'), lt_setting('company_ceo') ? '대표 '.lt_setting('company_ceo') : '',
                            lt_setting('company_bizno') ? '사업자등록번호 '.lt_setting('company_bizno') : '']);
    $parts2 = array_filter([lt_setting('company_addr'), lt_setting('company_tel') ? '고객센터 '.lt_setting('company_tel') : '', lt_setting('company_email'),
                            lt_setting('company_mailorder') ? '통신판매업신고 '.lt_setting('company_mailorder') : '']);
    ?>
    <p><?php echo lt_h(implode(' · ', $parts1)); ?><?php if ($parts2) echo '<br>'.lt_h(implode(' · ', $parts2)); ?></p>
    <p class="cp">© <?php echo date('Y'); ?> <?php echo lt_h($site); ?></p>
  </div>
</footer>
<?php
    if (function_exists('cd_chat_widget')) echo cd_chat_widget();
    if (function_exists('lt_la_back_button')) echo lt_la_back_button();
}

function lt_badge($status)
{
    list($t, $c) = lt_status_label($status);
    return '<span class="lt-badge '.$c.'">'.lt_h($t).'</span>';
}

/** 관리자 → 회원 아이디로 로그인용 열쇠 */
function lt_la_token()
{
    $t = get_session('lt_la_tok');
    if (!$t) { $t = bin2hex(random_bytes(16)); set_session('lt_la_tok', $t); }
    return $t;
}

/** 회원 아이디로 보는 중: 회원 화면 그대로 + 왼쪽 아래 작은 [↩ 관리자] 버튼만 (관리자 본인 브라우저에만 보여요) */
function lt_la_back_button()
{
    global $member;
    $back = get_session('lt_la_admin');
    if (!$back || empty($member['mb_id'])) return '';
    return '<a href="'.LT_URL.'/adm/login_as.php?back=1" title="관리자로 돌아가기" style="position:fixed;left:12px;bottom:12px;z-index:9998;background:rgba(31,51,84,.85);color:#fff;border-radius:999px;padding:7px 12px;font:700 12.5px/1 Pretendard,sans-serif;text-decoration:none;box-shadow:0 4px 12px rgba(0,0,0,.2)">↩ 관리자</a>';
}

/**
 * 검색엔진·AI 검색용 태그 (설명 · 대표 주소 · 공유 미리보기 · 네이버/구글 소유 확인 · 구조화 정보)
 * 화면에서 lt_head() 전에 $GLOBALS['lt_seo'] = ['desc' => .., 'jsonld' => [..], 'noindex' => true] 로 바꿀 수 있어요
 */
function lt_seo_tags($title = '')
{
    global $config;
    $seo = $GLOBALS['lt_seo'] ?? [];
    $site = lt_setting('site_name', '리드톡');
    $desc = $seo['desc'] ?? '메타(페이스북·인스타그램)와 당근 리드폼으로 들어온 소중한 고객 문의를 담당자 카카오톡 알림톡으로 바로 받아보는 리드톡. 담당자 순번 배정, 리드 목록, '.(lt_new_plans() ? '월 리드 '.number_format(lt_tier_free()).'건까지 무료' : '14일 무료 체험').'.';
    $base = rtrim(G5_URL, '/');
    $path = strtok((string)($_SERVER['REQUEST_URI'] ?? '/lt/'), '?');
    $url = $seo['url'] ?? ($base.$path);
    $img = LT_URL.'/assets/icon/icon512.png';
    $t = ($title ? $title.' · ' : '').$site;
    $h = '<meta name="description" content="'.lt_h($desc).'">'
       .'<link rel="canonical" href="'.lt_h($url).'">'
       .'<meta property="og:type" content="'.(!empty($seo['article']) ? 'article' : 'website').'">'
       .'<meta property="og:site_name" content="'.lt_h($site).'">'
       .'<meta property="og:title" content="'.lt_h($t).'">'
       .'<meta property="og:description" content="'.lt_h($desc).'">'
       .'<meta property="og:url" content="'.lt_h($url).'">'
       .'<meta property="og:locale" content="ko_KR">'
       .'<meta name="twitter:card" content="summary">'
       .'<meta name="twitter:title" content="'.lt_h($t).'"><meta name="twitter:description" content="'.lt_h($desc).'">'
       .'<link rel="alternate" type="application/rss+xml" title="리드톡 이용 안내" href="'.LT_URL.'/help/rss.php">';
    if (!empty($seo['noindex'])) $h .= '<meta name="robots" content="noindex,nofollow">';
    // 그누보드 관리자 > 기본환경설정 > 추가 메타태그 (네이버·구글 소유 확인 태그를 여기에 넣어요)
    if (!empty($config['cf_add_meta'])) $h .= "\n".$config['cf_add_meta']."\n";
    foreach ((array)($seo['jsonld'] ?? []) as $j) {
        $h .= '<script type="application/ld+json">'.json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'</script>';
    }
    return $h;
}

/** 이용 안내 카드 위 그림 (글만 있으면 휴대폰에서 심심해서) */
function lt_help_shot($slug)
{
    $m = [
        'meta-leadform-kakao' => '<div class="ms-fb">f&nbsp; 페이스북으로 연결하기</div><div class="ms-kakao"><b>💬 알림톡 도착</b>고객명 홍길동 · 010-1234-5678<br>문의내용 · 84㎡ 분양가표 받고 싶어요</div>',
        'daangn-leadform-alert' => '<div class="ms-sheet"><div class="h"><span>응답 일시</span><span>이름</span><span>연락처</span></div><div class="new"><span>03-02 14:31</span><span>이바다</span><span>010-****</span></div></div><div class="ms-tag">🥕 새 문의 → 카톡 알림톡 발송</div>',
        'leads-round-robin' => '<div class="ms-rr"><div class="p">1<br><small>박팀장</small></div><span>→</span><div class="p">2<br><small>이실장</small></div><span>→</span><div class="p">3<br><small>최대리</small></div></div><div class="ms-tag">👑 관리자에게는 매번 함께</div>',
        'alimtalk-template-for-leads' => '<div class="ms-tpl">상담 문의가 도착했어요<br>고객명: <em>#{고객명}</em><br>연락처: <em>#{연락처}</em><br>문의내용: <em>#{문의내용}</em></div>',
        'meta-leads-not-coming' => '<div class="ms-st"><div>웹훅 연결 <span class="lt-badge green">정상</span></div><div>페이지 권한 <span class="lt-badge red">다시 연결</span></div><div>리드 접근 <span class="lt-badge green">정상</span></div></div>',
        'fast-lead-response' => '<div class="ms-time"><b>⏱ 5분</b><span>안에 전화하면<br>통화 연결이 훨씬 잘 돼요</span></div>',
    ];
    return isset($m[$slug]) ? '<div class="lp-shot lt-help-shot">'.$m[$slug].'</div>' : '';
}

/** 새 요금제: "월 구독료에 포함된 것" 표 (요금제 화면 맨 위 · 메인) */
function lt_included_table_html()
{
    $rows = [
        ['🔗 메타 리드폼 자동 연결', '페이스북으로 한 번 로그인하면 페이지·양식을 불러와 바로 연결', '메이크(Make) 가입 + 시나리오 직접 만들기 + 웹훅 설정'],
        ['🥕 당근 리드폼 연결', '구글 시트만 공유하면 5분마다 자동으로 확인', '시트 감시 시나리오 따로 만들기'],
        ['📝 내 카카오 채널로 알림톡', '내 채널 이름으로 발송, 템플릿 등록 화면 제공, 리드 정보 자동 입력', '솔라피 따로 가입·충전 + 메이크로 직접 연결'],
        ['👥 담당자 배정', '리드 1건마다 담당자에게 차례로 + 관리자는 항상 함께', '순번 계산 시나리오 직접 만들기'],
        ['📋 리드 목록 · 엑셀', '들어온 리드를 한곳에서 보고 엑셀로 받기', '시트에 따로 모으기'],
        ['🔔 리드 접수 앱 알림', '새 리드가 오면 휴대폰 앱으로 바로 알림', '없음'],
        ['🏢 여러 페이지 연결', '페이지 개수 제한 없음 · 요금은 한 달 리드 건수로만', '페이지마다 시나리오 따로'],
    ];
    ob_start(); ?>
<div class="lt-card lt-incl">
  <h2 style="margin-top:0"><?php echo function_exists('lt_new_plans') && lt_new_plans() ? '구독료 없이 무료로 들어 있는 것' : '월 구독료에 포함된 것'; ?></h2>
  <p class="lt-muted" style="margin-top:-4px">알림톡은 충전금에서 1통 <?php echo number_format(function_exists('lt_msg_price') ? lt_msg_price() : 13); ?>원씩 빠져요</p>
  <div class="lt-scroll"><table class="lt-table">
    <tr><th>기능</th><th style="color:var(--pri-d)">리드톡</th><th>따로 하면</th></tr>
    <?php foreach ($rows as $r) echo '<tr><td style="white-space:nowrap"><b>'.$r[0].'</b></td><td>'.lt_h($r[1]).'</td><td class="lt-muted">'.lt_h($r[2]).'</td></tr>'; ?>
  </table></div>
</div>
<?php return ob_get_clean();
}

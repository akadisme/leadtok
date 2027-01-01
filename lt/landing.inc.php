<?php
if (!defined('_GNUBOARD_')) exit;
$plans = lt_plans();
$days = (int)lt_setting('trial_days', 14);
$np = lt_new_plans();
$trial_txt = $np ? '무료로 시작' : $days.'일 무료 체험';
// 검색엔진·AI 검색용 구조화 정보 (서비스 · 요금 · 자주 묻는 질문)
$lp_faq = [
    lt_new_plans() ? ['카카오 알림톡을 쓰려면 무엇이 필요한가요?', '충전만 하면 돼요. 내 카카오 채널이 있으면 리드톡에서 바로 연결하고 템플릿을 등록할 수 있고, 채널이 없으면 리드톡 기본 채널로 보낼 수 있어요. 1통 '.lt_msg_price().'원이에요.']
                   : ['카카오 알림톡을 쓰려면 무엇이 필요한가요?', '내 카카오톡 채널과 알림톡 발송 API 키가 필요해요. [내 정보]에 API 키를 넣으면 채널 연결과 템플릿 등록은 리드톡 화면에서 바로 할 수 있어요.'],
    ['메타 리드폼은 어떻게 연결하나요?', '[페이스북 연결] 버튼을 눌러 로그인하고 페이지를 고르면 끝이에요. 메타 화면에서 따로 설정할 것이 없어요.'],
    ['당근 리드폼도 되나요?', '당근 리드폼은 구글 시트로 쌓이기 때문에, 그 시트를 리드톡 안내 이메일로 공유하고 주소를 붙여넣으면 몇 분마다 새 문의를 확인해 알림톡을 보내요.'],
    ['이용 기간이 끝나면 리드가 사라지나요?', '아니요. 리드는 계속 안전하게 저장되고, 알림톡 발송만 멈춰요. 요금제를 다시 고르면 바로 이어서 쓸 수 있어요.'],
];
$offers = [];
foreach ($plans as $p) $offers[] = ['@type' => 'Offer', 'name' => $p['name'], 'price' => (string)$p['price'], 'priceCurrency' => 'KRW', 'description' => $p['desc'].' (월 요금)'];
$GLOBALS['lt_seo'] = [
    'url' => rtrim(G5_URL, '/').'/lt/',
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => '리드톡', 'alternateName' => 'LeadTok',
         'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'url' => rtrim(G5_URL, '/').'/lt/', 'inLanguage' => 'ko-KR',
         'description' => '메타(페이스북·인스타그램)와 당근 리드폼으로 들어온 고객 문의를 담당자 카카오톡 알림톡으로 바로 보내 주는 서비스. 담당자 순번 배정, 리드 목록·엑셀, '.$trial_txt.'.',
         'offers' => $offers,
         'publisher' => ['@type' => 'Organization', 'name' => lt_setting('company_name', '(주)금와')]],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) { return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $lp_faq)],
    ],
];
lt_head('메타·당근 리드폼 카카오 알림톡 알림', 'landing');
?>
<section class="lp-hero">
  <div class="lt-wrap lp-hero-in">
    <div>
      <h1>메타(페이스북·인스타그램)와 당근 리드폼에 고객이 남긴 답변을 담당자 카카오톡으로 곧바로 전해 드려요. 빠른 연락이 계약으로 이어집니다.</h1>
      <p>광고로 들어온 소중한 고객 문의,<br>카카오 알림톡으로 바로 받아보세요</p>
      <div class="lt-row" style="gap:10px">
        <a class="lt-btn auto lp-cta" href="<?php echo G5_BBS_URL; ?>/register.php">🚀 <?php echo $days; ?>일 무료로 시작하기 <span class="arw">→</span></a>
        <a class="lt-btn line auto lp-cta2" href="<?php echo LT_URL; ?>/guide.php">📖 연결 방법 보기 <span class="arw">→</span></a>
      </div>
    </div>
    <div class="lt-kakao lp-float" style="margin:0 auto"><span class="lp-ping">1</span>
      <div class="bub"><div class="bub-h">알림톡 도착</div>
        <div class="bub-b">📩 새 상담 문의가 도착했어요

폼: 봄맞이 피부관리 이벤트
고객명: 김하늘
연락처: 010-1234-5678
접수일시: 2026-03-02 14:05

✅ 관심 시술: 수분 관리
✅ 방문 희망일: 이번 주 토요일</div>
        <div class="bub-btn">리드 목록 보기</div></div>
    </div>
  </div>
</section>

<section class="lp-sec">
  <div class="lt-wrap">
    <h2>버튼 몇 번이면 연결이 끝나요</h2>
    <p class="sub">어려운 설정 없이, 누구나 쉽게 쓰는 리드 알림 서비스</p>
    <div class="lt-grid c3">
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-fb">f&nbsp; 페이스북으로 연결하기</div>
          <div class="ms-list"><div><i class="on"></i>우리동네 피부과</div><div><i class="on"></i>봄맞이 이벤트 페이지</div><div><i></i>테스트 페이지</div></div></div><h3>페이스북 연결 버튼 한 번</h3>
        <p>페이지를 고르기만 하면 그 페이지의 모든 리드폼이 자동으로 불러와져요. 새로 만든 폼도 저절로 추가돼요.</p></div>
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-sheet"><div class="h"><span>응답 일시</span><span>이름</span><span>연락처</span></div>
            <div><span>03-02 14:05</span><span>김하늘</span><span>010-****</span></div><div class="new"><span>03-02 14:31</span><span>이바다</span><span>010-****</span></div></div>
          <div class="ms-tag">🥕 새 문의 1건 확인 → 알림톡 발송</div></div><h3>당근 리드도 함께</h3>
        <p>당근 리드폼이 쌓이는 구글 시트를 공유하고 주소만 붙여넣으면, 새 문의가 생길 때마다 알려 드려요.</p></div>
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-qa"><b>관심 시술은?</b><span class="chip on">수분 관리</span><span class="chip">리프팅</span>
            <b>방문 희망일</b><span class="txt">이번 주 토요일 오후</span></div></div><h3>질문·답변 그대로</h3>
        <p>선택형·단답형 질문과 고객의 답변이 폼에 적힌 그대로 보여요. 알림톡에도 원하는 항목만 골라 넣을 수 있어요.</p></div>
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-rr"><div class="p">1<br><small>박팀장</small></div><span>→</span><div class="p">2<br><small>이실장</small></div><span>→</span><div class="p">3<br><small>최대리</small></div></div>
          <div class="ms-tag">👑 관리자에게는 매번 함께</div></div><h3>담당자 순서대로 배정</h3>
        <p>문의가 몰려도 걱정 없어요. 담당자 1 → 2 → 3 순서로 공평하게 나눠 보내고, 관리자에게는 매번 함께 알려요.</p></div>
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-tpl">예약 문의가 도착했어요<br>고객명: <em>#{고객명}</em><br>연락처: <em>#{연락처}</em><br>희망일: <em>#{방문희망일}</em></div></div><h3>어떤 업종이든 내 문구로</h3>
        <p>병원 예약, 학원 상담, 매장 방문, 분양 상담까지. 내 카카오 채널로 직접 만든 템플릿을 그대로 써요.</p></div>
      <div class="lp-feat"><div class="lp-shot">
          <div class="ms-st"><div>상담 문의 알림 <span class="lt-badge green">승인</span></div><div>예약 안내 <span class="lt-badge blue">검수 중</span></div><div>방문 감사 <span class="lt-badge gray">등록됨</span></div></div></div><h3>템플릿 등록·검수도 여기서</h3>
        <p>카카오 채널 연결, 템플릿 작성, 검수 신청, 승인 확인까지 리드톡 화면 안에서 한 번에 할 수 있어요.</p></div>
    </div>
  </div>
</section>

<section class="lp-sec" id="price" style="background:#fff">
  <div class="lt-wrap">
    <h2>부담 없는 요금</h2>
    <p class="sub"><?php echo $np ? '월 리드 '.number_format(lt_tier_free()).'건까지 무료 · 페이지 무제한 · 알림톡은 1통 '.lt_msg_price().'원' : $days.'일 무료 체험 후 필요한 요금제를 골라 주세요 · 알림톡 발송비는 연결한 발송 서비스에서 따로 결제돼요'; ?></p>
    <?php if ($np) echo '<div style="margin-bottom:18px">'.lt_included_table_html().'</div>'; ?>
    <div class="lt-grid c<?php echo count($plans) >= 3 ? 3 : 2; ?>">
      <?php foreach ($plans as $k => $p) { ?>
      <div class="lp-price <?php echo $k === 'pro' ? 'best' : ''; ?>">
        <?php if ($k === 'pro') echo '<span class="lt-badge green">가장 많이 골라요</span>'; ?>
        <h3><?php echo lt_h($p['name']); ?></h3>
        <div class="won"><?php echo !empty($p['free']) ? '무료' : number_format($p['price']).'원<span class="lt-muted"> / 월</span>'; ?></div>
        <ul>
          <li><?php echo $p['forms'] ? '리드폼 '.$p['forms'].'개' : '리드폼 무제한'; ?></li>
          <li><?php echo $p['leads'] ? '월 리드 '.number_format($p['leads']).'건' : '리드 수 무제한'; ?></li>
          <li><?php echo $p['rr'] ? '담당자 순번 배정' : '담당자 1명 + 관리자'; ?></li>
          <li><?php echo $p['pages'] ? '페이스북 페이지 '.$p['pages'].'개' : '페이스북 페이지 무제한'; ?></li>
          <li><?php echo $p['excel'] ? '엑셀 받기' : '리드 목록 보기'; ?></li>
          <?php if ($np) echo '<li>'.($p['push'] ? '리드 접수 앱 알림' : '<span class="lt-muted">앱 알림 없음</span>').'</li>'; ?>
        </ul>
        <a class="lt-btn <?php echo $k === 'pro' ? '' : 'line'; ?>" href="<?php echo G5_BBS_URL; ?>/register.php">무료로 시작하기</a>
      </div>
      <?php } ?>
    </div>
  </div>
</section>

<section class="lp-sec lp-faq">
  <div class="lt-wrap" style="max-width:820px">
    <h2>자주 묻는 질문</h2>
    <p class="sub">궁금한 점을 미리 정리했어요</p>
    <details><summary><span class="fq-ic">💬</span><span class="fq-q">카카오 알림톡을 쓰려면 무엇이 필요한가요?</span><i class="fq-arr"></i></summary>
      <p>내 카카오톡 채널과 알림톡 발송 API 키가 필요해요. [내 정보]에 API 키를 넣으면 채널 연결과 템플릿 등록은 리드톡 화면에서 바로 할 수 있어요.</p></details>
    <details><summary><span class="fq-ic">🔗</span><span class="fq-q">메타 리드폼은 어떻게 연결하나요?</span><i class="fq-arr"></i></summary>
      <p>[페이스북 연결] 버튼을 눌러 로그인하고 페이지를 고르면 끝이에요. 메타 화면에서 따로 설정할 것이 없어요.</p></details>
    <details><summary><span class="fq-ic">🥕</span><span class="fq-q">당근 리드폼도 되나요?</span><i class="fq-arr"></i></summary>
      <p>당근 리드폼은 구글 시트로 쌓이기 때문에, 그 시트를 리드톡 안내 이메일로 공유하고 주소를 붙여넣으면 몇 분마다 새 문의를 확인해 알림톡을 보내요.</p></details>
    <details><summary><span class="fq-ic">🗂️</span><span class="fq-q">이용 기간이 끝나면 리드가 사라지나요?</span><i class="fq-arr"></i></summary>
      <p>아니요. 리드는 계속 안전하게 저장되고, 알림톡 발송만 멈춰요. 요금제를 다시 고르면 바로 이어서 쓸 수 있어요.</p></details>
    <div class="fq-more">
      <div class="fq-bubbles"><span>궁금한 게 있어요!</span><span class="me">편하게 물어보세요 😊</span></div>
      <div><b>찾는 답이 없나요?</b><p>고객센터 채팅으로 물어보면 바로 답해 드려요.</p>
        <a class="lt-btn" href="?home=1&amp;chat=1" onclick="if(window.cdChatOpen){cdChatOpen();return false;}">💬 고객센터에 물어보기</a></div>
    </div>
  </div>
</section>

<section class="lp-sec">
  <div class="lt-wrap" style="max-width:820px">
    <h2>이용 안내</h2>
    <p class="sub">리드폼 알림을 더 잘 받는 방법을 정리했어요</p>
    <div class="lt-help-cards">
    <?php foreach (array_slice(include LT_PATH.'/help/articles.php', 0, 4, true) as $k => $a) { ?>
      <a class="lt-card lt-help-card" href="<?php echo LT_URL; ?>/help/<?php echo $k; ?>.php"><?php echo lt_help_shot($k); ?><b><?php echo lt_h($a['title']); ?></b><span><?php echo lt_h($a['desc']); ?></span></a>
    <?php } ?>
    </div>
    <p style="text-align:center;margin-top:14px"><a class="lt-btn line" href="<?php echo LT_URL; ?>/help/">이용 안내 모두 보기 →</a></p>
  </div>
</section>
<script>
// 칸이 화면에 들어오면 아래에서 부드럽게 나타나고, 한 번 반짝여요 (휴대폰에서도 살아 있게)
(function(){
  var els=document.querySelectorAll('.lp-feat,.lp-price,.lt-help-card');
  if(!('IntersectionObserver' in window)||window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  els.forEach(function(el,i){el.classList.add('lt-reveal');el.style.transitionDelay=(i%3)*90+'ms';});
  var io=new IntersectionObserver(function(es){es.forEach(function(e){
    if(!e.isIntersecting)return;var el=e.target;el.classList.add('in');io.unobserve(el);
    setTimeout(function(){el.style.transitionDelay='';el.classList.add('lt-shine');setTimeout(function(){el.classList.remove('lt-shine');},1000);},650);
  });},{threshold:.15});
  els.forEach(function(el){io.observe(el);});
})();
</script>
<?php lt_tail();

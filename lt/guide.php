<?php
include_once(__DIR__.'/_common.php');
lt_head('연결 안내', '');
?>
<div class="lt-wrap" style="max-width:860px">
  <h1 class="lt-h1">연결 안내</h1>
  <p class="lt-desc">처음 쓰시는 분도 차근차근 따라 하면 10분이면 끝나요.</p>

  <div class="lt-card"><h2>1. 알림톡 준비 (API 키 · 카카오 채널)</h2>
    <ol class="lt-steps">
      <li>사용 중인 알림톡 발송 서비스에서 <b>API Key와 API Secret</b>을 발급받아요. 발급 방법이 궁금하면 고객센터로 문의해 주세요.</li>
      <li>리드톡 <b>[내 정보] → 알림톡 API 연결</b>에 API Key와 Secret을 넣어요.</li>
      <li><b>[알림톡] → ① 카카오 채널</b>에서 채널 아이디와 관리자 휴대폰 번호를 넣고, 카카오톡으로 받은 인증번호로 연결해요.</li>
      <li><b>② 템플릿</b>에서 알림 문구를 만들고 검수를 신청해요. 보통 1~2 영업일이면 승인돼요.</li>
    </ol></div>

  <div class="lt-card"><h2>2. 메타 리드폼 연결</h2>
    <ol class="lt-steps">
      <li><b>[메타 광고 세팅] → [리드톡 로그인] → [메타 연결] → [페이스북으로 연결하기]</b>를 눌러요.</li>
      <li>페이스북 화면에서 <b>"모든 현재 및 향후 페이지에 옵트 인"</b>을 그대로 두고 <b>[계속]</b>, 권한 화면에서 <b>[저장]</b>을 눌러요. 나중에 새 페이지를 만들어도 다시 연결할 필요가 없어요.</li>
      <li>리드톡으로 돌아와 페이지를 체크하면 그 페이지의 리드폼이 모두 불러와져요.</li>
      <li>리드가 안 들어오면 <a href="https://business.facebook.com/settings/leads-accesses" target="_blank" rel="noopener"><b>메타 비즈니스 설정 ↗</b></a> → <b>연동 → 리드 액세스</b>에서 리드톡 앱이 허용됐는지 확인해 주세요.</li>
    </ol></div>

  <div class="lt-card"><h2>3. 당근 리드폼 연결</h2>
    <ol class="lt-steps">
      <li>당근 광고 리드폼이 쌓이는 <b>구글 시트</b>를 열어요.</li>
      <li><b>[공유]</b>를 눌러 [당근 연결] 화면에 보이는 이메일을 <b>뷰어</b>로 추가해요.</li>
      <li>시트 주소를 붙여넣고 [연결하기]를 누르면 끝! 몇 분마다 새 문의를 확인해요.</li>
    </ol></div>

  <div class="lt-card"><h2>4. 폼마다 발송 켜기</h2>
    <ol class="lt-steps">
      <li><b>[폼·발송 설정]</b>에서 폼의 [설정]을 눌러요.</li>
      <li>승인된 템플릿을 고르고, 템플릿의 #{변수}마다 넣을 값(고객명, 연락처, 특정 질문의 답변 등)을 골라요.</li>
      <li>관리자(항상 받음)와 담당자(순서대로 받음) 번호를 넣고 <b>[테스트 발송]</b>으로 확인한 뒤 <b>[저장하고 알림톡 켜기]</b>!</li>
    </ol></div>
</div>
<?php lt_tail();

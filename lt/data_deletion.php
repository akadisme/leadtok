<?php
include_once(__DIR__.'/_common.php');
lt_head('데이터 삭제 안내', '');
?>
<div class="lt-wrap" style="max-width:860px">
  <div class="lt-card" style="line-height:1.8">
  <h1 class="lt-h1">데이터 삭제 안내</h1>
  <p>리드톡에 저장된 페이스북 연결 정보와 리드 데이터는 아래 방법으로 언제든 지울 수 있어요.</p>
  <ol class="lt-steps">
    <li>리드톡에 로그인한 뒤 <b>[메타 연결]</b>에서 페이지의 <b>[연결 끊기]</b>를 누르면 페이지 접근 토큰 사용이 멈춰요.</li>
    <li>페이스북 <b>설정 → 보안 및 로그인 → 비즈니스 통합</b>에서 리드톡 앱을 삭제할 수도 있어요.</li>
    <li>저장된 리드와 연결 정보를 모두 지우려면 회원 탈퇴를 하거나, 아래 이메일로 아이디와 함께 삭제를 요청해 주세요. 확인 후 7일 안에 모두 지우고 알려 드려요.</li>
  </ol>
  <p>삭제 요청: <b><?php echo lt_h(lt_setting('company_email', '')); ?></b></p>
  </div>
</div>
<?php lt_tail();

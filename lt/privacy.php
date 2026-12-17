<?php
include_once(__DIR__.'/_common.php');
$co = lt_h(lt_setting('company_name', '(주)금와'));
$site = lt_h(lt_setting('site_name', '리드톡'));
$email = lt_h(lt_setting('company_email', ''));
$tel = lt_h(lt_setting('company_tel', ''));
$officer = lt_h(lt_setting('privacy_officer', lt_setting('company_ceo', '')));
lt_head('개인정보처리방침', '');
?>
<div class="lt-wrap" style="max-width:860px">
  <div class="lt-card" style="line-height:1.8">
  <h1 class="lt-h1">개인정보처리방침</h1>
  <p><?php echo $co; ?>(이하 "회사")는 <?php echo $site; ?> 서비스(이하 "서비스")를 운영하며, 개인정보 보호법 등 관련 법령을 지켜 이용자의 개인정보를 소중히 다룹니다.</p>

  <h3>1. 처리하는 개인정보</h3>
  <ul>
    <li>회원 정보: 아이디, 이름, 이메일, 휴대폰 번호, 접속 기록</li>
    <li>서비스 이용 정보: 연결한 페이스북 페이지 정보와 접근 토큰, 알림톡 발송 API 키, 연결한 구글 시트 주소</li>
    <li>리드 정보: 회원이 운영하는 메타(페이스북·인스타그램) 리드 광고 양식과 당근 리드폼에 고객이 남긴 답변(이름, 연락처, 질문별 답변 등)</li>
  </ul>

  <h3>2. 이용 목적</h3>
  <ul>
    <li>회원이 받은 리드를 회원의 관리 화면에 보여 주고, 회원이 지정한 번호로 카카오 알림톡을 보내기 위해</li>
    <li>회원 관리, 요금 결제 확인, 고객 문의 응대</li>
  </ul>
  <p>회사는 리드 정보를 회원의 서비스 이용 목적 외에는 쓰지 않으며, 광고나 다른 회원에게 제공하지 않습니다.</p>

  <h3>3. 메타(페이스북) 데이터 처리</h3>
  <p>서비스는 회원이 페이스북 로그인으로 허락한 범위 안에서만 페이지 목록, 리드 광고 양식, 리드 정보를 받아옵니다.
     받아온 정보는 회원의 리드 관리와 알림 발송에만 쓰며, 회원은 언제든 [메타 연결] 화면에서 연결을 끊을 수 있습니다.
     데이터 삭제 방법은 <a href="<?php echo LT_URL; ?>/data_deletion.php">데이터 삭제 안내</a>를 참고해 주세요.</p>

  <h3>4. 보관 기간과 파기</h3>
  <p>회원 탈퇴 또는 삭제 요청 시 지체 없이 파기합니다. 다만 관련 법령에 따라 보관이 필요한 정보(결제 기록 등)는 정해진 기간 동안 보관합니다.
     리드 정보는 회원이 삭제를 요청하거나 탈퇴하면 함께 파기합니다.</p>

  <h3>5. 처리 위탁 및 국외 이전</h3>
  <ul>
    <li>알림톡 발송 서비스 제공사 — 회원이 연결한 본인의 API 계정으로 발송되며, 수신 번호와 알림 내용이 전달됩니다.</li>
    <li>Amazon Web Services(서버 운영, 대한민국 서울 리전)</li>
    <li>Google(구글 시트 읽기, 당근 리드 연결 시)</li>
  </ul>

  <h3>6. 이용자의 권리</h3>
  <p>이용자는 언제든 자신의 개인정보를 조회·수정·삭제하거나 처리 정지를 요청할 수 있습니다. 아래 연락처로 요청해 주세요.</p>

  <h3>7. 안전성 확보 조치</h3>
  <p>접근 토큰과 API 비밀키는 암호화해 저장하며, 전 구간 https 암호화 통신을 사용합니다.</p>

  <h3>8. 개인정보 보호책임자</h3>
  <p>책임자: <?php echo $officer; ?> · 이메일: <?php echo $email; ?> · 전화: <?php echo $tel; ?></p>
  <p class="lt-muted">시행일: <?php echo lt_h(lt_setting('privacy_date', date('Y-m-d'))); ?></p>
  </div>
</div>
<?php lt_tail();

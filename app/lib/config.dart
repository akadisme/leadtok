// 앱 전체 설정값
const siteUrl = 'https://leadtok.kr';

/// 앱이 켜지면 처음 여는 화면 (로그인 전이면 로그인 화면으로 넘어가요)
const homeUrl = '$siteUrl/lt/leads.php';

/// 푸시 등록 · 버전 확인 주소 (리드톡 서버 안)
const apiBase = '$siteUrl/lt/app';

/// 받은 알림 · 알림 설정은 웹 화면이라 항목이 늘어도 앱 업데이트가 필요 없어요
const inboxUrl = '$siteUrl/lt/app/inbox.php';
const notifyUrl = '$siteUrl/lt/app/notify.php';

/// 홈페이지가 "앱에서 열렸는지" 알 수 있도록 붙이는 표시 (실제 버전은 설치된 앱에서 읽어요)
const appUserAgentName = 'LeadtokApp';

/// 앱 전용 링크 (leadtok://inbox, leadtok://settings, leadtok://qr)
const appScheme = 'leadtok';

const brand = 0xFF0E9F8E;

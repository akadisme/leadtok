<?php
// 리드톡 테이블 만들기 (설치 스크립트가 자동 실행) - php lt/install_tables.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
include_once(__DIR__.'/_common.php');

$sql = file_get_contents(__DIR__.'/sql/tables.sql');
foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
    sql_query($q, true);
}
// 업데이트로 추가된 칸
$col = sql_fetch("show columns from lt_member like 'auto_renew'");
if (!$col) sql_query("alter table lt_member add `auto_renew` tinyint NOT NULL DEFAULT 1 after `sender_from`");
$col = sql_fetch("show columns from lt_source like 'form_status'");
if (!$col) sql_query("alter table lt_source add `form_status` varchar(20) NOT NULL DEFAULT '' after `form_id`");
$col = sql_fetch("show columns from lt_source like 'form_created'");
if (!$col) sql_query("alter table lt_source add `form_created` datetime DEFAULT NULL after `form_status`");
// 이모티콘이 들어가도록 리드톡 표를 모두 utf8mb4 로
foreach (['lt_setting','lt_member','lt_fb_page','lt_source','lt_lead','lt_send_log','lt_order','lt_error'] as $t) {
    sql_query("alter table `{$t}` convert to character set utf8mb4 collate utf8mb4_unicode_ci", false);
}
$col = sql_fetch("show columns from lt_lead like 'campaign_name'");
if (!$col) sql_query("alter table lt_lead add `campaign_name` varchar(255) NOT NULL DEFAULT '' after `assigned`, add `adset_name` varchar(255) NOT NULL DEFAULT '' after `campaign_name`");
$col = sql_fetch("show columns from lt_member like 'hidden_tpls'");
if (!$col) sql_query("alter table lt_member add `hidden_tpls` text after `auto_renew`");
$col = sql_fetch("show columns from lt_lead like 'platform'");
if (!$col) sql_query("alter table lt_lead add `platform` varchar(20) NOT NULL DEFAULT '' after `adset_name`");
$col = sql_fetch("show columns from lt_member like 'all_platform'");
if (!$col) { // 문의내용 끝에 유입 경로 넣기 (운영자 계정만 켜 둠)
    sql_query("alter table lt_member add `all_platform` tinyint NOT NULL DEFAULT 0");
    if (!empty($config['cf_admin'])) sql_query("update lt_member set all_platform=1 where mb_id='".lt_esc($config['cf_admin'])."'");
}
$col = sql_fetch("show columns from lt_source like 'box'");
if (!$col) sql_query("alter table lt_source add `box` tinyint NOT NULL DEFAULT 0"); // 0 자동, 1 보관함, 2 사용 (메타 상태와 상관없이 보이기)
$col = sql_fetch("show columns from lt_fb_page like 'broken_at'");
if (!$col) sql_query("alter table lt_fb_page add `broken_at` datetime DEFAULT NULL, add `broken_msg` varchar(300) NOT NULL DEFAULT '', add `broken_sms_at` datetime DEFAULT NULL");
$col = sql_fetch("show columns from lt_member like 'tpl_recent'");
if (!$col) sql_query("alter table lt_member add `tpl_recent` text after `hidden_tpls`");

$col = sql_fetch("show columns from lt_member like 'show_key'");
if (!$col) { // 회원 자기 알림톡 키 쓰기 (기본 숨김 · 최고관리자만 보임) — 그누보드 회원 목록에서 켜고 끄기
    sql_query("alter table lt_member add `show_key` tinyint NOT NULL DEFAULT 0");
    if (!empty($config['cf_admin'])) sql_query("update lt_member set show_key=1 where mb_id='".lt_esc($config['cf_admin'])."'");
}
// 앱 푸시 항목 (없는 것만 추가 · 관리자가 바꾼 이름·설정은 그대로)
lt_push_seed();
// 카드 정기결제(빌링) 정보
$col = sql_fetch("show columns from lt_member like 'bill_key'");
if (!$col) sql_query("alter table lt_member add `bill_key` text, add `bill_card` varchar(60) NOT NULL DEFAULT '', add `bill_next` varchar(10) NOT NULL DEFAULT '', add `bill_fail` tinyint NOT NULL DEFAULT 0, add `bill_try` date DEFAULT NULL");
sql_query("update lt_member set bill_key='' where bill_key is null", false);
// 사이트 하단 사업자 정보 (비어 있을 때만 처음 한 번)
if (lt_setting('company_addr', '') === '') lt_setting_set('company_addr', '제주특별자치도 서귀포시 대정읍 에듀시티로 74 101동 101호');
if (lt_setting('company_mailorder', '') === '') lt_setting_set('company_mailorder', '2017-서울서초-1812');
// 앱 심사용 계정 (예시 데이터 · 처음 한 번만)
lt_review_seed();
// 상담 결과 문구 기본값이 바뀌면 예전 기본값 그대로 쓰는 양식도 새 문구로
if (function_exists('lt_fb_old_default') && sql_fetch("show columns from lt_source like 'fb_text'")) sql_query("update lt_source set fb_text='".lt_esc(lt_fb_default_text())."' where fb_text='".lt_esc(lt_fb_old_default())."'");
// 상담 결과 받기 (양식별 켜기·문구 / 리드별 링크·결과)
if (!sql_fetch("show columns from lt_source like 'fb_on'")) sql_query("alter table lt_source add `fb_on` tinyint NOT NULL DEFAULT 0, add `fb_text` text");
if (!sql_fetch("show columns from lt_source like 'fb_page'")) sql_query("alter table lt_source add `fb_page` text");
if (!sql_fetch("show columns from lt_lead like 'fb_token'")) sql_query("alter table lt_lead add `fb_token` varchar(16) NOT NULL DEFAULT '', add `fb_result` tinyint NOT NULL DEFAULT 0, add `fb_at` datetime DEFAULT NULL, add `fb_who` varchar(60) NOT NULL DEFAULT '', add KEY `fb_token` (`fb_token`)");
// 심사용 계정 이용 기간을 오늘부터 3주로 (이니시스 심사용 · 한 번만)
if (!lt_setting('review_exp_v2')) { sql_query("update lt_member set expire_date='".date('Y-m-d', strtotime('+21 days'))."' where mb_id='".LT_REVIEW_ID."'"); lt_setting_set('review_exp_v2', lt_now()); }

if (!lt_setting('meta_verify_token')) lt_setting_set('meta_verify_token', bin2hex(random_bytes(12)));
foreach (['site_name' => '리드톡', 'company_name' => '(주)금와', 'trial_days' => '14', 'price_basic' => '9900', 'price_pro' => '19800',
          'price_agency' => '49500', 'meta_graph_version' => 'v25.0', 'privacy_date' => date('Y-m-d')] as $k => $v) {
    if (lt_setting($k) === '') lt_setting_set($k, $v);
}
// 그누보드 화면 제목도 리드톡으로 (처음 한 번만)
if (!lt_setting('g5_title_v1')) {
    sql_query("update {$g5['config_table']} set cf_title = '".lt_esc(lt_setting('site_name', '리드톡'))."'");
    lt_setting_set('g5_title_v1', date('Y-m-d H:i:s'));
}
// 채팅 고객센터 표 (코디야와 같은 구조)
cd_chat_db();
// 고객센터 자주 묻는 질문은 일단 숨김 (지우지 않음 · 관리자 > 고객센터 채팅 > 자주 묻는 질문에서 다시 켤 수 있어요) — 한 번만
if (!lt_setting('chat_faq_hide_v1')) {
    sql_query("update lt_chat_faq set fq_use = 0");
    lt_setting_set('chat_faq_hide_v1', date('Y-m-d H:i:s'));
}
// 로그인·회원가입 화면을 리드톡 디자인으로 (리드톡 테마 · 리드톡 회원 스킨 · 휴대폰 번호 받기) — 처음 한 번만
if (!lt_setting('g5_look_v1') && is_dir(G5_PATH.'/theme/leadtok') && is_dir(G5_PATH.'/skin/member/leadtok') && is_dir(G5_PATH.'/mobile/skin/member/leadtok')) {
    sql_query("update {$g5['config_table']} set cf_theme = 'leadtok', cf_member_skin = 'leadtok', cf_mobile_member_skin = 'leadtok', cf_use_hp = 1, cf_req_hp = 1");
    lt_setting_set('g5_look_v1', date('Y-m-d H:i:s'));
    echo "로그인·회원가입 화면을 리드톡 디자인으로 바꿨어요\n";
}
// 최고관리자는 이용 기간 무제한 (기간 만료·만료 알림·당근 수집 멈춤이 없게) — 매번 확인
if (!empty($config['cf_admin'])) {
    sql_query("update lt_member set expire_date = '2099-12-31', auto_renew = 0 where mb_id = '".lt_esc($config['cf_admin'])."' and (expire_date is null or expire_date < '2099-12-31')", false);
    sql_query("update lt_member set plan = 'agency' where mb_id = '".lt_esc($config['cf_admin'])."' and plan in ('none','trial','')", false);
}
// 알림톡 딜러사 발송: 양식별 채널·템플릿 / 회원별 발송 경로·2단계 인증
if (!sql_fetch("show columns from lt_source like 'tpl_ref'")) sql_query("alter table lt_source add `tpl_ref` varchar(40) NOT NULL DEFAULT ''");
if (!sql_fetch("show columns from lt_member like 'msg_via'")) {
    sql_query("alter table lt_member add `msg_via` varchar(8) NOT NULL DEFAULT '', add `otp_on` tinyint NOT NULL DEFAULT 0");
    // 최고관리자는 지금 쓰는 솔라피 그대로 (딜러사로 옮길 때 관리자 화면에서 바꿔요)
    if (!empty($config['cf_admin'])) sql_query("update lt_member set msg_via='solapi' where mb_id='".lt_esc($config['cf_admin'])."'");
}
// 알림톡 템플릿 4가지 모양(기본·강조표기·이미지·리스트) · 예약 발송용 추가 값
if (!sql_fetch("show columns from lt_tpl like 'image_url'"))
    sql_query("alter table lt_tpl add `image_name` varchar(200) NOT NULL DEFAULT '', add `image_url` varchar(500) NOT NULL DEFAULT '', add `header` varchar(50) NOT NULL DEFAULT '', add `highlight` text, add `item` text, add `security` tinyint NOT NULL DEFAULT 0");
if (!sql_fetch("show columns from lt_msg like 'xtra'")) sql_query("alter table lt_msg add `xtra` text");
echo "리드톡 테이블 준비 완료\n";

// 새 요금제 금액 바꾸기 (2026-12-31: 무료 페이지 2개 · 스탠다드 15,000원 페이지 5개 · 프로 49,800원 무제한) — 한 번만
if (lt_setting('plan_v3', '') === '') { lt_setting_set('price2_pro', '15000'); lt_setting_set('price2_agency', '49800'); lt_setting_set('plan_v3', lt_now()); }

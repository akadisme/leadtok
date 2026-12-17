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
$col = sql_fetch("show columns from lt_member like 'tpl_recent'");
if (!$col) sql_query("alter table lt_member add `tpl_recent` text after `hidden_tpls`");

if (!lt_setting('meta_verify_token')) lt_setting_set('meta_verify_token', bin2hex(random_bytes(12)));
foreach (['site_name' => '리드톡', 'company_name' => '(주)금와', 'trial_days' => '14', 'price_basic' => '9900', 'price_pro' => '19800',
          'price_agency' => '49500', 'meta_graph_version' => 'v25.0', 'privacy_date' => date('Y-m-d')] as $k => $v) {
    if (lt_setting($k) === '') lt_setting_set($k, $v);
}
echo "리드톡 테이블 준비 완료\n";

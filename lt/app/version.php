<?php
// 앱 업데이트 확인 (앱이 켜질 때)
include_once(__DIR__.'/_common.php');
$l = lt_app_latest();
lt_json([
    'latest' => $l['version'],
    'min' => lt_setting('app_min'),
    'force' => lt_setting('app_force') === '1',
    'notes' => lt_setting('app_notes'),
    'download_url' => LT_URL.'/app/',
    'store_url' => lt_setting('app_store_url'),
]);

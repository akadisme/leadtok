<?php
// 앱이 켜질 때 푸시 토큰 등록 (로그인 연결은 웹 화면 쿠키로: extend/a01_lt_app.extend.php)
include_once(__DIR__.'/_common.php');
$j = json_decode((string)file_get_contents('php://input'), true) ?: [];
$token = substr(preg_replace('/[^A-Za-z0-9:_\-]/', '', (string)($j['token'] ?? '')), 0, 255);
if (strlen($token) < 20) lt_json(['ok' => false, 'msg' => 'token']);
$pf = ($j['platform'] ?? '') === 'ios' ? 'ios' : 'android';
$ver = substr(preg_replace('/[^0-9.]/', '', (string)($j['app_version'] ?? '')), 0, 20);
sql_query("insert into lt_app_device set token='".lt_esc($token)."', platform='{$pf}', app_version='".lt_esc($ver)."', created_at='".lt_now()."', seen_at='".lt_now()."'
           on duplicate key update platform=values(platform), app_version=values(app_version), seen_at=values(seen_at)");
$d = sql_fetch("select id, mb_id from lt_app_device where token='".lt_esc($token)."'");
lt_json(['ok' => true, 'device_id' => (int)$d['id'], 'linked' => $d['mb_id'] !== '']);

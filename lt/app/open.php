<?php
// 알림을 눌렀을 때 읽음 표시
include_once(__DIR__.'/_common.php');
$j = json_decode((string)file_get_contents('php://input'), true) ?: [];
$token = (string)($j['token'] ?? ''); $nid = (int)($j['nid'] ?? 0);
$d = $token !== '' ? sql_fetch("select mb_id from lt_app_device where token='".lt_esc($token)."'") : null;
if ($d && $d['mb_id'] !== '' && $nid) sql_query("update lt_push_log set read_at='".lt_now()."' where id='{$nid}' and mb_id='".lt_esc($d['mb_id'])."' and read_at is null");
lt_json(['ok' => true]);

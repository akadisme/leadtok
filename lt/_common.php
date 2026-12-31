<?php
// 리드톡 공통 시작 파일 (그누보드 common.php 를 불러온 뒤 리드톡 라이브러리를 읽음)
if (PHP_SAPI === 'cli') {
    // 자동실행(cron)에서 그누보드를 쓰기 위한 최소 서버 값
    $_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST']   ?? 'leadtok.kr';
    $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'leadtok.kr';
    $_SERVER['SERVER_PORT'] = $_SERVER['SERVER_PORT'] ?? '443';
    $_SERVER['HTTPS']       = $_SERVER['HTTPS']       ?? 'on';
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/lt/cron/';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/lt/cron/run.php';
    $_SERVER['PHP_SELF']    = $_SERVER['PHP_SELF']    ?? '/lt/cron/run.php';
}
include_once(dirname(__DIR__).'/common.php');
// 이모티콘(4바이트 글자)이 ???? 로 깨지지 않도록 리드톡은 utf8mb4 로 DB 연결
if (function_exists('sql_set_charset') && !empty($g5['connect_db'])) sql_set_charset('utf8mb4', $g5['connect_db']);

define('LT_PATH', __DIR__);
define('LT_URL', G5_URL.'/lt');
if (file_exists(LT_PATH.'/config.php')) include_once(LT_PATH.'/config.php');
if (!defined('LT_ENC_KEY')) define('LT_ENC_KEY', 'leadtok-change-this-key');

include_once(LT_PATH.'/lib/lt.lib.php');
include_once(LT_PATH.'/lib/solapi.lib.php');
include_once(LT_PATH.'/lib/meta.lib.php');
include_once(LT_PATH.'/lib/gsheet.lib.php');
include_once(LT_PATH.'/lib/lead.lib.php');
include_once(LT_PATH.'/lib/push.lib.php');
include_once(LT_PATH.'/lib/review.inc.php');
include_once(LT_PATH.'/lib/inicis.lib.php');
include_once(LT_PATH.'/lib/wiset.lib.php');
include_once(LT_PATH.'/lib/wallet.lib.php');
include_once(LT_PATH.'/lib/msg.lib.php');
include_once(LT_PATH.'/lib/tpl_form.lib.php');
include_once(LT_PATH.'/lib/mail.lib.php');
include_once(LT_PATH.'/lib/secure.lib.php');
include_once(LT_PATH.'/lib/api.lib.php');
include_once(LT_PATH.'/lib/layout.lib.php');
include_once(LT_PATH.'/lib/chat.lib.php');
include_once(LT_PATH.'/lib/terms.lib.php');

// 새 기기 로그인 알림 (로그인 직후 리드톡 화면을 열 때 바로 보냄 · 놓친 건 자동실행이 보냄)
if (!empty($member['mb_id']) && PHP_SAPI !== 'cli') lt_login_alerts($member['mb_id']);

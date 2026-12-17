<?php
// 메타 리드 웹훅 받는 곳: https://리드톡주소/lt/webhook/meta.php
include_once(dirname(__DIR__).'/_common.php');

// 1) 메타 개발자 화면에서 '확인 및 저장' 누를 때 (GET 확인)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? '';
    $tok  = $_GET['hub_verify_token'] ?? '';
    $ch   = $_GET['hub_challenge'] ?? '';
    if ($mode === 'subscribe' && $tok !== '' && hash_equals((string)lt_setting('meta_verify_token'), stripslashes($tok))) {
        header('Content-Type: text/plain');
        echo preg_replace('/[^0-9A-Za-z_\-]/', '', stripslashes($ch));
        exit;
    }
    http_response_code(403);
    echo 'forbidden';
    exit;
}

// 2) 리드 도착 (POST)
$raw = file_get_contents('php://input');
if (!meta_verify_signature($raw)) {
    sql_query("insert into lt_error set kind='meta_sig', message='서명 확인 실패', created_at='".lt_now()."'");
    http_response_code(403);
    exit;
}
ignore_user_abort(true);
set_time_limit(60);
http_response_code(200);
echo 'OK';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

$data = json_decode($raw, true);
foreach (($data['entry'] ?? []) as $entry) {
    foreach (($entry['changes'] ?? []) as $ch) {
        if (($ch['field'] ?? '') !== 'leadgen') continue;
        $v = $ch['value'] ?? [];
        $page_id = (string)($v['page_id'] ?? ($entry['id'] ?? ''));
        $form_id = (string)($v['form_id'] ?? '');
        $lead_id = (string)($v['leadgen_id'] ?? '');
        if ($page_id && $form_id && $lead_id) lt_handle_meta_lead($page_id, $form_id, $lead_id);
    }
}

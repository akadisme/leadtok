<?php
/* =====================================================================
   리드톡 외부 API (솔라피와 같은 HMAC 방식)
   Authorization: HMAC-SHA256 apiKey={키}, date={ISO8601}, salt={임의 문자열 12~64자}, signature={hex(HMAC_SHA256(date+salt, 시크릿))}
   주소: https://leadtok.kr/lt/api/v1/...   응답: JSON (오류는 {errorCode, errorMessage} + HTTP 상태)
   ===================================================================== */
if (!defined('_GNUBOARD_')) exit;

function lt_api_key_new($mb_id, $name)
{
    $key = 'LTK'.strtoupper(bin2hex(random_bytes(8)));
    $sec = strtoupper(bin2hex(random_bytes(20)));
    sql_query("insert into lt_api_key set mb_id='".lt_esc($mb_id)."', api_key='{$key}', api_secret='".lt_esc(lt_enc($sec))."', name='".lt_esc(mb_substr($name, 0, 60))."', active=1, created_at='".lt_now()."'");
    return [$key, $sec];
}
function lt_api_out($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function lt_api_err($code, $msg, $http = 400) { lt_api_out(['errorCode' => $code, 'errorMessage' => $msg], $http); }

/** 인증 → 회원 아이디 */
function lt_api_auth()
{
    if (lt_setting('wt_on') !== '1') lt_api_err('ServiceUnavailable', '리드톡 알림톡 API를 준비하고 있어요.', 503);
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if ($h === '' && function_exists('getallheaders')) foreach (getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $h = $v;
    if (!preg_match('/^HMAC-SHA256\s+(.+)$/i', trim($h), $m)) lt_api_err('InvalidAuthorization', 'Authorization 헤더가 없거나 형식이 달라요. (HMAC-SHA256 apiKey=..., date=..., salt=..., signature=...)', 401);
    $p = [];
    foreach (explode(',', $m[1]) as $kv) { $kv = explode('=', trim($kv), 2); if (count($kv) === 2) $p[trim($kv[0])] = trim($kv[1]); }
    foreach (['apiKey', 'date', 'salt', 'signature'] as $k) if (empty($p[$k])) lt_api_err('InvalidAuthorization', $k.' 값이 없어요.', 401);
    $ts = strtotime($p['date']);
    if (!$ts || abs(time() - $ts) > 900) lt_api_err('SignatureDateExpired', 'date 가 서버 시간과 15분 넘게 차이 나요.', 401);
    if (!preg_match('/^[A-Za-z0-9_\-]{12,64}$/', $p['salt'])) lt_api_err('InvalidAuthorization', 'salt 는 영문·숫자 12~64자로 넣어 주세요.', 401);
    $k = sql_fetch("select * from lt_api_key where api_key='".lt_esc($p['apiKey'])."' and active=1");
    if (!$k) lt_api_err('InvalidApiKey', 'API 키가 없거나 꺼져 있어요.', 401);
    $exp = hash_hmac('sha256', $p['date'].$p['salt'], lt_dec($k['api_secret']));
    if (!hash_equals($exp, strtolower($p['signature']))) lt_api_err('SignatureDoesNotMatch', '서명이 맞지 않아요. date+salt 를 시크릿으로 HMAC-SHA256 해 주세요.', 401);
    // 같은 salt 다시 쓰기 막기 (15분)
    $nk = sha1($k['api_key'].'|'.$p['salt']);
    if (mt_rand(1, 50) === 1) sql_query("delete from lt_api_nonce where t < ".(time() - 1000));
    sql_query("insert ignore into lt_api_nonce set k='{$nk}', t='".time()."'");
    global $g5;
    if (mysqli_affected_rows($g5['connect_db']) < 1) lt_api_err('DuplicatedSignature', '이미 쓴 salt 예요. 요청마다 새 salt 를 만들어 주세요.', 401);
    sql_query("update lt_api_key set last_used='".lt_now()."' where id='".(int)$k['id']."'");
    $mb = get_member($k['mb_id']);
    if (!$mb || !empty($mb['mb_leave_date']) || !empty($mb['mb_intercept_date'])) lt_api_err('Forbidden', '쓸 수 없는 계정이에요.', 403);
    lt_member($k['mb_id']);
    return $k['mb_id'];
}
function lt_api_body()
{
    $raw = file_get_contents('php://input');
    $j = json_decode((string)$raw, true);
    if ($raw !== '' && !is_array($j)) lt_api_err('InvalidJSON', '요청 본문이 JSON 이 아니에요.');
    return is_array($j) ? $j : [];
}
function lt_api_method($allow) { $m = $_SERVER['REQUEST_METHOD'] ?? 'GET'; if (!in_array($m, (array)$allow, true)) lt_api_err('MethodNotAllowed', implode('/', (array)$allow).' 로 보내 주세요.', 405); return $m; }

function lt_api_tpl_out($t)
{
    return ['templateId' => (string)$t['id'], 'templateCode' => $t['code'], 'name' => $t['name'], 'shared' => $t['mb_id'] === '', 'channelId' => $t['mb_id'] === '' ? null : $t['sender_key'],
            'status' => ['APR' => 'APPROVED', 'REJ' => 'REJECTED', 'REQ' => 'INSPECTING', 'REG' => 'PENDING'][$t['insp']] ?? $t['insp'],
            'content' => $t['content'], 'emphasizeTitle' => $t['title'], 'emphasizeSubtitle' => $t['subtitle'], 'extra' => $t['extra'],
            'variables' => array_map(function ($v) { return '#{'.$v.'}'; }, lt_tpl_vars($t)), 'buttons' => lt_tpl_buttons($t),
            'dormant' => (bool)$t['dormant'], 'updatedAt' => $t['updated_at']];
}
function lt_api_group_out($g)
{
    return ['groupId' => $g['gid'], 'title' => $g['title'], 'source' => $g['src'], 'status' => strtoupper($g['status']), 'count' => ['total' => (int)$g['total'], 'success' => (int)$g['ok'], 'fail' => (int)$g['fail'], 'pending' => (int)$g['wait']],
            'amount' => (int)$g['cost'], 'scheduledDate' => $g['sched_at'], 'createdAt' => $g['created_at'], 'completedAt' => $g['done_at']];
}
function lt_api_msg_out($m)
{
    return ['messageId' => $m['cust_sn'], 'groupId' => $m['gid'], 'to' => $m['phone'], 'channelId' => $m['sender_key'], 'templateCode' => $m['tpl_code'],
            'status' => ['ok' => 'SUCCESS', 'fail' => 'FAILED', 'sent' => 'PENDING', 'wait' => 'SCHEDULED'][$m['status']] ?? $m['status'],
            'statusCode' => $m['alt'], 'reason' => $m['status'] === 'fail' ? $m['alt_msg'] : '', 'amount' => (int)$m['cost'], 'text' => $m['content'], 'createdAt' => $m['created_at'], 'completedAt' => $m['done_at']];
}

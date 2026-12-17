<?php
if (!defined('_GNUBOARD_')) exit;

/* 솔라피 API (회원 본인의 API 키로 호출) */

function sol_keys($lm)
{
    return [trim((string)($lm['solapi_key'] ?? '')), lt_dec($lm['solapi_secret'] ?? '')];
}

function sol_request($lm, $method, $path, $body = null, $query = null)
{
    list($key, $secret) = sol_keys($lm);
    if (!$key || !$secret) return ['ok' => false, 'code' => 0, 'msg' => '알림톡 API 키가 등록되지 않았어요. [내 정보]에서 넣어 주세요.', 'json' => null];

    $date = gmdate('Y-m-d\TH:i:s\Z');
    $salt = bin2hex(random_bytes(16));
    $sig  = hash_hmac('sha256', $date.$salt, $secret);
    $auth = "HMAC-SHA256 apiKey={$key}, date={$date}, salt={$salt}, signature={$sig}";

    $url = 'https://api.solapi.com/'.ltrim($path, '/');
    if ($query) $url .= '?'.http_build_query($query);
    $res = lt_http($method, $url, ['Authorization: '.$auth, 'Content-Type: application/json'],
                   $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE));

    $ok = $res['code'] >= 200 && $res['code'] < 300;
    $msg = '';
    if (!$ok) {
        $j = $res['json'];
        $msg = $j['errorMessage'] ?? ($j['message'] ?? ($res['error'] ?: ('HTTP '.$res['code'])));
    }
    return ['ok' => $ok, 'code' => $res['code'], 'msg' => $msg, 'json' => $res['json']];
}

/* ---- 발송 ---- */
function sol_send_alimtalk($lm, $to, $pfId, $templateId, $variables)
{
    $msg = [
        'to' => $to,
        'type' => 'ATA',
        'kakaoOptions' => [
            'pfId' => $pfId,
            'templateId' => $templateId,
            'variables' => (object)$variables,
            'disableSms' => true,
        ],
    ];
    $from = preg_replace('/[^0-9]/', '', (string)($lm['sender_from'] ?? ''));
    if ($from) $msg['from'] = $from;

    $r = sol_request($lm, 'POST', 'messages/v4/send', ['message' => $msg]);
    if ($r['ok']) {
        $sc = (string)($r['json']['statusCode'] ?? '2000');
        if ($sc !== '' && $sc[0] !== '2' && $sc !== '') {
            return ['ok' => false, 'msg' => $r['json']['statusMessage'] ?? ('상태코드 '.$sc)];
        }
        return ['ok' => true, 'msg' => ''];
    }
    return ['ok' => false, 'msg' => $r['msg']];
}

/* ---- 채널 ---- */
function sol_channels($lm)
{
    $r = sol_request($lm, 'GET', 'kakao/v2/channels', null, ['limit' => 100]);
    return $r['ok'] ? ($r['json']['channelList'] ?? []) : [];
}
function sol_channel_categories($lm)
{
    $r = sol_request($lm, 'GET', 'kakao/v2/channels/categories');
    return ($r['ok'] && is_array($r['json'])) ? $r['json'] : [];
}
function sol_channel_token($lm, $searchId, $phone)
{
    return sol_request($lm, 'POST', 'kakao/v2/channels/token', ['searchId' => $searchId, 'phoneNumber' => $phone]);
}
function sol_channel_create($lm, $searchId, $phone, $categoryCode, $token)
{
    return sol_request($lm, 'POST', 'kakao/v2/channels',
        ['searchId' => $searchId, 'phoneNumber' => $phone, 'categoryCode' => $categoryCode, 'token' => $token]);
}
function sol_channel_remove($lm, $channelId)
{
    return sol_request($lm, 'DELETE', 'kakao/v2/channels/'.rawurlencode($channelId));
}

/* ---- 템플릿 ---- */
function sol_templates($lm, $status = null)
{
    $q = ['limit' => 100];
    if ($status) $q['status'] = $status;
    $list = [];
    for ($i = 0; $i < 10; $i++) {
        $r = sol_request($lm, 'GET', 'kakao/v2/templates', null, $q);
        if (!$r['ok']) break;
        $list = array_merge($list, $r['json']['templateList'] ?? []);
        $next = $r['json']['nextKey'] ?? null;
        if (!$next) break;
        $q['startKey'] = $next;
    }
    return $list;
}
function sol_template($lm, $id)
{
    $r = sol_request($lm, 'GET', 'kakao/v2/templates/'.rawurlencode($id));
    return $r['ok'] ? $r['json'] : null;
}
function sol_template_categories($lm)
{
    $r = sol_request($lm, 'GET', 'kakao/v2/templates/categories');
    return ($r['ok'] && is_array($r['json'])) ? $r['json'] : [];
}
function sol_template_create($lm, $data)   { return sol_request($lm, 'POST', 'kakao/v2/templates', $data); }
function sol_template_update($lm, $id, $d) { return sol_request($lm, 'PUT', 'kakao/v2/templates/'.rawurlencode($id), $d); }
function sol_template_inspect($lm, $id, $comment = '')
{
    return sol_request($lm, 'PUT', 'kakao/v2/templates/'.rawurlencode($id).'/inspection', $comment !== '' ? ['comment' => $comment] : (object)[]);
}
function sol_template_inspect_cancel($lm, $id) { return sol_request($lm, 'PUT', 'kakao/v2/templates/'.rawurlencode($id).'/inspection/cancel'); }
function sol_template_delete($lm, $id)         { return sol_request($lm, 'DELETE', 'kakao/v2/templates/'.rawurlencode($id)); }

function sol_status_label($s)
{
    return ['PENDING' => '등록됨(검수 전)', 'INSPECTING' => '검수 중', 'APPROVED' => '승인', 'REJECTED' => '반려'][$s] ?? $s;
}

// 템플릿 본문에서 #{변수} 목록 뽑기
function sol_template_vars($content)
{
    preg_match_all('/#\{([^}]+)\}/u', (string)$content, $m);
    return array_values(array_unique($m[1]));
}
// 템플릿 전체에서 변수 (본문 + 강조제목 + 버튼 링크)
function sol_template_all_vars($tpl)
{
    $txt = ($tpl['content'] ?? '').' '.($tpl['emphasizeTitle'] ?? '').' '.($tpl['emphasizeSubtitle'] ?? '').' '.($tpl['extra'] ?? '');
    foreach (($tpl['buttons'] ?? []) as $b) {
        $txt .= ' '.($b['buttonName'] ?? '').' '.($b['linkMo'] ?? '').' '.($b['linkPc'] ?? '');
    }
    return sol_template_vars($txt);
}

/** 리드톡 운영자(최고관리자) 계정으로 문자 보내기 — 카카오 승인 없이 쓰는 안내용 (회원 연결 끊김 알림 등) */
function lt_ops_sms($to, $text)
{
    global $config;
    $lm = lt_member($config['cf_admin'], false);
    $from = preg_replace('/[^0-9]/', '', (string)($lm['sender_from'] ?? ''));
    if (empty($lm['solapi_key']) || $from === '') return ['ok' => false, 'msg' => '관리자 [내 정보]에 API 키와 발신번호가 있어야 문자를 보낼 수 있어요'];
    $r = sol_request($lm, 'POST', 'messages/v4/send', ['message' => ['to' => preg_replace('/[^0-9]/', '', $to), 'from' => $from, 'text' => $text]]);
    if ($r['ok']) {
        $sc = (string)($r['json']['statusCode'] ?? '2000');
        if ($sc !== '' && $sc[0] !== '2') return ['ok' => false, 'msg' => $r['json']['statusMessage'] ?? ('상태코드 '.$sc)];
        return ['ok' => true, 'msg' => ''];
    }
    return ['ok' => false, 'msg' => $r['msg']];
}

<?php
/* =====================================================================
   엠앤와이즈 wiseT 연결 (카카오 알림톡 공식 딜러사)
   - 발송·결과조회 : https://wt-api.carrym.com:8443/v3/A/{고객사ID}/messages|results  (Bearer 고객사KEY)
   - 발신프로필·템플릿 : https://wt-api.carrym.com:8445/api/v1|v3/{custGubun}/...
   - 딜러사 서버 주소는 공개 DNS 대신 정해진 IP로 붙어요(hosts 등록 대신 curl 이 직접 IP 지정)
   설정(관리자 > 설정 > 알림톡 딜러사): wt_id · wt_key(암호화) · wt_gubun · wt_group · wt_ip · 기본 채널 키
   ===================================================================== */
if (!defined('_GNUBOARD_')) exit;

define('LT_WT_HOST', 'wt-api.carrym.com');
define('LT_MSG_PRICE_DEFAULT', 13);

function lt_wt_conf()
{
    return [
        'id'    => trim(lt_setting('wt_id', '')),
        'key'   => lt_setting('wt_key', '') !== '' ? lt_dec(lt_setting('wt_key')) : '',
        'gubun' => trim(lt_setting('wt_gubun', '')),
        'group' => trim(lt_setting('wt_group', '')),
        'ip'    => trim(lt_setting('wt_ip', '182.162.100.234')) ?: '182.162.100.234',
        'fake'  => lt_setting('wt_fake', '0') === '1',   // 테스트: 딜러사에 보내지 않고 성공으로 처리
    ];
}
/** 발송 준비 됐는지 (안 됐으면 이유) */
function lt_wt_ready()
{
    $c = lt_wt_conf();
    if ($c['fake']) return '';
    if ($c['id'] === '' || $c['key'] === '') return '딜러사 고객사 ID·KEY가 아직 없어요.';
    return '';
}
function lt_wt_admin_ready()
{
    $c = lt_wt_conf();
    if ($c['fake']) return '';
    if ($c['gubun'] === '') return '딜러사 custGubun 값이 아직 없어요.';
    return '';
}
function lt_msg_price() { return max(1, (int)lt_setting('msg_price', LT_MSG_PRICE_DEFAULT)); }

/** 공통 HTTP (딜러사 IP로 직접 연결) */
function lt_wt_http($method, $port, $path, $headers, $body = null, $timeout = 20)
{
    $c = lt_wt_conf();
    $url = 'https://'.LT_WT_HOST.':'.$port.$path;
    $ch = curl_init();
    $opt = [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RESOLVE => [LT_WT_HOST.':'.$port.':'.$c['ip']],
    ];
    if ($body !== null) $opt[CURLOPT_POSTFIELDS] = $body;
    curl_setopt_array($ch, $opt);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $json = json_decode((string)$res, true);
    return ['code' => $code, 'body' => (string)$res, 'json' => is_array($json) ? $json : null, 'error' => $err];
}

/* ---------------- 발송 (8443) ---------------- */

/**
 * 알림톡 여러 건 보내기 (자동으로 30건씩 나눠요)
 * $msgs = [[custMsgSn, senderKey, phoneNum, templateCode, message, title?, button?(array), msgType?], ...]
 * 돌려줌: custMsgSn => ['sn'=>, 'code'=>AS|AF|RS|RF|EF..., 'alt'=>결과코드, 'msg'=>]
 */
function lt_wt_send($msgs)
{
    $c = lt_wt_conf();
    $out = [];
    if (!$msgs) return $out;
    if ($c['fake']) {
        foreach ($msgs as $m) {
            $bad = !preg_match('/^01[0-9]{8,9}$/', (string)$m['phoneNum']);
            $out[$m['custMsgSn']] = ['sn' => 'FAKE'.substr(md5($m['custMsgSn']), 0, 16), 'code' => $bad ? 'AF' : 'AS', 'alt' => $bad ? '3008' : '0000', 'msg' => $bad ? '전화번호 오류' : 'success (테스트)'];
        }
        return $out;
    }
    foreach (array_chunk($msgs, 30) as $chunk) {
        $body = [];
        foreach ($chunk as $m) {
            $row = ['custMsgSn' => (string)$m['custMsgSn'], 'senderKey' => (string)$m['senderKey'], 'phoneNum' => (string)$m['phoneNum'],
                    'templateCode' => (string)$m['templateCode'], 'message' => (string)$m['message']];
            if (!empty($m['title'])) $row['title'] = (string)$m['title'];
            if (!empty($m['button'])) $row['button'] = array_values($m['button']);
            if (!empty($m['msgType'])) $row['msgType'] = $m['msgType'];
            foreach (['header', 'itemHighlight', 'item'] as $xk) if (!empty($m[$xk])) $row[$xk] = $m[$xk]; // 리스트형
            $body[] = $row;
        }
        $r = lt_wt_http('POST', 8443, '/v3/A/'.rawurlencode($c['id']).'/messages',
            ['Content-Type: application/json; charset=utf-8', 'Authorization: Bearer '.$c['key']], json_encode($body, JSON_UNESCAPED_UNICODE), 30);
        $list = is_array($r['json']) ? (isset($r['json'][0]) ? $r['json'] : [$r['json']]) : [];
        $seen = [];
        foreach ($list as $x) {
            if (!is_array($x) || empty($x['custMsgSn'])) continue;
            $seen[$x['custMsgSn']] = 1;
            $out[$x['custMsgSn']] = ['sn' => (string)($x['sn'] ?? ''), 'code' => (string)($x['code'] ?? ''), 'alt' => (string)($x['altCode'] ?? ''),
                                     'msg' => (string)($x['altMsg'] ?? ($x['message'] ?? ''))];
        }
        foreach ($chunk as $m) {
            if (isset($seen[$m['custMsgSn']])) continue;
            $out[$m['custMsgSn']] = ['sn' => '', 'code' => 'EE', 'alt' => '', 'msg' => $r['error'] ?: ('딜러사 응답 오류 (HTTP '.$r['code'].')')];
        }
    }
    return $out;
}

/** 결과 조회 [[sn, custMsgSn], ...] → custMsgSn => [...] */
function lt_wt_results($pairs)
{
    $c = lt_wt_conf();
    $out = [];
    if (!$pairs || $c['fake']) return $out;
    foreach (array_chunk($pairs, 30) as $chunk) {
        $body = [];
        foreach ($chunk as $p) $body[] = ['sn' => (string)$p[0], 'custMsgSn' => (string)$p[1]];
        $r = lt_wt_http('POST', 8443, '/v3/A/'.rawurlencode($c['id']).'/results',
            ['Content-Type: application/json; charset=utf-8', 'Authorization: Bearer '.$c['key']], json_encode($body, JSON_UNESCAPED_UNICODE), 30);
        foreach ((array)($r['json'] ?? []) as $x) {
            if (!is_array($x) || empty($x['custMsgSn'])) continue;
            $out[$x['custMsgSn']] = ['sn' => (string)($x['sn'] ?? ''), 'code' => (string)($x['code'] ?? ''), 'alt' => (string)($x['altCode'] ?? ''),
                                     'msg' => (string)($x['altMsg'] ?? ''), 'done' => (string)($x['altRcptDtm'] ?? '')];
        }
    }
    return $out;
}

/* ---------------- 발신프로필·템플릿 (8445) ---------------- */

function lt_wt_admin($method, $ver, $path, $params = [], $files = null)
{
    $c = lt_wt_conf();
    if ($c['fake']) return lt_wt_fake_admin($method, $path, $params);
    if ($c['gubun'] === '') return ['ok' => false, 'code' => '0', 'msg' => '딜러사 설정(custGubun)이 아직 없어요. 관리자에게 문의해 주세요.', 'data' => null];
    $p = '/api/'.$ver.'/'.rawurlencode($c['gubun']).'/'.ltrim($path, '/');
    $headers = [];
    if ($c['key'] !== '') $headers[] = 'Authorization: Bearer '.$c['key'];
    if ($method === 'GET') {
        if ($params) $p .= '?'.http_build_query($params);
        $r = lt_wt_http('GET', 8445, $p, $headers);
    } elseif ($files !== null) {
        $r = lt_wt_http('POST', 8445, $p, $headers, array_merge(lt_wt_flat($params), $files));
    } else {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded; charset=utf-8';
        $r = lt_wt_http('POST', 8445, $p, $headers, lt_wt_form($params));
    }
    $j = $r['json'];
    $code = (string)($j['code'] ?? $r['code']);
    $ok = $code === '200';
    return ['ok' => $ok, 'code' => $code, 'msg' => $ok ? '' : lt_wt_code_msg($code, $j['message'] ?? ($r['error'] ?: '')), 'data' => $j['data'] ?? null, 'json' => $j];
}
/** 파일 보낼 때(multipart): buttons[0].name => 값 처럼 펼친 배열 */
function lt_wt_flat($params, $prefix = '')
{
    $out = [];
    foreach ($params as $k => $v) {
        $key = $prefix === '' ? $k : (is_int($k) ? $prefix.'['.$k.']' : $prefix.'.'.$k);
        if (is_array($v)) $out += lt_wt_flat($v, $key);
        elseif ($v === null) continue;
        else $out[$key] = is_bool($v) ? ($v ? 'true' : 'false') : (string)$v;
    }
    return $out;
}
/** buttons[0].name=.. 형태로 펼치기 */
function lt_wt_form($params, $prefix = '')
{
    $out = [];
    foreach ($params as $k => $v) {
        $key = $prefix === '' ? $k : (is_int($k) ? $prefix.'['.$k.']' : $prefix.'.'.$k);
        if (is_array($v)) { $s = lt_wt_form($v, $key); if ($s !== '') $out[] = $s; }
        elseif ($v === null) continue;
        else $out[] = rawurlencode($key).'='.rawurlencode(is_bool($v) ? ($v ? 'true' : 'false') : (string)$v);
    }
    return implode('&', $out);
}
function lt_wt_code_msg($code, $msg = '')
{
    $m = ['403' => '권한이 없어요', '405' => '입력값을 확인해 주세요', '504' => '같은 템플릿 코드가 이미 있어요', '505' => '같은 템플릿 이름이 이미 있어요',
          '506' => '템플릿 내용이 1,300자를 넘어요', '507' => '유효하지 않은 채널(발신프로필)이에요', '508' => '찾는 데이터가 없어요',
          '509' => '지금 상태에서는 할 수 없어요', '510' => '버튼 형식이 올바르지 않아요', '512' => '그룹에 넣을 수 없는 채널이에요',
          '514' => '카카오 비즈니스 인증이 필요한 채널이에요', '525' => '카테고리가 올바르지 않아요'];
    $base = $m[$code] ?? ('딜러사 오류 '.$code);
    if (in_array($code, ['801', '802', '803', '804', '805'], true)) $base = '이 채널은 등록이 차단된 상태예요';
    return $msg !== '' && $msg !== $base ? $base.' ('.$msg.')' : $base;
}

/* 발신프로필 */
function lt_wt_sender_token($yellowId, $phone) { return lt_wt_admin('GET', 'v1', 'sender/token', ['yellowId' => $yellowId, 'phoneNumber' => $phone]); }
function lt_wt_sender_create($token, $phone, $yellowId, $cat)
{
    return lt_wt_admin('POST', 'v3', 'sender/create', ['token' => $token, 'phoneNumber' => $phone, 'yellowId' => $yellowId, 'categoryCode' => $cat], []);
}
function lt_wt_sender_get($senderKey) { return lt_wt_admin('GET', 'v3', 'sender', ['senderKey' => $senderKey]); }
function lt_wt_sender_categories() { $r = lt_wt_admin('GET', 'v1', 'category/all'); return $r['ok'] ? (array)$r['data'] : []; }
function lt_wt_sender_recover($senderKey) { return lt_wt_admin('POST', 'v1', 'sender/recover', ['senderKey' => $senderKey]); }
function lt_wt_group_add($senderKey)
{
    $g = lt_wt_conf()['group'];
    if ($g === '') return ['ok' => false, 'code' => '0', 'msg' => '그룹키가 아직 없어요', 'data' => null];
    return lt_wt_admin('POST', 'v1', 'group/sender/add', ['groupKey' => $g, 'senderKey' => $senderKey]);
}

/* 템플릿 ($sk: 발신프로필키, $type: S 또는 G(그룹)) */
function lt_wt_tpl_create($sk, $type, $d) { return lt_wt_admin('POST', 'v1', 'template/create', array_merge(['senderKey' => $sk, 'senderKeyType' => $type], $d)); }
function lt_wt_tpl_update($sk, $type, $code, $d)
{
    $n = ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'newSenderKey' => $sk, 'newSenderKeyType' => $type];
    foreach ($d as $k => $v) $n[in_array($k, ['securityFlag', 'adultFlag', 'buttons', 'quickReplies'], true) ? $k : 'new'.ucfirst($k)] = $v;
    return lt_wt_admin('POST', 'v1', 'template/update', $n);
}
/** 이미지형 템플릿 등록/수정 (파일 같이) */
function lt_wt_tpl_create_img($sk, $type, $d, $path, $name)
{
    return lt_wt_admin('POST', 'v1', 'template/create_with_image', array_merge(['senderKey' => $sk, 'senderKeyType' => $type], $d), ['image' => new CURLFile($path, mime_content_type($path) ?: 'image/jpeg', $name)]);
}
function lt_wt_tpl_update_img($sk, $type, $code, $d, $path, $name)
{
    $n = ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'newSenderKey' => $sk, 'newSenderKeyType' => $type];
    foreach ($d as $k => $v) $n[in_array($k, ['securityFlag', 'adultFlag', 'buttons', 'quickReplies'], true) ? $k : 'new'.ucfirst($k)] = $v;
    return lt_wt_admin('POST', 'v1', 'template/update_with_image', $n, ['image' => new CURLFile($path, mime_content_type($path) ?: 'image/jpeg', $name)]);
}
/** 리스트형 이미지 올리기: $kind = template(2:1) | itemHighlight(1:1 썸네일) → 이미지 주소 */
function lt_wt_img_upload($kind, $path, $name)
{
    $r = lt_wt_admin('POST', 'v1', 'image/alimtalk/'.($kind === 'itemHighlight' ? 'itemHighlight' : 'template'), [], ['image' => new CURLFile($path, mime_content_type($path) ?: 'image/jpeg', $name)]);
    $url = (string)($r['json']['image'] ?? ($r['data']['image'] ?? (is_string($r['data']) ? $r['data'] : '')));
    return ['ok' => $r['ok'] && $url !== '', 'url' => $url, 'msg' => $r['ok'] && $url === '' ? '이미지 주소를 받지 못했어요' : $r['msg']];
}
/** 검수 요청 + 의견·파일 */
function lt_wt_tpl_request_file($sk, $type, $code, $comment, $files)
{
    $f = []; $i = 1;
    foreach ($files as $x) { if ($i > 5) break; $f['attachment'.$i++] = new CURLFile($x['tmp_name'], mime_content_type($x['tmp_name']) ?: 'application/octet-stream', $x['name']); }
    return lt_wt_admin('POST', 'v1', 'template/request_with_file', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'comment' => $comment], $f);
}
function lt_wt_tpl_get($sk, $type, $code) { return lt_wt_admin('GET', 'v1', 'template', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code]); }
function lt_wt_tpl_request($sk, $type, $code, $comment = '') { return lt_wt_admin('POST', 'v1', 'template/request', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'comment' => $comment]); }
function lt_wt_tpl_cancel_request($sk, $type, $code) { return lt_wt_admin('POST', 'v1', 'template/cancel_request', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code]); }
function lt_wt_tpl_cancel_approval($sk, $type, $code) { return lt_wt_admin('POST', 'v1', 'template/cancel_approval', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code]); }
function lt_wt_tpl_dormant_release($sk, $type, $code) { return lt_wt_admin('POST', 'v1', 'template/dormant/release', ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code]); }
function lt_wt_tpl_last_modified($sk, $type, $since)
{
    $all = [];
    for ($page = 1; $page <= 10; $page++) {
        $r = lt_wt_admin('GET', 'v1', 'template/last_modified', ['senderKey' => $sk, 'senderKeyType' => $type, 'since' => $since, 'page' => $page, 'count' => 1000]);
        if (!$r['ok']) break;
        $d = $r['data'];
        $list = $d['list'] ?? (is_array($d) && isset($d[0]) ? $d : []);
        $all = array_merge($all, (array)$list);
        if (empty($d['hasNext'])) break;
    }
    return $all;
}
function lt_wt_tpl_categories()
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $saved = json_decode((string)lt_setting('wt_tpl_cats', ''), true);
    if (is_array($saved) && $saved && (int)lt_setting('wt_tpl_cats_at', 0) > time() - 86400 * 7) return $cache = $saved;
    $r = lt_wt_admin('GET', 'v1', 'template/category/all');
    if ($r['ok'] && is_array($r['data']) && $r['data']) {
        lt_setting_set('wt_tpl_cats', json_encode($r['data'], JSON_UNESCAPED_UNICODE)); lt_setting_set('wt_tpl_cats_at', (string)time());
        return $cache = $r['data'];
    }
    return $cache = (is_array($saved) ? $saved : []);
}

function lt_wt_insp_label($s) { return ['REG' => '등록됨(검수 전)', 'REQ' => '검수 중', 'APR' => '승인', 'REJ' => '반려'][$s] ?? $s; }
function lt_wt_alt_label($code)
{
    $m = ['0000' => '발송 성공', '3005' => '수신 확인 지연(성공 불확실)', '3008' => '전화번호 오류', '3015' => '템플릿을 찾을 수 없음', '3016' => '내용이 템플릿과 다름',
          '3018' => '카카오톡 활동 없는 사용자', '3019' => '카카오톡 사용자가 아님', '3020' => '알림톡 수신 차단', '3021' => '카카오톡 버전 낮음',
          '3027' => '버튼이 템플릿과 다름', '3028' => '강조표기가 템플릿과 다름', '1003' => '채널 키가 유효하지 않음', '1021' => '차단된 채널', '1025' => '메시지 차단된 채널'];
    return $m[$code] ?? '';
}

/* ---------------- 테스트용 가짜 응답 (wt_fake=1) ---------------- */
function lt_wt_fake_admin($method, $path, $p)
{
    $ok = function ($d = []) { return ['ok' => true, 'code' => '200', 'msg' => '', 'data' => $d]; };
    if ($path === 'sender/token') return $ok();
    if ($path === 'sender/create') return $ok(['senderKey' => 'FAKESK'.substr(md5($p['yellowId'] ?? ''), 0, 34), 'uuid' => $p['yellowId'] ?? '', 'name' => ltrim((string)($p['yellowId'] ?? ''), '@').' 채널', 'status' => 'A', 'profileStatus' => 'A', 'block' => false, 'dormant' => false]);
    if ($path === 'sender') return $ok(['senderKey' => $p['senderKey'] ?? '', 'status' => 'A', 'profileStatus' => 'A', 'block' => false, 'dormant' => false, 'profileSpamLevel' => '정상', 'profileMessageSpamLevel' => '정상']);
    if ($path === 'category/all') return $ok([['code' => '00100010001', 'name' => '부동산,분양'], ['code' => '00300040001', 'name' => '서비스업,기타']]);
    if ($path === 'template/category/all') return $ok([['code' => '999999', 'name' => '기타', 'groupName' => '기타'], ['code' => '004001', 'name' => '상담 접수 안내', 'groupName' => '예약/상담']]);
    if (in_array($path, ['template/create', 'template/update'], true)) return $ok(['inspectionStatus' => 'REG', 'status' => 'R']);
    if (in_array($path, ['template/create_with_image', 'template/update_with_image'], true)) return $ok(['inspectionStatus' => 'REG', 'status' => 'R', 'templateEmphasizeType' => 'IMAGE', 'templateImageName' => 'test.jpg', 'templateImageUrl' => 'https://placehold.co/800x400/fee500/333?text=Leadtok']);
    if (strpos($path, 'image/alimtalk/') === 0) return ['ok' => true, 'code' => '200', 'msg' => '', 'data' => null, 'json' => ['code' => '200', 'image' => strpos($path, 'itemHighlight') ? 'https://placehold.co/200x200/0e9f8e/fff?text=LT' : 'https://placehold.co/800x400/fee500/333?text=Leadtok']];
    if ($path === 'template/request_with_file') return $ok();
    if ($path === 'template/request') return $ok(['inspectionStatus' => 'REQ']);
    if ($path === 'template') return $ok(['inspectionStatus' => 'APR', 'status' => 'R', 'comments' => []]);
    if ($path === 'template/last_modified') return $ok(['list' => [], 'hasNext' => false]);
    return $ok();
}

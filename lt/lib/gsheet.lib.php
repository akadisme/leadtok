<?php
if (!defined('_GNUBOARD_')) exit;

/* 구글 시트 읽기 (당근마켓 리드) - 서비스 계정 방식
   회원은 시트를 서비스 계정 이메일에 '뷰어'로 공유하고 시트 주소만 붙여넣으면 됨 */

function gs_sa()
{
    $j = json_decode(lt_setting('google_sa_json'), true);
    return (is_array($j) && !empty($j['client_email']) && !empty($j['private_key'])) ? $j : null;
}
function gs_sa_email()
{
    $sa = gs_sa();
    return $sa ? $sa['client_email'] : '';
}
function gs_b64url($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

function gs_access_token()
{
    $cached = json_decode(lt_setting('google_token_cache'), true);
    if ($cached && !empty($cached['t']) && $cached['e'] > time() + 60) return $cached['t'];

    $sa = gs_sa();
    if (!$sa) return '';
    $now = time();
    $head = gs_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim = gs_b64url(json_encode([
        'iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/spreadsheets.readonly',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now, 'exp' => $now + 3600,
    ]));
    $sig = '';
    if (!openssl_sign($head.'.'.$claim, $sig, $sa['private_key'], 'sha256WithRSAEncryption')) return '';
    $jwt = $head.'.'.$claim.'.'.gs_b64url($sig);

    $res = lt_http('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]));
    $t = $res['json']['access_token'] ?? '';
    if ($t) lt_setting_set('google_token_cache', json_encode(['t' => $t, 'e' => $now + (int)($res['json']['expires_in'] ?? 3600)]));
    return $t;
}

// 시트 주소에서 ID 꺼내기
function gs_sheet_id($url_or_id)
{
    $s = trim((string)$url_or_id);
    if (preg_match('#/spreadsheets/d/([a-zA-Z0-9_-]+)#', $s, $m)) return $m[1];
    if (preg_match('/^[a-zA-Z0-9_-]{25,}$/', $s)) return $s;
    return '';
}

function gs_get($path, $query = [])
{
    $t = gs_access_token();
    if (!$t) return ['ok' => false, 'msg' => '구글 연결 설정(서비스 계정)이 아직 없어요. 관리자에게 문의해 주세요.', 'json' => null];
    $url = 'https://sheets.googleapis.com/v4/spreadsheets/'.$path.($query ? '?'.http_build_query($query) : '');
    $res = lt_http('GET', $url, ['Authorization: Bearer '.$t]);
    if ($res['code'] === 200 && $res['json']) return ['ok' => true, 'json' => $res['json'], 'msg' => ''];
    $msg = $res['json']['error']['message'] ?? ('HTTP '.$res['code']);
    if ($res['code'] === 403 || $res['code'] === 404) $msg = '시트를 읽을 수 없어요. 시트를 '.gs_sa_email().' 에 공유했는지 확인해 주세요.';
    return ['ok' => false, 'msg' => $msg, 'json' => $res['json']];
}

// 시트 제목과 탭 목록
function gs_meta($sheet_id)
{
    $r = gs_get(rawurlencode($sheet_id), ['fields' => 'properties.title,sheets.properties.title']);
    if (!$r['ok']) return $r;
    $tabs = [];
    foreach (($r['json']['sheets'] ?? []) as $s) $tabs[] = $s['properties']['title'];
    return ['ok' => true, 'title' => $r['json']['properties']['title'] ?? '', 'tabs' => $tabs];
}

// 탭 전체 값 (첫 줄 = 제목줄)
function gs_values($sheet_id, $tab)
{
    $range = "'".str_replace("'", "''", $tab)."'";
    $r = gs_get(rawurlencode($sheet_id).'/values/'.rawurlencode($range), ['valueRenderOption' => 'FORMATTED_VALUE']);
    if (!$r['ok']) return $r;
    return ['ok' => true, 'rows' => $r['json']['values'] ?? []];
}

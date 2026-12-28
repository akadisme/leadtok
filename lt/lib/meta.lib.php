<?php
if (!defined('_GNUBOARD_')) exit;

/* 메타(페이스북) 리드 광고 연결 */

function meta_ver() { return lt_setting('meta_graph_version', 'v25.0'); }
function meta_graph_url($path) { return 'https://graph.facebook.com/'.meta_ver().'/'.ltrim($path, '/'); }
function meta_redirect_uri() { return LT_URL.'/fb_callback.php'; }
function meta_default_scope()
{
    return 'pages_show_list,pages_read_engagement,pages_manage_metadata,pages_manage_ads,leads_retrieval,ads_management,ads_read,business_management';
}

function meta_get($path, $params = [])
{
    $res = lt_http('GET', meta_graph_url($path).'?'.http_build_query($params));
    $j = $res['json'];
    if ($res['code'] >= 200 && $res['code'] < 300 && $j && !isset($j['error'])) return ['ok' => true, 'json' => $j, 'msg' => ''];
    return ['ok' => false, 'json' => $j, 'msg' => $j['error']['message'] ?? ($res['error'] ?: 'HTTP '.$res['code'])];
}
function meta_post($path, $params = [])
{
    $res = lt_http('POST', meta_graph_url($path), [], http_build_query($params));
    $j = $res['json'];
    if ($res['code'] >= 200 && $res['code'] < 300 && $j && !isset($j['error'])) return ['ok' => true, 'json' => $j, 'msg' => ''];
    return ['ok' => false, 'json' => $j, 'msg' => $j['error']['message'] ?? ($res['error'] ?: 'HTTP '.$res['code'])];
}
function meta_delete($path, $params = [])
{
    $res = lt_http('DELETE', meta_graph_url($path).'?'.http_build_query($params));
    return ['ok' => $res['code'] >= 200 && $res['code'] < 300, 'json' => $res['json']];
}

// 페이지 프로필 사진 (공개 페이지는 토큰 없이 보임)
function meta_page_picture($page_id, $size = 'square')
{
    return 'https://graph.facebook.com/'.meta_ver().'/'.rawurlencode($page_id).'/picture?type='.$size;
}
function meta_page_avatar($page_id, $px = 40)
{
    return '<img src="'.lt_h(meta_page_picture($page_id, 'large')).'" alt="" class="lt-pg-av" style="width:'.(int)$px.'px;height:'.(int)$px.'px" onerror="this.style.visibility=\'hidden\'">';
}

// 페이스북 로그인 주소
function meta_login_url($state)
{
    $q = [
        'client_id' => lt_setting('meta_app_id'),
        'redirect_uri' => meta_redirect_uri(),
        'state' => $state,
        'response_type' => 'code',
    ];
    $config = lt_setting('meta_config_id');
    if ($config) $q['config_id'] = $config;            // 비즈니스용 페이스북 로그인 구성 ID
    else $q['scope'] = lt_setting('meta_scope', meta_default_scope());
    return 'https://www.facebook.com/'.meta_ver().'/dialog/oauth?'.http_build_query($q);
}

// code → 장기 사용자 토큰
function meta_exchange_code($code)
{
    $r = meta_get('oauth/access_token', [
        'client_id' => lt_setting('meta_app_id'),
        'client_secret' => lt_setting('meta_app_secret'),
        'redirect_uri' => meta_redirect_uri(),
        'code' => $code,
    ]);
    if (!$r['ok']) return $r;
    $short = $r['json']['access_token'] ?? '';
    $r2 = meta_get('oauth/access_token', [
        'grant_type' => 'fb_exchange_token',
        'client_id' => lt_setting('meta_app_id'),
        'client_secret' => lt_setting('meta_app_secret'),
        'fb_exchange_token' => $short,
    ]);
    $token = ($r2['ok'] && !empty($r2['json']['access_token'])) ? $r2['json']['access_token'] : $short;
    return ['ok' => (bool)$token, 'token' => $token, 'msg' => $r2['msg'] ?? ''];
}

// 사용자가 관리하는 페이지 목록 (페이지 토큰 포함)
function meta_user_pages($user_token)
{
    $pages = [];
    $params = ['fields' => 'id,name,access_token,tasks', 'limit' => 100, 'access_token' => $user_token];
    $path = 'me/accounts';
    for ($i = 0; $i < 10; $i++) {
        $r = meta_get($path, $params);
        if (!$r['ok']) return ['ok' => false, 'msg' => $r['msg'], 'pages' => $pages];
        $pages = array_merge($pages, $r['json']['data'] ?? []);
        $after = $r['json']['paging']['cursors']['after'] ?? null;
        if (empty($r['json']['paging']['next']) || !$after) break;
        $params['after'] = $after;
    }
    return ['ok' => true, 'pages' => $pages];
}

// 페이지에 리드 알림(웹훅) 구독
function meta_subscribe_page($page_id, $page_token)
{
    return meta_post($page_id.'/subscribed_apps', ['subscribed_fields' => 'leadgen', 'access_token' => $page_token]);
}
function meta_unsubscribe_page($page_id, $page_token)
{
    return meta_delete($page_id.'/subscribed_apps', ['access_token' => $page_token]);
}

// 페이지의 리드폼 목록 (질문 포함)
function meta_page_forms($page_id, $page_token)
{
    $forms = [];
    $params = ['fields' => 'id,name,status,questions,created_time', 'limit' => 100, 'access_token' => $page_token];
    for ($i = 0; $i < 20; $i++) {
        $r = meta_get($page_id.'/leadgen_forms', $params);
        if (!$r['ok']) return ['ok' => false, 'msg' => $r['msg'], 'forms' => $forms];
        $forms = array_merge($forms, $r['json']['data'] ?? []);
        $after = $r['json']['paging']['cursors']['after'] ?? null;
        if (empty($r['json']['paging']['next']) || !$after) break;
        $params['after'] = $after;
    }
    return ['ok' => true, 'forms' => $forms];
}
function meta_form($form_id, $page_token)
{
    return meta_get($form_id, ['fields' => 'id,name,status,questions,created_time,page', 'access_token' => $page_token]);
}

// 양식 미리보기용 상세 (소개·완료 화면 등) · 안 되는 항목이 있으면 줄여서 다시
function meta_form_detail($form_id, $page_token)
{
    $sets = ['id,name,status,locale,questions,context_card,thank_you_page,legal_content,privacy_policy_url,is_optimized_for_quality,question_page_custom_headline',
             'id,name,status,questions,context_card,thank_you_page,privacy_policy_url',
             'id,name,status,questions'];
    foreach ($sets as $f) {
        $r = meta_get($form_id, ['fields' => $f, 'access_token' => $page_token]);
        if ($r['ok'] || meta_is_token_error($r)) break;
    }
    return $r;
}

// 리드 조회 항목 (앞에서부터 시도)
function meta_lead_field_sets()
{
    return ['id,created_time,form_id,field_data,campaign_name,adset_name,platform,is_organic',
            'id,created_time,form_id,field_data,campaign_name,adset_name',
            'id,created_time,form_id,field_data'];
}
// fb / ig → 보기 좋은 이름
function meta_platform_label($p, $emoji = true)
{
    $p = strtolower(trim((string)$p));
    $m = ['fb' => ['📘', '페이스북'], 'facebook' => ['📘', '페이스북'], 'ig' => ['📷', '인스타그램'], 'instagram' => ['📷', '인스타그램'],
          'msgr' => ['💬', '메신저'], 'messenger' => ['💬', '메신저'], 'an' => ['📱', '오디언스 네트워크'], 'wa' => ['💬', '왓츠앱'], 'whatsapp' => ['💬', '왓츠앱'], 'audience_network' => ['📱', '오디언스 네트워크'], 'threads' => ['🧵', '스레드']];
    if (!isset($m[$p])) return $p === '' ? '' : $p;
    return $emoji ? $m[$p][0].' '.$m[$p][1] : $m[$p][1];
}
// 노출 위치 목록 (리드 목록 걸러 보기) — 값 => [이름, 같은 뜻 값들]
function meta_platform_list()
{
    return ['fb' => ['페이스북', ['fb', 'facebook']], 'ig' => ['인스타그램', ['ig', 'instagram']], 'threads' => ['스레드', ['threads']],
            'msgr' => ['메신저', ['msgr', 'messenger']], 'wa' => ['왓츠앱', ['wa', 'whatsapp']], 'an' => ['오디언스 네트워크', ['an', 'audience_network']]];
}
// 노출 위치 로고 (이미지 없으면 아이콘)
function meta_platform_icon($key)
{
    return is_file(LT_PATH.'/assets/pf/'.$key.'.png') ? '<img src="'.LT_URL.'/assets/pf/'.$key.'.png" alt="">' : '<i>'.($key === 'an' ? '📱' : '💬').'</i>';
}
// 고르기 칸(<option>)에 붙이는 로고 속성 — lt.js 가 목록과 칸에 로고를 그려요
function meta_platform_icon_attr($key)
{
    return is_file(LT_PATH.'/assets/pf/'.$key.'.png') ? ' data-icon="'.LT_URL.'/assets/pf/'.$key.'.png"' : ' data-emoji="'.($key === 'an' ? '📱' : '💬').'"';
}
// 노출 위치 표시 (로고 + 이름) — 로고 파일: lt/assets/pf/<값>.png · 로고 없는 곳(메신저 · 오디언스 네트워크)은 아이콘
function meta_platform_badge($p)
{
    $p = strtolower(trim((string)$p)); if ($p === '') return '';
    $key = ''; foreach (meta_platform_list() as $k => $v) if (in_array($p, $v[1], true)) $key = $k;
    if ($key === '') return '<span class="lt-pf">'.lt_h($p).'</span>';
    $name = meta_platform_list()[$key][0];
    $ico = meta_platform_icon($key);
    return '<span class="lt-pf lt-pf-'.$key.'" title="노출 위치: '.lt_h($name).'">'.$ico.lt_h($name).'</span>';
}

// 리드 1건 상세
function meta_lead($leadgen_id, $page_token)
{
    // 유입 앱(platform) → 광고 이름 → 기본 항목 순서로 줄여 가며 조회
    foreach (meta_lead_field_sets() as $i => $f) {
        $r = meta_get($leadgen_id, ['fields' => $f, 'access_token' => $page_token]);
        if ($r['ok'] || meta_is_token_error($r)) break;
    }
    return $r;
}
// 폼의 지난 리드 (메타는 90일 보관)
function meta_form_leads($form_id, $page_token, $max = 2000)
{
    $leads = [];
    $params = ['limit' => 100, 'access_token' => $page_token];
    for ($i = 0; $i < 40 && count($leads) < $max; $i++) {
        if ($i === 0) { // 되는 항목 조합 찾기
            foreach (meta_lead_field_sets() as $f) {
                $params['fields'] = $f;
                $r = meta_get($form_id.'/leads', $params);
                if ($r['ok'] || meta_is_token_error($r)) break;
            }
        } else $r = meta_get($form_id.'/leads', $params);
        if (!$r['ok']) return ['ok' => false, 'msg' => $r['msg'], 'leads' => $leads];
        $leads = array_merge($leads, $r['json']['data'] ?? []);
        $after = $r['json']['paging']['cursors']['after'] ?? null;
        if (empty($r['json']['paging']['next']) || !$after) break;
        $params['after'] = $after;
    }
    return ['ok' => true, 'leads' => $leads];
}

// 기본 질문 유형 → 한글 이름
function meta_type_label($type)
{
    $map = [
        'FULL_NAME' => '이름', 'FIRST_NAME' => '이름', 'LAST_NAME' => '성', 'PHONE' => '전화번호', 'EMAIL' => '이메일',
        'CITY' => '도시', 'STATE' => '시/도', 'ZIP' => '우편번호', 'STREET_ADDRESS' => '주소', 'POST_CODE' => '우편번호',
        'COMPANY_NAME' => '회사명', 'JOB_TITLE' => '직책', 'WORK_EMAIL' => '회사 이메일', 'WORK_PHONE_NUMBER' => '회사 전화',
        'DOB' => '생년월일', 'GENDER' => '성별', 'MARITIAL_STATUS' => '결혼 여부', 'MILITARY_STATUS' => '병역',
        'DATE_TIME' => '날짜·시간', 'APPOINTMENT_REQUEST' => '예약 희망',
    ];
    return $map[strtoupper((string)$type)] ?? '';
}

// 폼 질문 목록 정리: [{key,label,type,options:{key=>value}}]
function meta_questions_normalize($questions)
{
    $out = [];
    foreach ((array)$questions as $q) {
        $key = $q['key'] ?? ($q['id'] ?? '');
        if ($key === '') continue;
        $label = trim((string)($q['label'] ?? ''));
        if ($label === '') $label = meta_type_label($q['type'] ?? '') ?: $key;
        $opts = [];
        foreach (($q['options'] ?? []) as $o) {
            if (isset($o['key'])) $opts[$o['key']] = $o['value'] ?? $o['key'];
        }
        $out[] = ['key' => $key, 'label' => $label, 'type' => strtoupper((string)($q['type'] ?? 'CUSTOM')), 'options' => $opts];
    }
    return $out;
}

// 리드 field_data → 답변 목록 [{key,label,value}]
function meta_answers($field_data, $questions)
{
    $qmap = [];
    foreach ((array)$questions as $q) $qmap[$q['key']] = $q;
    $out = [];
    foreach ((array)$field_data as $f) {
        $key = $f['name'] ?? '';
        $vals = (array)($f['values'] ?? []);
        $q = $qmap[$key] ?? null;
        if ($q && !empty($q['options'])) {
            foreach ($vals as $i => $v) if (isset($q['options'][$v])) $vals[$i] = $q['options'][$v];
        }
        $label = $q['label'] ?? (meta_type_label($key) ?: str_replace('_', ' ', $key));
        $value = implode(', ', array_map(function ($v) { return str_replace('_', ' ', (string)$v); }, $vals));
        $out[] = ['key' => $key, 'label' => $label, 'value' => $value, 'type' => $q['type'] ?? ''];
    }
    return $out;
}

// 웹훅 서명 확인
function meta_verify_signature($raw)
{
    $secret = lt_setting('meta_app_secret');
    $sig = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    if (!$secret || !$sig) return false;
    $calc = 'sha256='.hash_hmac('sha256', $raw, $secret);
    return hash_equals($calc, $sig);
}

/* ===== 메타 연결 끊김 감지 · 알림 ===== */
// 페이지 권한(토큰)이 끊긴 오류인지
function meta_is_token_error($r)
{
    if (!empty($r['ok'])) return false;
    $e = $r['json']['error'] ?? [];
    $code = (int)($e['code'] ?? 0);
    $msg = (string)($r['msg'] ?? ($e['message'] ?? ''));
    if ($code === 190 || $code === 102 || $code === 463 || $code === 467) return true;
    if (($code === 10 || $code === 200 || $code === 3) && preg_match('/permission|must be granted|impersonat/i', $msg)) return true;
    return (bool)preg_match('/must be granted before impersonating|Error validating access token|session has been invalidated|has not authorized application|API access blocked/i', $msg);
}

/** 메타 호출 결과로 페이지 연결 상태 기록 (끊기면 회원에게 문자 1번, 하루 지나도 그대로면 하루 1번 더) */
function lt_fb_page_track($pg, $r)
{
    if (empty($pg['id'])) return;
    if (!empty($r['ok'])) {
        if (!empty($pg['broken_at'])) sql_query("update lt_fb_page set broken_at = NULL, broken_msg = '', broken_sms_at = NULL where id = '".(int)$pg['id']."'");
        return;
    }
    if (!meta_is_token_error($r)) return;
    $msg = mb_substr((string)$r['msg'], 0, 290);
    $now = lt_now();
    $row = sql_fetch("select * from lt_fb_page where id = '".(int)$pg['id']."'");
    if (empty($row['broken_at'])) sql_query("update lt_fb_page set broken_at = '{$now}' where id = '".(int)$pg['id']."'");
    sql_query("update lt_fb_page set broken_msg = '".lt_esc($msg)."' where id = '".(int)$pg['id']."'");
    if (!empty($row['broken_sms_at']) && strtotime($row['broken_sms_at']) > time() - 86400) return;
    sql_query("update lt_fb_page set broken_sms_at = '{$now}' where id = '".(int)$pg['id']."'");
    sql_query("insert into lt_error set mb_id = '".lt_esc($row['mb_id'])."', kind = 'meta_token', message = '".lt_esc($row['page_name'].' : '.$msg)."', created_at = '{$now}'");
    // 앱이 있으면 푸시, 앱 푸시가 안 갔으면 문자
    $pushed = function_exists('lt_push') ? lt_push($row['mb_id'], 'meta_broken', '⚠️ 메타 연결이 끊겼어요',
        "'".$row['page_name']."' 페이지 연결이 끊겨 새 리드를 받을 수 없어요. 눌러서 [페이스북으로 연결하기]를 다시 눌러 주세요.", 'connect.php') : 0;
    $mb = get_member($row['mb_id']);
    $hp = preg_replace('/[^0-9]/', '', (string)($mb['mb_hp'] ?? ''));
    if ($hp && !$pushed) {
        $text = "[리드톡] '".$row['page_name']."' 페이지의 메타 연결이 끊겨서 새 리드를 받을 수 없어요.\n"
              ."리드톡 > 메타 연결에서 [페이스북으로 연결하기]를 다시 눌러 주세요.\n".LT_URL.'/connect.php';
        $s = lt_ops_sms($hp, $text);
        if (!$s['ok']) sql_query("insert into lt_error set mb_id = '".lt_esc($row['mb_id'])."', kind = 'ops_sms', message = '".lt_esc('연결 끊김 문자 실패: '.$s['msg'])."', created_at = '{$now}'");
    }
}

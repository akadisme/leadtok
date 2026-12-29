<?php
if (!defined('_GNUBOARD_')) exit;
/* =====================================================================
   리드톡 앱 푸시 (FCM HTTP v1)
   - 기기: lt_app_device (앱이 토큰 등록 → 로그인한 회원과 연결)
   - 항목: lt_push_type (관리자에서 켜고 끄기·추가) · 회원별 켜기/끄기: lt_push_pref
   - 받은 알림함: lt_push_log
   - 서비스 계정 키: /etc/leadtok/fcm-sa.(json|php) 또는 관리자 > 앱·푸시에 붙여 넣은 값
   ===================================================================== */

// 처음 깔 때 넣어 두는 항목 (code => [묶음, 제목, 설명, 기본켜짐, 관리자전용, 사용])
function lt_push_defaults()
{
    $d = [
        'new_lead'      => ['리드', '새 리드가 들어왔을 때', '어느 양식으로 들어왔는지와 오늘·누적 건수를 알려 드려요 (예: 제일풍경채 양식 : 오늘 1건 · 누적 20건)', 1, 0, 1],
        'meta_broken'   => ['꼭 확인', '메타 연결이 끊겼을 때', '페이지 연결이 끊겨 리드를 못 받을 때 바로 알려 드려요', 1, 0, 1],
        'off_form_lead' => ['꼭 확인', '알림톡이 꺼진 양식에 리드가 들어왔을 때', '양식을 켜는 걸 깜빡했을 때 놓치지 않게', 1, 0, 1],
        'new_form'      => ['꼭 확인', '새 양식이 들어왔을 때', '메타에서 새로 만든 양식은 켜야 알림톡이 가요', 1, 0, 1],
        'send_fail'     => ['꼭 확인', '알림톡 발송이 실패했을 때', '번호·템플릿·발송 설정 문제를 바로 알려 드려요', 1, 0, 1],
        'balance_low'   => ['꼭 확인', '알림톡 충전금이 부족할 때', '충전금이 바닥나기 전에 알려 드려요 (준비 중)', 1, 0, 0],
        'daangn_fail'   => ['꼭 확인', '당근 시트를 읽지 못할 때', '시트 공유가 풀리면 리드를 못 가져와요', 1, 0, 1],
        'plan_expiring' => ['요금', '이용 기간 종료 안내', '끝나기 3일 전 · 1일 전 · 끝난 날 알려 드려요', 1, 0, 1],
        'paid'          => ['요금', '결제·충전 완료', '입금 확인·결제가 끝나면 알려 드려요', 1, 0, 1],
        'wallet_low'    => ['요금', '알림톡 충전금이 얼마 안 남았을 때', '정한 금액보다 적어지거나 다 떨어지면 알려 드려요', 1, 0, 1],
        'new_login'     => ['꼭 확인', '새 기기에서 로그인했을 때', '처음 보는 기기·브라우저로 로그인하면 기기·IP·시간을 알려 드려요', 1, 0, 1],
        'tpl_result'    => ['꼭 확인', '알림톡 템플릿 검수 결과', '템플릿이 승인되거나 반려되면 알려 드려요', 1, 0, 1],
        'bill_fail'     => ['요금', '카드 정기결제가 실패했을 때', '카드 한도·정지 등으로 결제가 안 되면 바로 알려 드려요', 1, 0, 1],
        'lead_limit'    => ['요금', '이번 달 리드 한도', '한도의 80%와 100%가 되면 알려 드려요', 1, 0, 1],
        'chat_reply'    => ['고객센터', '고객센터 답변 도착', '문의에 답변이 달리면 알려 드려요', 1, 0, 1],
        'adm_chat'      => ['관리자', '새 고객센터 문의', '최고관리자에게만 가요', 1, 1, 1],
        'adm_signup'    => ['관리자', '새 회원 가입', '최고관리자에게만 가요', 1, 1, 1],
        'adm_deposit'   => ['관리자', '입금 신청', '최고관리자에게만 가요', 1, 1, 1],
    ];
    for ($i = 1; $i <= 10; $i++) $d['extra'.$i] = ['여유', '여유 항목 '.$i, '관리자가 이름을 바꿔 공지·안내용으로 써요', 1, 0, 0];
    return $d;
}
function lt_push_seed()
{
    $n = 0;
    foreach (lt_push_defaults() as $code => $v) {
        $n += 10;
        if ($code === 'new_lead') { $n -= 10; $sort = 5; } else $sort = $n; // 새 리드 알림은 맨 위
        sql_query("insert ignore into lt_push_type set code='".lt_esc($code)."', grp='".lt_esc($v[0])."', title='".lt_esc($v[1])."', descr='".lt_esc($v[2])."',
                   default_on='{$v[3]}', admin_only='{$v[4]}', active='{$v[5]}', sort='{$sort}'", false);
    }
}

function lt_push_type($code)
{
    static $c = [];
    if (!array_key_exists($code, $c)) $c[$code] = sql_fetch("select * from lt_push_type where code='".lt_esc($code)."'") ?: null;
    return $c[$code];
}
// 회원이 이 항목을 받는지 (안 바꿨으면 기본값)
function lt_push_on($mb_id, $code)
{
    $t = lt_push_type($code);
    if (!$t || !$t['active']) return false;
    if ($t['admin_only'] && !lt_is_super($mb_id)) return false;
    $p = sql_fetch("select `on` from lt_push_pref where mb_id='".lt_esc($mb_id)."' and code='".lt_esc($code)."'");
    return $p ? (bool)$p['on'] : true; // 회원이 직접 끄지 않았으면 받아요 (관리자 [사용] 기준)
}

/* ---------- 서비스 계정 키 ---------- */
function lt_fcm_sa()
{
    static $sa = false;
    if ($sa !== false) return $sa;
    $sa = null;
    $raw = lt_setting('fcm_sa') ? lt_dec(lt_setting('fcm_sa')) : '';
    if ($raw === '') {
        foreach (['/etc/leadtok/fcm-sa.json', '/etc/leadtok/fcm-sa.php'] as $f) if (is_readable($f)) { $raw = (string)file_get_contents($f); break; }
    }
    if ($raw !== '') $sa = lt_fcm_parse_sa($raw);
    return $sa;
}
// JSON 그대로 · PHP 파일 안에 든 JSON · PHP 배열 어느 모양이든 project_id·client_email·private_key 를 찾아요
function lt_fcm_parse_sa($raw)
{
    $j = json_decode($raw, true);
    if (!is_array($j) && preg_match('/\{[^{}]*"private_key"[^{}]*\}/s', $raw, $m)) $j = json_decode($m[0], true);
    if (!is_array($j)) {
        $j = [];
        foreach (['project_id', 'client_email', 'private_key'] as $k) {
            if (preg_match('/[\'"]'.$k.'[\'"]\s*(?:=>|:)\s*([\'"])(.*?)(?<!\\\\)\1/s', $raw, $m)) $j[$k] = $m[2];
        }
    }
    if (empty($j['private_key']) || empty($j['client_email']) || empty($j['project_id'])) return null;
    $j['private_key'] = str_replace('\\n', "\n", $j['private_key']);
    return $j;
}
function lt_b64url($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function lt_fcm_access_token()
{
    $sa = lt_fcm_sa();
    if (!$sa) return '';
    $c = json_decode(lt_setting('fcm_at'), true);
    if (!empty($c['t']) && ($c['exp'] ?? 0) > time() + 120) return $c['t'];
    $now = time();
    $head = lt_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim = lt_b64url(json_encode(['iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
    $sig = '';
    if (!openssl_sign($head.'.'.$claim, $sig, $sa['private_key'], 'sha256WithRSAEncryption')) return '';
    $r = lt_http('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $head.'.'.$claim.'.'.lt_b64url($sig)]), 10);
    $t = $r['json']['access_token'] ?? '';
    if ($t) lt_setting_set('fcm_at', json_encode(['t' => $t, 'exp' => $now + (int)($r['json']['expires_in'] ?? 3000)]));
    return $t;
}
// 기기 1대에 보내기 → true / 'gone'(앱 지움) / false
function lt_fcm_send($token, $title, $body, $data = [])
{
    $sa = lt_fcm_sa(); $at = lt_fcm_access_token();
    if (!$sa || !$at) return false;
    $msg = ['message' => [
        'token' => $token,
        'notification' => ['title' => $title, 'body' => $body],
        'data' => array_map('strval', $data),
        'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'default', 'sound' => 'default']],
        'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
    ]];
    $r = lt_http('POST', 'https://fcm.googleapis.com/v1/projects/'.$sa['project_id'].'/messages:send',
        ['Authorization: Bearer '.$at, 'Content-Type: application/json'], json_encode($msg, JSON_UNESCAPED_UNICODE), 8);
    if ($r['code'] === 200) return true;
    $st = $r['json']['error']['status'] ?? '';
    if ($r['code'] === 404 || $st === 'NOT_FOUND' || $st === 'UNREGISTERED') return 'gone';
    if ($r['code'] === 401) lt_setting_set('fcm_at', '');
    return false;
}

/**
 * 회원에게 푸시 (항목이 꺼져 있으면 안 보냄) · 알림함에는 항상 남김
 * $once: 같은 키로는 $once 초 안에 한 번만 (예: 'meta_broken:페이지ID', 86400)
 */
function lt_push($mb_id, $code, $title, $body, $link = '', $once_key = '', $once_sec = 0)
{
    if ((string)$mb_id === '' || !lt_push_on($mb_id, $code)) return 0;
    if ($once_key !== '' && $once_sec > 0) {
        $k = 'push_once:'.$mb_id.':'.$once_key;
        if ((int)lt_setting($k) > time() - $once_sec) return 0;
        lt_setting_set($k, (string)time());
    }
    if ($link !== '' && strpos($link, 'http') !== 0 && strpos($link, 'leadtok://') !== 0) $link = LT_URL.'/'.ltrim($link, '/');
    sql_query("insert into lt_push_log set mb_id='".lt_esc($mb_id)."', code='".lt_esc($code)."', title='".lt_esc(mb_substr($title, 0, 200))."',
               body='".lt_esc(mb_substr($body, 0, 1000))."', link='".lt_esc($link)."', created_at='".lt_now()."'");
    $nid = (int)sql_insert_id();
    $sent = 0;
    $ds = sql_query("select id, token from lt_app_device where mb_id='".lt_esc($mb_id)."' order by seen_at desc limit 5");
    while ($d = sql_fetch_array($ds)) {
        $r = lt_fcm_send($d['token'], $title, $body, ['nid' => $nid, 'link' => $link, 'code' => $code]);
        if ($r === true) $sent++;
        elseif ($r === 'gone') sql_query("delete from lt_app_device where id='".(int)$d['id']."'");
    }
    if ($sent) sql_query("update lt_push_log set sent='{$sent}' where id='{$nid}'");
    return $sent;
}
// 최고관리자에게
function lt_push_admin($code, $title, $body, $link = '', $once_key = '', $once_sec = 0)
{
    global $config;
    if (empty($config['cf_admin'])) return 0;
    return lt_push($config['cf_admin'], $code, $title, $body, $link, $once_key, $once_sec);
}
// 이 항목을 켠 모든 회원에게 (관리자 공지용)
function lt_push_broadcast($code, $title, $body, $link = '')
{
    $n = 0;
    $r = sql_query("select distinct mb_id from lt_app_device where mb_id <> ''");
    while ($row = sql_fetch_array($r)) $n += lt_push($row['mb_id'], $code, $title, $body, $link) ? 1 : 0;
    return $n;
}

// 앱에서 열렸는지 · 앱 버전
function lt_app_version()
{
    return preg_match('/LeadtokApp\/([0-9.]+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $m) ? $m[1] : '';
}
function lt_is_app() { return lt_app_version() !== ''; }

// 최신 앱 정보 (GitHub app-builds 브랜치의 version.json · 10분 보관)
function lt_app_latest()
{
    $c = json_decode(lt_setting('app_latest_cache'), true);
    if (is_array($c) && ($c['at'] ?? 0) > time() - 600) return $c;
    $r = lt_http('GET', 'https://raw.githubusercontent.com/akadisme/leadtok/app-builds/version.json?t='.time(), [], null, 6);
    $j = is_array($r['json']) ? $r['json'] : [];
    $c = ['at' => time(), 'version' => (string)($j['version'] ?? ($c['version'] ?? '')), 'date' => (string)($j['date'] ?? ($c['date'] ?? ''))];
    lt_setting_set('app_latest_cache', json_encode($c));
    return $c;
}
function lt_app_apk_url() { return 'https://raw.githubusercontent.com/akadisme/leadtok/app-builds/leadtok-app.apk'; }
function lt_ver_cmp($a, $b)
{
    $x = array_map('intval', explode('.', $a)); $y = array_map('intval', explode('.', $b));
    for ($i = 0; $i < 4; $i++) { $d = ($x[$i] ?? 0) - ($y[$i] ?? 0); if ($d) return $d; }
    return 0;
}

// 채팅 고객센터(코디야에서 가져온 코드)가 부르는 푸시 → 리드톡 앱 푸시로
if (!function_exists('cd_push_once')) {
    function cd_push_once($mb_id, $type, $key, $title, $body, $link = '')
    {
        if ($type === 'chat_in') return lt_push($mb_id, 'adm_chat', '💬 '.$title, $body, $link, 'chatroom:'.md5($link), 600); // 같은 대화방은 10분에 한 번
        if ($type === 'chat_re') return lt_push($mb_id, 'chat_reply', '💬 '.$title, $body, $link);
        return 0;
    }
}

/* ── 앱 ↔ 바깥 인터넷 일회용 표 (페이스북 연결 등) ── */
function lt_app_ticket_new($kind, $mb_id)
{
    sql_query("delete from lt_app_ticket where created_at < '".date('Y-m-d H:i:s', time() - 3600)."'", false);
    $id = bin2hex(random_bytes(20));
    sql_query("insert into lt_app_ticket set id='{$id}', kind='".lt_esc($kind)."', mb_id='".lt_esc($mb_id)."', data='', created_at='".lt_now()."'");
    return $id;
}
function lt_app_ticket($id, $kind)
{
    if (!preg_match('/^[a-f0-9]{40}$/', (string)$id)) return null;
    $r = sql_fetch("select * from lt_app_ticket where id='{$id}' and kind='".lt_esc($kind)."' and created_at >= '".date('Y-m-d H:i:s', time() - 1200)."'", false);
    return $r ?: null;
}
function lt_app_ticket_set($id, $data) { sql_query("update lt_app_ticket set data='".lt_esc($data)."' where id='".lt_esc($id)."'"); }
function lt_app_ticket_del($id) { sql_query("delete from lt_app_ticket where id='".lt_esc($id)."'"); }

/** 바깥 인터넷 화면에서 리드톡 앱으로 돌아가는 안내 화면 (버튼 + 자동 시도) */
function lt_app_back_page($url, $msg = '', $ok = true)
{
    $intent = 'intent://open?u='.rawurlencode($url).'#Intent;scheme=leadtok;package=kr.leadtok.app;end';
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>리드톡</title>
<style>body{margin:0;font-family:-apple-system,"Noto Sans KR",sans-serif;background:#f3f7f6;color:#000;display:flex;min-height:100vh;align-items:center;justify-content:center}
.b{background:#fff;border:1px solid #6b7682;border-radius:18px;padding:30px 24px;max-width:360px;margin:20px;text-align:center}
h1{font-size:22px;margin:10px 0}p{font-size:16px;line-height:1.6;margin:0 0 20px}
a.g{display:block;background:#0e9f8e;color:#fff;text-decoration:none;font-weight:800;font-size:18px;padding:16px;border-radius:12px}</style></head><body><div class="b">
<div style="font-size:44px">'.($ok ? '✅' : '⚠️').'</div><h1>'.($ok ? '페이스북 확인이 끝났어요' : '연결하지 못했어요').'</h1>
<p>'.lt_h($msg !== '' ? $msg : '아래 버튼을 눌러 리드톡 앱으로 돌아가 주세요.').'</p>
<a class="g" href="'.lt_h($intent).'">리드톡 앱으로 돌아가기</a></div>
<script>setTimeout(function(){location.href='.json_encode($intent).';},300);</script></body></html>';
    exit;
}

/** 앱 규칙 (앱이 켜질 때 받아 가요 · 관리자 > 앱·푸시에서 바꿔요)
 *  external: 이 글자가 들어간 주소는 바깥 인터넷(크롬)으로 열어요
 *  download: 이 글자가 들어간 주소는 파일로 받아서 저장·공유 창을 띄워요 */
function lt_app_rules()
{
    $split = function ($s) { return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$s)), 'strlen')); };
    $ext = lt_setting('app_external', "/dialog/oauth\nfacebook.com/login");
    $dl  = lt_setting('app_download', "excel=1\n.csv\n.xlsx");
    return ['external' => $split($ext), 'download' => $split($dl)];
}

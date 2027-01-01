<?php
if (!defined('_GNUBOARD_')) exit;

/* ---------------- 입력·출력 도우미 ---------------- */

// 그누보드가 $_POST/$_GET 에 addslashes 를 걸어두므로 원래 값으로 돌려서 꺼냄
function lt_in($key, $default = '')
{
    $v = $_POST[$key] ?? ($_GET[$key] ?? $default);
    if (is_array($v)) return array_map_deep('stripslashes', $v);
    return is_string($v) ? stripslashes($v) : $v;
}
function lt_esc($s) { return sql_real_escape_string((string)$s); }
function lt_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function lt_now() { return date('Y-m-d H:i:s'); }

function lt_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// $links = ['버튼 글자' => '주소', ...] 를 주면 안내창 안에 바로가기 버튼이 붙어요
function lt_flash($msg = null, $type = 'ok', $links = [])
{
    if ($msg !== null) { set_session('lt_flash', json_encode(['m' => $msg, 't' => $type, 'l' => $links], JSON_UNESCAPED_UNICODE)); return null; }
    $f = get_session('lt_flash');
    if ($f) { set_session('lt_flash', ''); return json_decode($f, true); }
    return null;
}

function lt_go($url, $msg = null, $type = 'ok', $links = [])
{
    if ($msg !== null) lt_flash($msg, $type, $links);
    header('Location: '.$url);
    exit;
}

/* ---------------- 보안 토큰 ---------------- */
function lt_token()
{
    $t = get_session('lt_csrf');
    if (!$t) { $t = bin2hex(random_bytes(16)); set_session('lt_csrf', $t); }
    return $t;
}
function lt_token_field() { return '<input type="hidden" name="lt_token" value="'.lt_h(lt_token()).'">'; }
function lt_check_token()
{
    $t = lt_in('lt_token');
    if (!$t || !hash_equals((string)get_session('lt_csrf'), (string)$t)) {
        lt_go($_SERVER['HTTP_REFERER'] ?? LT_URL, '페이지가 오래되었어요. 새로고침 후 다시 시도해 주세요.', 'err');
    }
}

/* ---------------- 암호화 (토큰·시크릿 저장용) ---------------- */
function lt_enc($plain)
{
    if ($plain === '' || $plain === null) return '';
    $key = hash('sha256', LT_ENC_KEY, true);
    $iv  = random_bytes(16);
    $c   = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv.$c);
}
function lt_dec($enc)
{
    if (!$enc) return '';
    $raw = base64_decode($enc);
    if (strlen($raw) < 17) return '';
    $key = hash('sha256', LT_ENC_KEY, true);
    $p = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
    return $p === false ? '' : $p;
}

/* ---------------- 설정값 (lt_setting 테이블) ---------------- */
function lt_setting($k, $default = '')
{
    if (!isset($GLOBALS['_lt_setting'])) {
        $GLOBALS['_lt_setting'] = [];
        $r = sql_query("select k, v from lt_setting", false);
        if ($r) while ($row = sql_fetch_array($r)) $GLOBALS['_lt_setting'][$row['k']] = $row['v'];
    }
    $c = $GLOBALS['_lt_setting'];
    return (isset($c[$k]) && $c[$k] !== '') ? $c[$k] : $default;
}
function lt_setting_set($k, $v)
{
    sql_query("insert into lt_setting (k, v) values ('".lt_esc($k)."', '".lt_esc($v)."')
               on duplicate key update v = values(v)");
    lt_setting($k); // 캐시 준비
    $GLOBALS['_lt_setting'][$k] = (string)$v;
}

/* ---------------- HTTP 요청 ---------------- */
function lt_http($method, $url, $headers = [], $body = null, $timeout = 20)
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    $json = json_decode((string)$res, true);
    return ['code' => $code, 'body' => (string)$res, 'json' => is_array($json) ? $json : null, 'error' => $err];
}

/* ---------------- 전화번호 ---------------- */
function lt_phone($v)
{
    $p = preg_replace('/^p:/i', '', trim((string)$v));
    $p = preg_replace('/[^0-9+]/', '', $p);
    if (strpos($p, '+82') === 0) $p = '0'.substr($p, 3);
    if (strpos($p, '82') === 0 && strlen($p) >= 11) $p = '0'.substr($p, 2);
    if (strlen($p) === 10 && $p[0] !== '0') $p = '0'.$p;
    return (strlen($p) >= 9 && strlen($p) <= 12) ? $p : '';
}
function lt_phone_fmt($p)
{
    $p = preg_replace('/[^0-9]/', '', (string)$p);
    if (strlen($p) === 11) return substr($p, 0, 3).'-'.substr($p, 3, 4).'-'.substr($p, 7);
    if (strlen($p) === 10) return substr($p, 0, 3).'-'.substr($p, 3, 3).'-'.substr($p, 6);
    return $p;
}
// '박지현부장 010-1234-5678' → ['name'=>'박지현부장','phone'=>'01012345678']
function lt_parse_contact($text)
{
    $text = trim((string)$text);
    if ($text === '') return ['name' => '', 'phone' => ''];
    if (preg_match('/(\+?82[\d\-\s]{8,}|0\d{1,2}[\-\s]?\d{3,4}[\-\s]?\d{4}|\d{9,11})/', $text, $m)) {
        return ['name' => trim(str_replace($m[0], '', $text)), 'phone' => lt_phone($m[0])];
    }
    return ['name' => $text, 'phone' => ''];
}
// 여러 줄 → 연락처 목록
function lt_contacts_from_text($text)
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n|,/', (string)$text) as $line) {
        $c = lt_parse_contact($line);
        if ($c['phone']) $out[] = $c;
    }
    return $out;
}

/* ---------------- 요금제 ---------------- */
/** 새 요금제(월 리드 건수 구간 · 페이지 무제한) 켜졌는지 — 관리자 > 알림톡·충전 > 새 요금제 */
function lt_new_plans() { return lt_setting('new_plans', '0') === '1'; }
function lt_plans()
{
    if (lt_new_plans()) return lt_tier_plans(); // 새 요금제: 월 리드 건수로만 구분 (페이지 무제한 · 모든 기능)
    return [
        'basic'  => ['name' => '베이직', 'price' => (int)lt_setting('price_basic', 9900),  'forms' => 3, 'leads' => 300, 'rr' => false, 'pages' => 1, 'excel' => false, 'push' => true,
                     'desc' => '리드폼 3개 · 월 리드 300건'],
        'pro'    => ['name' => '프로',   'price' => (int)lt_setting('price_pro', 19800),   'forms' => 0, 'leads' => 0,   'rr' => true,  'pages' => 1, 'excel' => true, 'push' => true,
                     'desc' => '리드폼 무제한 · 담당자 순번 배정 · 엑셀 받기'],
        'agency' => ['name' => '대행사', 'price' => (int)lt_setting('price_agency', 49500), 'forms' => 0, 'leads' => 0,   'rr' => true,  'pages' => 0, 'excel' => true, 'push' => true,
                     'desc' => '여러 광고주 페이지·채널 관리 · 프로 기능 모두'],
    ];
}
/** 새 요금제 구간: 관리자 > 알림톡·충전 > 새 요금제 에서 바꿔요 */
function lt_tier_list()
{
    $t = json_decode((string)lt_setting('np_tiers', ''), true);
    if (!is_array($t) || !$t) $t = [[2500, 11000], [5000, 22000], [10000, 44000], [20000, 88000], [0, 100000]];
    return $t;
}
function lt_tier_free() { return max(1, (int)lt_setting('np_free', 500)); }
function lt_tier_plans()
{
    $all = ['rr' => true, 'pages' => 0, 'excel' => true, 'push' => true, 'forms' => 0];
    $free = lt_tier_free();
    $p = ['basic' => $all + ['name' => '무료', 'price' => 0, 'leads' => $free, 'free' => true,
          'desc' => '월 리드 '.number_format($free).'건까지 · 페이지 무제한 · 모든 기능']];
    $prev = $free;
    foreach (lt_tier_list() as $r) {
        $l = (int)$r[0]; $k = $l > 0 ? 't'.$l : 'tmax';
        $p[$k] = $all + ['name' => $l > 0 ? '월 '.number_format($l).'건' : '월 '.number_format($prev).'건 넘게', 'price' => (int)$r[1], 'leads' => $l,
            'desc' => ($l > 0 ? '월 리드 '.number_format($l).'건까지' : '리드 수 무제한').' · 페이지 무제한 · 모든 기능'];
        if ($l > 0) $prev = $l;
    }
    return $p;
}
/** 예전 요금제 키(pro·agency)를 새 구간 키로 */
function lt_tier_map($plan)
{
    if (!lt_new_plans()) return $plan;
    $plans = lt_tier_plans();
    if (isset($plans[$plan])) return $plan;
    $keys = array_keys($plans);
    if ($plan === 'agency') return end($keys);
    if (in_array($plan, ['pro', 'basic_old'], true)) return $keys[1] ?? 'basic';
    return 'basic';
}
function lt_plan_info($plan)
{
    $plan = lt_tier_map($plan);
    $plans = lt_plans();
    if ($plan === 'admin') {
        $p = $plans['agency']; $p['name'] = '최고관리자 · 무제한'; $p['price'] = 0; $p['desc'] = '기간·개수 제한 없이 모든 기능';
        return $p;
    }
    if ($plan === 'trial') {
        $p = $plans['agency']; $p['name'] = '무료 체험'; $p['price'] = 0; $p['desc'] = '14일 동안 모든 기능';
        return $p;
    }
    return $plans[$plan] ?? null;
}

/* ---------------- 회원(리드톡 이용 정보) ---------------- */
function lt_member($mb_id, $create = true)
{
    $mb_id = (string)$mb_id;
    if ($mb_id === '') return null;
    $row = sql_fetch("select * from lt_member where mb_id = '".lt_esc($mb_id)."'");
    if (!$row && $create && lt_new_plans()) { // 새 요금제: 체험 없이 베이직(무료)으로 시작
        sql_query("insert into lt_member (mb_id, plan, expire_date, created_at) values ('".lt_esc($mb_id)."', 'basic', NULL, '".lt_now()."')");
        $row = sql_fetch("select * from lt_member where mb_id = '".lt_esc($mb_id)."'");
    }
    if (!$row && $create) {
        $days = (int)lt_setting('trial_days', 14);
        $exp  = date('Y-m-d', strtotime("+{$days} days"));
        sql_query("insert into lt_member (mb_id, plan, expire_date, created_at)
                   values ('".lt_esc($mb_id)."', 'trial', '{$exp}', '".lt_now()."')");
        $row = sql_fetch("select * from lt_member where mb_id = '".lt_esc($mb_id)."'");
    }
    return $row ?: null;
}
// 회원이 자기 알림톡 키(API) 화면을 볼 수 있는지 (그누보드 회원 목록에서 켜고 끄기 · 기본 숨김)
function lt_show_key($lm) { return $lm && (!empty($lm['show_key']) || lt_is_super($lm['mb_id'])); }
function lt_key_hidden_msg() { return '알림톡 발송 연결은 리드톡에서 준비해 드리고 있어요. 고객센터로 문의해 주세요.'; }
// 최고관리자 = 기간·개수 제한 없음
function lt_is_super($mb_id)
{
    global $config;
    return (string)$mb_id !== '' && (string)$mb_id === (string)($config['cf_admin'] ?? '');
}
// 지금 사용 가능한지 (기간 안인지)
function lt_member_active($lm)
{
    if ($lm && lt_is_super($lm['mb_id'])) return true;
    if ($lm && lt_new_plans()) return true; // 새 요금제: 기간이 끝나도 베이직(무료)으로 계속 써요
    if (!$lm || !$lm['plan'] || $lm['plan'] === 'none') return false;
    return $lm['expire_date'] && $lm['expire_date'] >= date('Y-m-d');
}
function lt_member_plan($lm)
{
    if ($lm && lt_is_super($lm['mb_id'])) return lt_plan_info('admin');
    if ($lm && lt_new_plans()) {
        $k = lt_tier_map($lm['plan']);
        $paid = $k !== 'basic' && $lm['expire_date'] && $lm['expire_date'] >= date('Y-m-d');
        return lt_plan_info($paid ? $k : 'basic');
    }
    return lt_member_active($lm) ? lt_plan_info($lm['plan']) : null;
}
/** 지금 실제로 쓰는 요금제 키 */
function lt_member_plan_key($lm)
{
    if ($lm && lt_is_super($lm['mb_id'])) return 'admin';
    if ($lm && lt_new_plans()) { $k = lt_tier_map($lm['plan']); return $k !== 'basic' && $lm['expire_date'] && $lm['expire_date'] >= date('Y-m-d') ? $k : 'basic'; }
    return $lm['plan'] ?? 'none';
}

/**
 * 새 요금제 켜기 — 기존 회원 옮기기 (한 번만)
 *  · 무료 체험·없음 → 베이직(무료)
 *  · 유료 회원: 남은 날짜 × 예전 월요금 ÷ 30 = 남은 가치 → 새 요금제 기준 날짜로 바꿔서 바로 적용
 *    (예전 베이직은 새 베이직이 무료라 프로로 옮겨요)
 */
function lt_new_plans_migrate()
{
    if (lt_setting('new_plans_migrated', '') !== '') return 0;
    $old = ['basic' => (int)lt_setting('price_basic', 9900), 'pro' => (int)lt_setting('price_pro', 19800), 'agency' => (int)lt_setting('price_agency', 49500)];
    $tp = lt_tier_plans(); $tk = array_keys($tp); $first = $tk[1] ?? 'basic'; $last = end($tk);
    $n = 0; $today = date('Y-m-d');
    $r = sql_query("select * from lt_member");
    while ($m = sql_fetch_array($r)) {
        if (lt_is_super($m['mb_id'])) continue;
        $id = lt_esc($m['mb_id']);
        if (isset($old[$m['plan']]) && $m['expire_date'] && $m['expire_date'] >= $today) {
            $to = $m['plan'] === 'agency' ? $last : $first; // 예전 대행사 → 가장 큰 구간, 그 밖 유료 → 첫 유료 구간
            $left = max(1, (int)floor((strtotime($m['expire_date']) - strtotime($today)) / 86400));
            $days = max(1, (int)round($left * $old[$m['plan']] / max(1, (int)$tp[$to]['price'])));
            $exp = date('Y-m-d', strtotime("+{$days} days"));
            $bn = in_array($m['bill_next'] ?? '', ['basic', ''], true) ? '' : (($m['bill_next'] === 'agency') ? $last : $first);
            sql_query("update lt_member set plan='{$to}', expire_date='{$exp}', bill_next='".lt_esc($bn)."' where mb_id='{$id}'");
            lt_push($m['mb_id'], 'paid', '🎁 새 요금제로 옮겨 드렸어요', '남은 기간을 새 요금제('.$tp[$to]['name'].')로 바꿔 '.$exp.'까지 쓸 수 있어요.', 'plan.php');
        } else {
            sql_query("update lt_member set plan='basic', expire_date=NULL where mb_id='{$id}'");
        }
        $n++;
    }
    lt_setting_set('new_plans_migrated', lt_now());
    return $n;
}
function lt_days_left($lm)
{
    if (!$lm || !$lm['expire_date']) return 0;
    return (int)floor((strtotime($lm['expire_date'].' 23:59:59') - time()) / 86400) + 0;
}
// 이번 달 발송 처리한 리드 수
function lt_month_lead_count($mb_id)
{
    $r = sql_fetch("select count(*) cnt from lt_lead where mb_id = '".lt_esc($mb_id)."'
                    and received_at >= '".date('Y-m-01 00:00:00')."' and send_status in ('sent','partial','fail')");
    return (int)$r['cnt'];
}

/* ---------------- 로그인 확인 ---------------- */
function lt_require_member()
{
    global $is_member, $member;
    if (!$is_member) {
        header('Location: '.G5_BBS_URL.'/login.php?url='.urlencode($_SERVER['REQUEST_URI'] ?? '/lt/'));
        exit;
    }
    return lt_member($member['mb_id']);
}
function lt_require_admin()
{
    global $is_admin;
    lt_require_member();
    if ($is_admin !== 'super') lt_go(LT_URL, '관리자만 들어갈 수 있어요.', 'err');
}

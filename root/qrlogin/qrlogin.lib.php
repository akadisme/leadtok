<?php
/*
 * QR 승인 로그인 - 공용 함수
 * 그누보드5 + PHP 7.x~8.x 호환 (코디야 QR 로그인을 리드톡으로 옮김)
 */
if (!defined('_GNUBOARD_')) exit;

define('QRL_TABLE',     G5_TABLE_PREFIX.'qrlogin');
define('QRL_LOG_TABLE', G5_TABLE_PREFIX.'qrlogin_log');

// 보안 헤더 (다른 사이트에서 iframe 으로 감싸 클릭 유도하는 공격 차단, 캐시 금지)
function qrl_headers($json = false)
{
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    if ($json) header('Content-Type: application/json; charset=utf-8');
    else       header('Content-Type: text/html; charset=utf-8');
}

// 테이블 자동 생성 (처음 실행 시)
function qrl_install()
{
    sql_query("CREATE TABLE IF NOT EXISTS `".QRL_TABLE."` (
        `ql_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `ql_token_hash` char(64) NOT NULL DEFAULT '',
        `ql_pc_hash` char(64) NOT NULL DEFAULT '',
        `ql_code` char(4) NOT NULL DEFAULT '',
        `ql_status` varchar(10) NOT NULL DEFAULT 'pending',
        `ql_pc_ip` varchar(45) NOT NULL DEFAULT '',
        `ql_pc_ua` varchar(255) NOT NULL DEFAULT '',
        `ql_created` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
        `ql_expires` int(10) unsigned NOT NULL DEFAULT '0',
        `ql_fail` tinyint(3) unsigned NOT NULL DEFAULT '0',
        `ql_mb_id` varchar(20) NOT NULL DEFAULT '',
        `ql_ap_ip` varchar(45) NOT NULL DEFAULT '',
        `ql_ap_ua` varchar(255) NOT NULL DEFAULT '',
        `ql_ap_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
        `ql_done_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
        PRIMARY KEY (`ql_id`),
        UNIQUE KEY `ql_token_hash` (`ql_token_hash`),
        KEY `ql_pc_ip` (`ql_pc_ip`, `ql_created`)
    ) DEFAULT CHARSET=utf8", false);

    sql_query("CREATE TABLE IF NOT EXISTS `".QRL_LOG_TABLE."` (
        `lg_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `ql_id` int(10) unsigned NOT NULL DEFAULT '0',
        `lg_event` varchar(20) NOT NULL DEFAULT '',
        `mb_id` varchar(20) NOT NULL DEFAULT '',
        `lg_ip` varchar(45) NOT NULL DEFAULT '',
        `lg_ua` varchar(255) NOT NULL DEFAULT '',
        `lg_memo` varchar(255) NOT NULL DEFAULT '',
        `lg_datetime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
        PRIMARY KEY (`lg_id`),
        KEY `lg_event` (`lg_event`, `lg_datetime`),
        KEY `mb_id` (`mb_id`, `lg_datetime`),
        KEY `lg_ip` (`lg_ip`, `lg_datetime`)
    ) DEFAULT CHARSET=utf8", false);
}

function qrl_esc($s)
{
    return sql_real_escape_string((string)$s);
}

function qrl_ip()
{
    $ip = function_exists('get_real_client_ip') ? get_real_client_ip() : $_SERVER['REMOTE_ADDR'];
    return substr(preg_replace('/[^0-9a-fA-F:.]/', '', $ip), 0, 45);
}

function qrl_ua()
{
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    return mb_substr($ua, 0, 250, 'UTF-8');
}

function qrl_random_hex($bytes)
{
    return bin2hex(random_bytes($bytes));
}

function qrl_hash($s)
{
    return hash('sha256', $s);
}

function qrl_affected_rows()
{
    global $g5;
    if (function_exists('mysqli_affected_rows') && G5_MYSQLI_USE) return mysqli_affected_rows($g5['connect_db']);
    return mysql_affected_rows($g5['connect_db']);
}

// 기록 남기기
function qrl_log($ql_id, $event, $mb_id = '', $memo = '')
{
    sql_query(" insert into `".QRL_LOG_TABLE."`
                set ql_id = '".(int)$ql_id."',
                    lg_event = '".qrl_esc($event)."',
                    mb_id = '".qrl_esc($mb_id)."',
                    lg_ip = '".qrl_esc(qrl_ip())."',
                    lg_ua = '".qrl_esc(qrl_ua())."',
                    lg_memo = '".qrl_esc(mb_substr($memo, 0, 250, 'UTF-8'))."',
                    lg_datetime = '".G5_TIME_YMDHIS."' ", false);
}

// 오래된 기록 정리 (가끔 실행)
function qrl_cleanup()
{
    global $qrl_cfg;
    if (mt_rand(1, 50) != 1) return;
    $days = max(7, (int)$qrl_cfg['keep_days']);
    $limit = date('Y-m-d H:i:s', G5_SERVER_TIME - 86400 * $days);
    sql_query(" delete from `".QRL_TABLE."` where ql_created < '{$limit}' ", false);
    sql_query(" delete from `".QRL_LOG_TABLE."` where lg_datetime < '{$limit}' ", false);
    // 만료된 대기 요청 상태 정리
    sql_query(" update `".QRL_TABLE."` set ql_status = 'expired'
                where ql_status in ('pending','approved') and ql_expires < '".G5_SERVER_TIME."' ", false);
}

// 사람이 읽기 쉬운 브라우저/OS 이름
function qrl_browser_name($ua)
{
    $os = '알 수 없는 기기';
    if (preg_match('/iPhone|iPad|iPod/i', $ua))      $os = 'iPhone/iPad';
    else if (preg_match('/Android/i', $ua))          $os = 'Android';
    else if (preg_match('/Windows/i', $ua))          $os = 'Windows PC';
    else if (preg_match('/Macintosh|Mac OS X/i', $ua)) $os = 'Mac';
    else if (preg_match('/Linux/i', $ua))            $os = 'Linux';

    $br = '브라우저';
    if (preg_match('/Edg\//i', $ua))                 $br = 'Edge';
    else if (preg_match('/Whale/i', $ua))            $br = '네이버 웨일';
    else if (preg_match('/SamsungBrowser/i', $ua))   $br = '삼성 인터넷';
    else if (preg_match('/KAKAOTALK/i', $ua))        $br = '카카오톡 브라우저';
    else if (preg_match('/NAVER/i', $ua))            $br = '네이버 앱';
    else if (preg_match('/OPR\//i', $ua))            $br = 'Opera';
    else if (preg_match('/Firefox\//i', $ua))        $br = 'Firefox';
    else if (preg_match('/Chrome\//i', $ua))         $br = 'Chrome';
    else if (preg_match('/Safari\//i', $ua))         $br = 'Safari';
    else if (preg_match('/Trident|MSIE/i', $ua))     $br = 'Internet Explorer';

    return $os.' / '.$br;
}

// 이 회원이 QR 로그인을 쓸 수 있는가
function qrl_member_allowed($mb)
{
    global $qrl_cfg, $config;
    if (!$mb || empty($mb['mb_id'])) return '회원 정보가 없습니다.';
    if ($mb['mb_intercept_date'] && $mb['mb_intercept_date'] <= date('Ymd', G5_SERVER_TIME)) return '접근이 금지된 아이디입니다.';
    if ($mb['mb_leave_date'] && $mb['mb_leave_date'] <= date('Ymd', G5_SERVER_TIME)) return '탈퇴한 아이디입니다.';
    if ($config['cf_admin'] == $mb['mb_id']) {
        if (!$qrl_cfg['allow_admin']) return '최고관리자는 QR 로그인이 꺼져 있습니다.';
        return '';
    }
    if ((int)$mb['mb_level'] < (int)$qrl_cfg['min_level']) return 'QR 로그인을 사용할 수 없는 회원등급입니다.';
    if (function_exists('is_use_email_certify') && is_use_email_certify() && !preg_match('/[1-9]/', $mb['mb_email_certify'])) return '메일인증을 먼저 완료해 주세요.';
    return '';
}

// 그누보드 기본 로그인(bbs/login_check.php)과 같은 방식으로 세션 생성
function qrl_do_login($mb)
{
    global $config, $g5;

    // 세션 고정 공격 방지: 로그인 순간 세션 ID 교체
    if (function_exists('session_regenerate_id')) @session_regenerate_id(true);

    set_session('ss_mb_id', $mb['mb_id']);
    set_session('ss_mb_key', md5($mb['mb_datetime'] . get_real_client_ip() . $_SERVER['HTTP_USER_AGENT']));
    if (function_exists('update_auth_session_token')) update_auth_session_token($mb['mb_datetime']);

    // [2차인증] QR 승인은 이미 휴대폰 인증을 마친 폰에서만 가능하므로 PC 쪽 문자 인증은 생략
    // (공용 PC이므로 '기기 기억'은 하지 않음 → 이 로그인 세션 동안만 인정)
    if (is_file(G5_PATH.'/auth2/lib.php')) {
        include_once(G5_PATH.'/auth2/lib.php');
        if (function_exists('a2_is_hp_verified') && a2_is_hp_verified($mb['mb_id'])) {
            set_session('ss_a2_ok', $mb['mb_id']);
        }
    }

    // 공용 PC 이므로 자동로그인 쿠키는 항상 지움 (리드톡 10년 로그인 열쇠도 만들지 않음)
    set_cookie('ck_mb_id', '', 0);
    set_cookie('ck_auto', '', 0);
    if (function_exists('lt_keep_set_cookie')) lt_keep_set_cookie('', 0);

    // 포인트 합계 갱신 (기본 로그인과 동일)
    if (!empty($config['cf_use_point']) && function_exists('get_point_sum')) {
        $sum_point = get_point_sum($mb['mb_id']);
        sql_query(" update {$g5['member_table']} set mb_point = '".(int)$sum_point."' where mb_id = '".qrl_esc($mb['mb_id'])."' ", false);
    }
}

// 로그인 후 이동할 주소 (같은 사이트 안의 경로만 허용)
function qrl_safe_return_url($url)
{
    $url = trim((string)$url);
    if ($url === '' || !preg_match('#^/[^/\\\\]#', $url) || preg_match('/[\r\n]/', $url)) return G5_URL;
    $pu = @parse_url(G5_URL);
    $host_url = $pu['scheme'].'://'.$pu['host'].(isset($pu['port']) ? ':'.$pu['port'] : '');
    return $host_url.$url;
}

function qrl_json($arr)
{
    qrl_headers(true);
    echo json_encode($arr);
    exit;
}

function qrl_h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// 공통 HTML 머리/꼬리
function qrl_page_head($title)
{
    qrl_headers(false);
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="referrer" content="no-referrer">';
    echo '<meta name="robots" content="noindex,nofollow">';
    echo '<title>'.qrl_h($title).'</title>';
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/static/pretendard.min.css">';
    echo '<link rel="icon" href="'.G5_URL.'/lt/assets/icon/favicon.ico" sizes="any">';
    echo '<link rel="stylesheet" href="'.G5_URL.'/qrlogin/qrlogin.css?v=3">';
    echo '</head><body><main class="qrl-wrap"><div class="qrl-box"><a class="qrl-brand" href="'.G5_URL.'/lt/"><img src="'.G5_URL.'/lt/assets/icon/icon192.png" alt="">리드톡</a>';
}

function qrl_page_tail()
{
    echo '</div></main></body></html>';
}

qrl_install();
qrl_cleanup();

<?php
/**
 * 리드톡 채팅 고객센터 (코디야 채팅 고객센터를 그대로 옮김)
 *  - 고객(회원·비회원) : 화면 오른쪽 아래 💬 버튼 → 자주 묻는 질문 → 상담원 채팅
 *  - 관리자·상담원    : /lt/adm/chat.php 에서 "리드톡 고객센터" 이름으로 답변
 *  - 알림             : 상담원 화면을 열어 두면 소리·PC 알림 (리드톡 앱이 나오면 앱 푸시로)
 */
if (!defined('_GNUBOARD_')) exit;

$g5['cd_chat_room_table']  = 'lt_chat_room';
$g5['cd_chat_msg_table']   = 'lt_chat_msg';
$g5['cd_chat_faq_table']   = 'lt_chat_faq';
$g5['cd_chat_agent_table'] = 'lt_chat_agent';

if (!function_exists('cd_clean')) {
    /** 글자 정리 (보이지 않는 글자 빼고 길이 자르기) */
    function cd_clean($s, $max = 1000)
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$s);
        $s = str_replace("\r\n", "\n", $s);
        return trim(mb_substr($s, 0, $max, 'UTF-8'));
    }
}

function cd_chat_db()
{
    global $g5, $config;
    static $done = false;
    if ($done) return; $done = true;
    $flag = G5_DATA_PATH.'/leadtok_chat_v1.flag';
    if (is_file($flag)) return;
    sql_query("CREATE TABLE IF NOT EXISTS `{$g5['cd_chat_room_table']}` (
        `rm_id` int unsigned NOT NULL AUTO_INCREMENT,
        `rm_key` char(32) NOT NULL DEFAULT '',
        `mb_id` varchar(20) NOT NULL DEFAULT '',
        `rm_name` varchar(40) NOT NULL DEFAULT '',
        `rm_hp` varchar(20) NOT NULL DEFAULT '',
        `rm_need` tinyint NOT NULL DEFAULT 0,
        `rm_unread_user` int NOT NULL DEFAULT 0,
        `rm_last_msg` varchar(120) NOT NULL DEFAULT '',
        `rm_last_at` datetime NULL,
        `rm_off_at` datetime NULL,
        `rm_page` varchar(200) NOT NULL DEFAULT '',
        `rm_ip` varchar(45) NOT NULL DEFAULT '',
        `rm_ua` varchar(200) NOT NULL DEFAULT '',
        `rm_created` datetime NOT NULL,
        PRIMARY KEY (`rm_id`),
        UNIQUE KEY `rm_key` (`rm_key`),
        KEY `mb_id` (`mb_id`),
        KEY `need_last` (`rm_need`, `rm_last_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", false);
    sql_query("CREATE TABLE IF NOT EXISTS `{$g5['cd_chat_msg_table']}` (
        `cm_id` int unsigned NOT NULL AUTO_INCREMENT,
        `rm_id` int unsigned NOT NULL DEFAULT 0,
        `cm_from` varchar(5) NOT NULL DEFAULT 'user',
        `mb_id` varchar(20) NOT NULL DEFAULT '',
        `cm_text` text NOT NULL,
        `cm_at` datetime NOT NULL,
        PRIMARY KEY (`cm_id`),
        KEY `rm_id` (`rm_id`, `cm_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", false);
    sql_query("CREATE TABLE IF NOT EXISTS `{$g5['cd_chat_faq_table']}` (
        `fq_id` int unsigned NOT NULL AUTO_INCREMENT,
        `fq_q` varchar(100) NOT NULL DEFAULT '',
        `fq_a` text NOT NULL,
        `fq_order` int NOT NULL DEFAULT 0,
        `fq_hits` int NOT NULL DEFAULT 0,
        `fq_use` tinyint NOT NULL DEFAULT 1,
        PRIMARY KEY (`fq_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", false);
    sql_query("CREATE TABLE IF NOT EXISTS `{$g5['cd_chat_agent_table']}` (
        `mb_id` varchar(20) NOT NULL DEFAULT '',
        `ag_created` datetime NOT NULL,
        PRIMARY KEY (`mb_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", false);

    // 처음 자주 묻는 질문 (관리자 화면에서 고치세요)
    $c = sql_fetch(" select count(*) c from {$g5['cd_chat_faq_table']} ", false);
    if ($c && !(int)$c['c']) {
        $faq = array(
            array('리드톡은 어떤 서비스예요?', "메타(페이스북·인스타그램)와 당근 리드폼으로 들어온 고객 문의를 한곳에 모아 주고, 들어오자마자 카카오 알림톡으로 바로 알려 주는 서비스예요.\n관리자와 담당자에게 순서대로 나눠 보낼 수도 있어요."),
            array('무료로 써 볼 수 있나요?', "네, 가입하면 14일 동안 모든 기능을 무료로 써 볼 수 있어요.\n체험이 끝나면 [나의 요금제]에서 요금제를 골라 신청하면 돼요."),
            array('요금제는 어떻게 신청해요?', "로그인 후 [나의 요금제]에서 요금제와 개월 수를 고르고 신청해 주세요.\n지금은 계좌 입금으로 받고 있고, 입금이 확인되면 바로 열어 드려요."),
            array('메타 리드폼은 어떻게 연결해요?', "[메타 연결]에서 [페이스북으로 연결하기]를 누르고, 리드를 받을 페이지를 고르면 끝이에요.\n그다음 [폼·발송 설정]에서 양식마다 알림톡 템플릿과 받는 사람을 정해 주세요."),
            array('당근 리드폼은 어떻게 연결해요?', "당근 리드폼 결과가 쌓이는 구글 시트를 [당근 연결]에 나오는 이메일 주소에 '보기 권한'으로 공유한 뒤, 시트 주소를 넣어 주세요.\n5분마다 새 리드를 가져와요."),
            array('알림톡이 안 와요', "① [내 정보]에 알림톡 API 키가 들어가 있는지\n② [폼·발송 설정]에서 그 양식이 '켜짐'인지\n③ 템플릿이 '승인'된 상태인지 확인해 주세요.\n그래도 안 되면 여기에 양식 이름을 남겨 주세요. 바로 확인해 드릴게요."),
        );
        foreach ($faq as $i => $f) sql_query(" insert into {$g5['cd_chat_faq_table']} set fq_q = '".sql_real_escape_string($f[0])."', fq_a = '".sql_real_escape_string($f[1])."', fq_order = '".($i + 1)."' ", false);
    }
    // 처음 상담원 = 최고관리자
    if (!empty($config['cf_admin'])) sql_query(" insert ignore into {$g5['cd_chat_agent_table']} set mb_id = '".sql_real_escape_string($config['cf_admin'])."', ag_created = '".G5_TIME_YMDHIS."' ", false);
    @file_put_contents($flag, date('Y-m-d H:i:s'));
}

/** 설정 (cd_config 표에 저장) */
function cd_chat_cfg($k)
{
    $def = array(
        'chat_on'      => '1',
        'chat_name'    => '리드톡 고객센터',
        'chat_days'    => '1,2,3,4,5',
        'chat_from'    => '10:00',
        'chat_to'      => '18:00',
        'chat_welcome' => "안녕하세요, 리드톡 고객센터예요\n아래에서 궁금한 걸 눌러 보시거나, 편하게 물어봐 주세요.",
        'chat_off'     => "지금은 상담 시간이 아니에요.\n남겨 주시면 상담 시간에 바로 답변드릴게요.",
    );
    $v = lt_setting($k, '');
    if ($v === '' || $v === null) $v = isset($def[$k]) ? $def[$k] : '';
    return (string)$v;
}
function cd_chat_cfg_set($k, $v) { lt_setting_set($k, (string)$v); }

/** 지금 상담 시간인가 */
function cd_chat_is_open($ts = null)
{
    $ts = $ts ?: G5_SERVER_TIME;
    $days = array_filter(explode(',', cd_chat_cfg('chat_days')), 'strlen');
    $w = (int)date('N', $ts); // 1=월 … 7=일
    if (!in_array((string)$w, $days, true)) return false;
    $hm = date('H:i', $ts);
    return ($hm >= cd_chat_cfg('chat_from') && $hm < cd_chat_cfg('chat_to'));
}
/** "평일 10:00~18:00" 같은 글 */
function cd_chat_hours_text()
{
    $names = array(1 => '월', 2 => '화', 3 => '수', 4 => '목', 5 => '금', 6 => '토', 7 => '일');
    $days = array_values(array_filter(explode(',', cd_chat_cfg('chat_days')), 'strlen'));
    $d = implode(',', $days);
    if ($d === '1,2,3,4,5') $t = '평일';
    else if ($d === '1,2,3,4,5,6') $t = '월~토';
    else if ($d === '1,2,3,4,5,6,7') $t = '매일';
    else { $t = ''; foreach ($days as $x) $t .= isset($names[(int)$x]) ? $names[(int)$x] : ''; $t = $t !== '' ? implode('·', preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY)) : '-'; }
    return $t.' '.cd_chat_cfg('chat_from').'~'.cd_chat_cfg('chat_to');
}

/** 상담원(관리자 포함)인가 */
function cd_chat_is_agent($mb_id)
{
    global $g5, $config;
    if ($mb_id === '') return false;
    if (!empty($config['cf_admin']) && $mb_id === $config['cf_admin']) return true;
    cd_chat_db();
    $r = sql_fetch(" select mb_id from {$g5['cd_chat_agent_table']} where mb_id = '".sql_real_escape_string($mb_id)."' ", false);
    return !empty($r['mb_id']);
}
function cd_chat_agents()
{
    global $g5, $config;
    cd_chat_db();
    $out = array();
    $res = sql_query(" select a.mb_id, a.ag_created, m.mb_name, m.mb_nick, m.mb_hp from {$g5['cd_chat_agent_table']} a left join {$g5['member_table']} m on m.mb_id = a.mb_id order by a.ag_created ", false);
    while ($res && ($r = sql_fetch_array($res))) $out[$r['mb_id']] = $r;
    if (!empty($config['cf_admin']) && !isset($out[$config['cf_admin']])) $out = array($config['cf_admin'] => array('mb_id' => $config['cf_admin'], 'mb_name' => '최고관리자', 'mb_nick' => '', 'mb_hp' => '', 'ag_created' => '')) + $out;
    return $out;
}

/** 답변 기다리는 대화 수 (상담원 메뉴 배지) */
function cd_chat_need_count()
{
    global $g5;
    cd_chat_db();
    $r = sql_fetch(" select count(*) c from {$g5['cd_chat_room_table']} where rm_need = 1 ", false);
    return $r ? (int)$r['c'] : 0;
}

/** 메시지 넣기 */
function cd_chat_add($rm_id, $from, $text, $mb_id = '')
{
    global $g5;
    $text = function_exists('cd_clean') ? cd_clean($text, 2000) : trim(mb_substr($text, 0, 2000, 'UTF-8'));
    if ($text === '') return 0;
    sql_query(" insert into {$g5['cd_chat_msg_table']} set rm_id = '".(int)$rm_id."', cm_from = '".sql_real_escape_string($from)."', mb_id = '".sql_real_escape_string($mb_id)."',
                cm_text = '".sql_real_escape_string($text)."', cm_at = '".G5_TIME_YMDHIS."' ");
    $id = (int)sql_insert_id();
    $short = mb_substr(preg_replace('/\s+/u', ' ', $text), 0, 110, 'UTF-8');
    $set = " rm_last_msg = '".sql_real_escape_string(($from === 'user' ? '' : '↳ ').$short)."', rm_last_at = '".G5_TIME_YMDHIS."' ";
    if ($from === 'user') $set .= ", rm_need = 1 ";
    if ($from === 'admin') $set .= ", rm_need = 0, rm_unread_user = rm_unread_user + 1 ";
    if ($from === 'bot') $set .= ", rm_unread_user = rm_unread_user + 1 ";
    sql_query(" update {$g5['cd_chat_room_table']} set $set where rm_id = '".(int)$rm_id."' ");
    return $id;
}

/** 새 문의 → 관리자·상담원 앱 푸시 / 답변 → 회원 앱 푸시 (앱이 대기열을 가져가 보냄) */
function cd_chat_push_agents($room, $cm_id, $text)
{
    if (!function_exists('cd_push_once')) return;
    $who = $room['rm_name'] !== '' ? $room['rm_name'].($room['mb_id'] === '' ? '(비회원)' : '') : ($room['mb_id'] !== '' ? $room['mb_id'] : '비회원 방문자');
    foreach (cd_chat_agents() as $ag) {
        cd_push_once($ag['mb_id'], 'chat_in', $cm_id.'-'.$ag['mb_id'], '새 문의 · '.$who, mb_substr($text, 0, 80, 'UTF-8'), LT_URL.'/adm/chat.php?rm='.(int)$room['rm_id']);
    }
}
function cd_chat_push_user($room, $cm_id, $text)
{
    if (!function_exists('cd_push_once') || $room['mb_id'] === '') return;
    cd_push_once($room['mb_id'], 'chat_re', (string)$cm_id, cd_chat_cfg('chat_name').' 답변이 왔어요', mb_substr($text, 0, 80, 'UTF-8'), LT_URL.'/?chat=1');
}

/** 화면 아래 💬 버튼 넣기 (theme tail 에서 부름) */
function cd_chat_widget()
{
    global $member, $is_member;
    if (cd_chat_cfg('chat_on') !== '1') return '';
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    if (strpos($script, '/'.G5_ADMIN_DIR.'/') !== false || strpos($script, '/lt/adm/chat.php') !== false || strpos($script, '/qrlogin/') !== false) return '';
    $opt = array(
        'api'   => LT_URL.'/chat/api.php',
        'name'  => cd_chat_cfg('chat_name'),
        'member'=> $is_member ? 1 : 0,
        'agent' => ($is_member && cd_chat_is_agent($member['mb_id'])) ? LT_URL.'/adm/chat.php' : '',
        'icon'  => LT_URL.'/assets/icon/icon192.png',
    );
    return '<link rel="stylesheet" href="'.LT_URL.'/chat/chat.css?v='.@filemtime(LT_PATH.'/chat/chat.css').'">'
        .'<script>window.CD_CHAT='.json_encode($opt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).';</script>'
        .'<script src="'.LT_URL.'/chat/chat.js?v='.@filemtime(LT_PATH.'/chat/chat.js').'" defer></script>';
}

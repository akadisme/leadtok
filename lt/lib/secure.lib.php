<?php
/* 로그인 보안: 새 기기 로그인 알림 · 2단계 인증(카카오 알림톡 인증번호) — 로그인 순간 처리는 extend/a02_lt_secure.extend.php */
if (!defined('_GNUBOARD_')) exit;

function lt_ua_label($ua)
{
    $ua = (string)$ua; $os = '기기'; $br = '브라우저';
    if (strpos($ua, 'LeadtokApp/') !== false) $br = '리드톡 앱';
    elseif (preg_match('/Edg\//', $ua)) $br = '엣지'; elseif (preg_match('/SamsungBrowser/', $ua)) $br = '삼성 인터넷';
    elseif (preg_match('/NAVER/', $ua)) $br = '네이버 앱'; elseif (preg_match('/KAKAOTALK/', $ua)) $br = '카카오톡';
    elseif (preg_match('/Chrome\//', $ua)) $br = '크롬'; elseif (preg_match('/Safari\//', $ua)) $br = '사파리'; elseif (preg_match('/Firefox\//', $ua)) $br = '파이어폭스';
    if (preg_match('/iPhone/', $ua)) $os = '아이폰'; elseif (preg_match('/iPad/', $ua)) $os = '아이패드'; elseif (preg_match('/Android/', $ua)) $os = '안드로이드';
    elseif (preg_match('/Windows/', $ua)) $os = '윈도우 PC'; elseif (preg_match('/Mac OS X/', $ua)) $os = '맥';
    return $os.' · '.$br;
}
/** 아직 안 보낸 새 기기 로그인 알림 보내기 ($mb_id 없으면 전체 · 자동실행) */
function lt_login_alerts($mb_id = null)
{
    if (!sql_fetch("show tables like 'lt_login_log'", false)) return 0;
    $w = "alerted=0 and ok=1 and created_at > '".date('Y-m-d H:i:s', time() - 86400)."'".($mb_id !== null ? " and mb_id='".lt_esc($mb_id)."'" : '');
    $r = sql_query("select * from lt_login_log where {$w} order by id limit 50");
    $n = 0;
    while ($l = sql_fetch_array($r)) {
        sql_query("update lt_login_log set alerted=1 where id='".(int)$l['id']."'");
        if (!function_exists('lt_has_app') || lt_has_app($l['mb_id'])) // 앱을 깐 회원은 앱 알림, 아니면 메일
            lt_push($l['mb_id'], 'new_login', '🔐 새 기기에서 로그인했어요', lt_ua_label($l['ua']).' · IP '.$l['ip'].' · '.substr($l['created_at'], 5, 11).' · 본인이 아니면 눌러서 비밀번호를 바꿔 주세요.', 'my.php#security');
        elseif (function_exists('lt_mail_login')) lt_mail_login($l, lt_ua_label($l['ua']));
        $n++;
    }
    return $n;
}
/** 2단계 인증을 쓸 수 있는지 (리드톡 기본 채널 + 승인된 인증번호 템플릿) */
function lt_otp_ready()
{
    if (lt_setting('wt_on') !== '1' || lt_wt_ready() !== '') return false;
    $t = lt_tpl_row((int)lt_setting('otp_tpl', 0));
    return $t && $t['insp'] === 'APR' && lt_default_channel();
}
/** 인증번호 보내기 (회원 휴대폰 · 비용은 리드톡 부담) */
function lt_otp_send($mb_id)
{
    $mb = get_member($mb_id); $phone = lt_phone($mb['mb_hp'] ?? '');
    if ($phone === '') return ['ok' => false, 'msg' => '회원정보에 휴대폰 번호가 없어요.'];
    if (!lt_otp_ready()) return ['ok' => false, 'msg' => '인증번호 발송을 준비하고 있어요.'];
    $code = (string)random_int(100000, 999999);
    set_session('lt_otp_code', json_encode(['h' => hash('sha256', $mb_id.'|'.$code), 'exp' => time() + 300, 'try' => 0, 'sent' => time()]));
    $t = lt_tpl_row((int)lt_setting('otp_tpl')); $def = lt_default_channel();
    $vars = []; foreach (lt_tpl_vars($t) as $v) $vars[$v] = $code;
    $gid = lt_msg_group_new('', 'notice', '로그인 인증번호 · '.$mb_id);
    $r = lt_msg_send('', $gid, [['tpl' => $t, 'sender_key' => $def['sender_key'], 'phone' => $phone, 'who' => $mb_id, 'vars' => $vars]]);
    $ok = !empty($r['items'][0]['ok']);
    return ['ok' => $ok, 'msg' => $ok ? substr($phone, 0, 3).'-****-'.substr($phone, -4).' 카카오톡으로 인증번호를 보냈어요.' : '보내지 못했어요: '.($r['items'][0]['msg'] ?? '')];
}
function lt_otp_check($mb_id, $code)
{
    $o = json_decode((string)get_session('lt_otp_code'), true);
    if (!$o || $o['exp'] < time()) return ['ok' => false, 'msg' => '인증번호 시간이 지났어요. 다시 받아 주세요.'];
    if ($o['try'] >= 5) return ['ok' => false, 'msg' => '5번 틀렸어요. 인증번호를 다시 받아 주세요.'];
    if (!hash_equals($o['h'], hash('sha256', $mb_id.'|'.preg_replace('/[^0-9]/', '', (string)$code)))) {
        $o['try']++; set_session('lt_otp_code', json_encode($o));
        return ['ok' => false, 'msg' => '인증번호가 맞지 않아요. ('.$o['try'].'/5)'];
    }
    set_session('lt_otp_code', '');
    return ['ok' => true, 'msg' => ''];
}

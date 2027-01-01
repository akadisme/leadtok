<?php
/**
 * 📧 리드톡 메일 (다이렉트센드)
 *  · 코디야와 같은 다이렉트센드 계정을 그대로 씀: 코디야 설정 파일(/var/www/html/data/contact.config.php)을 읽어요
 *  · 관리자 > 설정 > 메일 에 아이디·키를 따로 넣으면 그 값을 먼저 씀
 *  · 그누보드 기본 메일(가입 메일 인증·비밀번호 찾기)도 extend/a03_lt_mail.extend.php 에서 이걸로 보냄
 *  · 이 파일은 그누보드 extend 단계에서도 읽혀서 리드톡 다른 라이브러리 없이 돌아가게 만들었어요
 */
if (!defined('_GNUBOARD_')) exit;

if (!defined('LT_DS_SHARED')) define('LT_DS_SHARED', '/var/www/html/data/contact.config.php'); // 코디야 다이렉트센드 설정
if (!defined('LT_ENC_KEY') && is_file(G5_PATH.'/lt/config.php')) include_once(G5_PATH.'/lt/config.php');

function lt_ml_set($k, $d = '')
{
    if (function_exists('lt_setting')) return lt_setting($k, $d);
    static $c = null;
    if ($c === null) { $c = []; $r = sql_query("select k, v from lt_setting where k like 'ds\\_%'", false); if ($r) while ($row = sql_fetch_array($r)) $c[$row['k']] = $row['v']; }
    return (isset($c[$k]) && $c[$k] !== '') ? $c[$k] : $d;
}
function lt_ml_dec($enc)
{
    if (function_exists('lt_dec')) return lt_dec($enc);
    if (!$enc || !defined('LT_ENC_KEY')) return '';
    $raw = base64_decode($enc); if (strlen($raw) < 17) return '';
    $p = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', hash('sha256', LT_ENC_KEY, true), OPENSSL_RAW_DATA, substr($raw, 0, 16));
    return $p === false ? '' : $p;
}
/** 코디야 설정 파일 읽기 */
function lt_ds_shared()
{
    static $s = null;
    if ($s !== null) return $s;
    $s = [];
    if (@is_readable(LT_DS_SHARED)) {
        $d = (string)@file_get_contents(LT_DS_SHARED);
        if (strlen($d) > 46) { $u = @unserialize(base64_decode(substr($d, 46))); if (is_array($u)) $s = $u; }
    }
    return $s;
}
/** 지금 쓰는 설정 [user, key, sender, name, from('lt'|'codiya'|'')] */
function lt_ds_conf()
{
    $sh = lt_ds_shared();
    $user = trim((string)lt_ml_set('ds_user', '')); $key = lt_ml_dec(lt_ml_set('ds_key', ''));
    $from = ($user !== '' && $key !== '') ? 'lt' : '';
    if ($from === '' && !empty($sh['ds_user_id']) && !empty($sh['ds_api_key'])) { $user = $sh['ds_user_id']; $key = $sh['ds_api_key']; $from = 'codiya'; }
    return ['user' => $user, 'key' => $key, 'from' => $from,
            'sender' => trim((string)lt_ml_set('ds_sender', 'noreply@leadtok.kr')), 'name' => trim((string)lt_ml_set('ds_name', '리드톡')),
            'shared_sender' => (string)($sh['ds_sender_email'] ?? ''), 'shared_ok' => !empty($sh['ds_user_id']) && !empty($sh['ds_api_key'])];
}
function lt_ds_post($path, $data)
{
    if (!function_exists('curl_init')) return [false, 'curl 없음', null];
    $ch = curl_init('https://directsend.co.kr/index.php/api_v2/'.$path);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['cache-control: no-cache', 'content-type: application/json; charset=utf-8'], CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE)]);
    $raw = (string)curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode($raw, true);
    return [is_array($j) && isset($j['status']) && (int)$j['status'] === 0, $err ? 'curl '.$err : "http {$code} ".substr($raw, 0, 300), $j];
}
/** 메일 보내기 → [성공, 설명] · 보내는 주소가 다이렉트센드에 등록 안 됐으면(103) 코디야 발신 주소로 한 번 더 */
function lt_mail_send($to, $subject, $html, $name = '')
{
    $c = lt_ds_conf();
    $to = trim((string)$to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, '받는 메일 주소가 올바르지 않아요'];
    if ($c['from'] === '') return [false, '다이렉트센드 설정이 없어요'];
    if (defined('LT_MAIL_FAKE') && LT_MAIL_FAKE) { lt_ml_log($to, 'fake '.$subject); return [true, 'fake']; }
    $d = ['subject' => $subject, 'body' => $html, 'sender' => $c['sender'] ?: $c['shared_sender'], 'sender_name' => $name !== '' ? $name : ($c['name'] ?: '리드톡'),
          'username' => $c['user'], 'receiver' => [['email' => $to]], 'key' => $c['key']];
    list($ok, $info, $j) = lt_ds_post('mail_change_word', $d);
    if (!$ok && (int)($j['status'] ?? 0) === 103 && $c['shared_sender'] !== '' && $c['shared_sender'] !== $d['sender']) {
        $d['sender'] = $c['shared_sender'];
        list($ok, $info, $j) = lt_ds_post('mail_change_word', $d);
        $info = '(보내는 주소 미등록 → '.$c['shared_sender'].'로 보냄) '.$info;
    }
    if (!$ok) lt_ml_log($to, $info);
    return [$ok, $info];
}
function lt_ml_log($to, $info) { @file_put_contents(G5_DATA_PATH.'/lt_mail.log', date('Y-m-d H:i:s').' '.$to.' '.$info."\n", FILE_APPEND); }
/** 남은 포인트 */
function lt_ds_point()
{
    $c = lt_ds_conf(); if ($c['from'] === '') return null;
    list($ok, $info, $j) = lt_ds_post('remaining_money', ['username' => $c['user'], 'key' => $c['key']]);
    return isset($j['point']) ? (int)str_replace(',', '', (string)$j['point']) : null;
}

/* ---------------- 메일 모양 (회색 배경 + 흰 카드) ---------------- */
function lt_mail_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
/**
 * @param string $title  카드 큰 제목
 * @param array  $paras  문단(이미 HTML이면 ['html'=>...], 글자면 그대로 · 줄바꿈 유지)
 * @param array  $btns   [['글자','주소'], ...]
 */
function lt_mail_html($title, $paras, $btns = [])
{
    $base = defined('G5_URL') ? G5_URL : 'https://leadtok.kr';
    $body = '';
    foreach ((array)$paras as $p) {
        if (is_array($p) && isset($p['html'])) $body .= '<div style="margin:0 0 18px">'.$p['html'].'</div>';
        elseif (is_array($p) && isset($p['box'])) $body .= '<div style="margin:0 0 18px;padding:16px 18px;background:#F6F7FA;border-radius:12px;color:#333;white-space:pre-line">'.lt_mail_e($p['box']).'</div>';
        else $body .= '<p style="margin:0 0 18px;white-space:pre-line">'.lt_mail_e($p).'</p>';
    }
    $b = '';
    foreach ((array)$btns as $i => $x)
        $b .= '<a href="'.lt_mail_e($x[1]).'" target="_blank" style="display:inline-block;margin:0 8px 8px 0;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:700;font-size:15px;'
            .($i === 0 ? 'background:#10B981;color:#fff' : 'background:#fff;color:#10B981;border:1px solid #10B981').'">'.lt_mail_e($x[0]).'</a>';
    $chat = $base.'/lt/?chat=1';
    $co = '(주)금와 · 제주특별자치도 서귀포시 대정읍 에듀시티로 74 101동 101호';
    return '<!doctype html><html><body style="margin:0;padding:0;background:#EEF1F5">'
        .'<div style="background:#EEF1F5;padding:48px 16px;font-family:\'Apple SD Gothic Neo\',\'Malgun Gothic\',sans-serif;font-size:16px;line-height:1.75;color:#444">'
        .'<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:18px;padding:40px 36px">'
        .'<div style="font-size:22px;font-weight:800;color:#10B981;letter-spacing:-.5px;margin-bottom:22px"><img src="'.lt_mail_e($base.'/lt/assets/icon/icon192.png').'" width="34" height="34" alt="" style="vertical-align:middle;border-radius:9px;margin-right:8px;border:0"><span style="vertical-align:middle">리드톡</span></div>'
        .'<h1 style="margin:0 0 22px;font-size:24px;line-height:1.45;font-weight:600;color:#222">'.lt_mail_e($title).'</h1>'
        .$body.($b !== '' ? '<div style="margin-top:6px">'.$b.'</div>' : '')
        .'</div>'
        .'<div style="max-width:560px;margin:22px auto 0;padding:0 8px;font-size:13px;line-height:1.8;color:#888">'
        .'이 메일은 보내기 전용이에요. 궁금한 점은 <a href="'.lt_mail_e($chat).'" target="_blank" style="color:#10B981;font-weight:700">💬 고객센터 채팅으로 문의하기</a>를 눌러 주세요.<br>'
        .lt_mail_e($co).'</div>'
        .'</div></body></html>';
}

/* ---------------- 앱이 있으면 앱 알림, 없으면 메일 ---------------- */
/** 리드톡 앱을 깔고 로그인한 회원인지 (앱 기기가 등록돼 있으면) */
function lt_has_app($mb_id)
{
    if ((string)$mb_id === '') return false;
    $r = sql_fetch("select id from lt_app_device where mb_id = '".sql_real_escape_string((string)$mb_id)."' limit 1", false);
    return !empty($r['id']);
}
/** 같은 메일을 정해진 기간에 한 번만 */
function lt_mail_once($mb_id, $key, $sec)
{
    if (!function_exists('lt_setting_set')) return true;
    $k = 'mail_once:'.$mb_id.':'.$key;
    if ((int)lt_ml_set($k, 0) > time() - $sec) return false;
    lt_setting_set($k, (string)time());
    return true;
}
/** 이번 달 리드 구간 안내: kind = full(다 씀) | near(거의 다 참) */
function lt_notify_limit($mb_id, $kind, $used, $limit)
{
    $ym = date('Ym');
    $full = $kind === 'full';
    $title = $full ? '⛔ 이번 달 리드 '.number_format($limit).'건을 다 썼어요' : '📈 이번 달 리드가 거의 다 찼어요';
    $body = $full ? '이제부터 들어오는 리드는 리드 목록에 보이지 않고 알림톡·앱 알림도 가지 않아요. 요금제를 올리면 그동안 들어온 리드를 보여 드리고 밀린 알림톡도 보내요.'
                  : '이번 달 '.number_format($used).'건 / '.number_format($limit).'건이에요. 다 차면 새 리드가 리드 목록에 보이지 않고 알림톡·앱 알림도 멈춰요.';
    if (lt_has_app($mb_id) && function_exists('lt_push'))
        return lt_push($mb_id, 'lead_limit', $title, $body, 'plan.php', 'limit_'.$kind.':'.$ym, 40 * 86400);
    if (!lt_mail_once($mb_id, 'limit_'.$kind.':'.$ym, 40 * 86400)) return 0;
    $m = get_member($mb_id, 'mb_email');
    if (empty($m['mb_email'])) return 0;
    $g = defined('G5_URL') ? G5_URL : 'https://leadtok.kr';
    $subj = '[리드톡] '.preg_replace('/^\S+\s/u', '', $title);
    $html = lt_mail_html($subj, [$body, $full ? '리드는 안전하게 보관하고 있어요. 리드톡에서 요금제를 올리면 바로 리드 목록에 나타나고 밀린 알림톡도 나가요.' : '리드가 더 들어올 것 같다면 미리 요금제를 올려 두세요.'],
        [['요금제 보기', $g.'/lt/plan.php']]);
    list($ok) = lt_mail_send($m['mb_email'], $subj, $html);
    return $ok ? 1 : 0;
}

/* ---------------- 알림 메일 ---------------- */
/** 템플릿 받을 메일: 회원 가입 메일 · 공용 템플릿(회원 없음)은 최고관리자 메일 */
function lt_mail_tpl_to($mb_id)
{
    global $config;
    if ($mb_id === '' || $mb_id === null) {
        $a = get_member($config['cf_admin'] ?? '', 'mb_email');
        return !empty($a['mb_email']) ? $a['mb_email'] : ($config['cf_admin_email'] ?? '');
    }
    $m = get_member($mb_id, 'mb_email');
    return $m['mb_email'] ?? '';
}
/** 반려 사유: 딜러사 검수 의견 중 마지막 것 */
function lt_tpl_reject_reason($t)
{
    $cm = (array)json_decode((string)($t['comments'] ?? ''), true);
    $pick = '';
    foreach ($cm as $c) {
        $txt = trim((string)($c['content'] ?? $c['comment'] ?? ''));
        if ($txt === '') continue;
        if (in_array(($c['status'] ?? ''), ['REJ', 'REP', ''], true) || $pick === '') $pick = $txt;
    }
    return $pick;
}
/** 검수 메일: $kind = req | apr | rej */
function lt_mail_tpl($t, $kind)
{
    global $config;
    if (!$t) return false;
    // 앱을 깐 회원은 앱 알림으로 (공용 템플릿은 최고관리자)
    $who = (string)($t['mb_id'] ?? '') !== '' ? (string)$t['mb_id'] : (string)($config['cf_admin'] ?? '');
    if (lt_has_app($who) && function_exists('lt_push')) {
        $nm = (string)($t['name'] ?? '');
        $tt = ['req' => ['📝 템플릿 검수를 신청했어요', "'".$nm."' 검수 결과가 나오면 다시 알려 드려요."],
               'apr' => ['✅ 알림톡 템플릿이 승인됐어요', "'".$nm."' 템플릿을 이제 쓸 수 있어요."],
               'rej' => ['❌ 알림톡 템플릿이 반려됐어요', "'".$nm."' ".(($w = lt_tpl_reject_reason($t)) !== '' ? '사유: '.mb_substr($w, 0, 120) : '사유를 확인하고 고쳐서 다시 신청해 주세요.')]][$kind];
        return lt_push($who, 'tpl_result', $tt[0], $tt[1], 'kakao.php?tab=tpl') > 0;
    }
    if (lt_ml_set('ds_tpl_mail', '1') !== '1') return false;
    $to = lt_mail_tpl_to($t['mb_id'] ?? '');
    if ($to === '') return false;
    $nm = (string)($t['name'] ?? '');
    $url = (defined('G5_URL') ? G5_URL : 'https://leadtok.kr').'/lt/kakao.php?tab=tpl';
    if ($kind === 'req') {
        $subj = '[리드톡] 알림톡 템플릿('.$nm.') 검수 알림';
        $html = lt_mail_html($subj, ['알림톡 템플릿('.$nm.')이 검수 요청되었습니다.', '검수 결과는 보통 1~2 영업일 안에 나오며, 결과가 나오면 메일로 다시 알려 드립니다.'], [['템플릿 보기', $url]]);
    } elseif ($kind === 'apr') {
        $subj = '[리드톡] 알림톡 템플릿 '.$nm.' 검수 승인 안내';
        $html = lt_mail_html($subj, ['안녕하세요. 리드톡입니다.', '이전에 요청해주신 템플릿 '.$nm.' 검수가 승인되었습니다.'."\n".'이제 해당 템플릿은 사용 가능하시니 참고 부탁드립니다.', '감사합니다.'], [['템플릿 보기', $url]]);
    } else {
        $why = lt_tpl_reject_reason($t);
        $subj = '[리드톡] 알림톡 템플릿 '.$nm.' 검수 반려 안내';
        $p = ['안녕하세요. 리드톡입니다.', '이전에 요청해주신 템플릿 '.$nm.' 검수가 반려되었습니다.'."\n".'반려 사유는 다음과 같습니다.'];
        $p[] = ['box' => $why !== '' ? $why : '반려 사유가 아직 전달되지 않았어요. 리드톡 템플릿 화면에서 확인해 주세요.'];
        $p[] = '사유를 확인하고 내용을 고쳐 다시 검수를 신청해 주세요.';
        $p[] = '감사합니다.';
        $html = lt_mail_html($subj, $p, [['템플릿 고치러 가기', $url]]);
    }
    list($ok) = lt_mail_send($to, $subj, $html);
    return $ok;
}
/** 새로운 환경 로그인 메일 */
function lt_mail_login($l, $label)
{
    if (lt_ml_set('ds_login_mail', '1') !== '1') return false;
    $m = get_member($l['mb_id'], 'mb_email');
    if (empty($m['mb_email'])) return false;
    $g = defined('G5_URL') ? G5_URL : 'https://leadtok.kr';
    $base = $g.'/lt/my.php'; $pw = $g.'/bbs/member_confirm.php?url='.urlencode($g.'/bbs/register_form.php');
    $t = strtotime($l['created_at']);
    $subj = '[리드톡] 새로운 환경에서 로그인했습니다';
    $html = lt_mail_html($subj, [
        '회원님의 계정에 새로운 환경에서 로그인한 기록이 있어 알려드립니다.',
        ['box' => '로그인 시각: '.date('Y. n. j. H:i', $t)."\n".'IP 주소: '.$l['ip']."\n".'기기: '.$label],
        '본인이 로그인했다면 따로 하실 일이 없습니다.'."\n".'본인이 아니라면 아래 [본인이 아니에요] 버튼을 눌러 비밀번호를 바로 바꿔 주세요.',
    ], [['본인이 아니에요', $pw], ['내 기기 관리', $base.'#security']]);
    list($ok) = lt_mail_send($m['mb_email'], $subj, $html);
    return $ok;
}

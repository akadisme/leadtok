<?php
if (!defined('_GNUBOARD_')) exit;

/* 리드 저장 · 알림톡 발송 핵심 로직 */

// 이름/전화로 쓰는 항목 찾기용
function lt_is_name_field($key, $label, $type = '')
{
    $t = strtoupper((string)$type);
    if (in_array($t, ['FULL_NAME', 'FIRST_NAME'], true)) return true;
    $s = mb_strtolower(trim($key.' '.$label));
    return (bool)preg_match('/(^|\s)(full_name|first_name|이름|성명|고객명|성함|name)(\s|$)/u', $s);
}
function lt_is_phone_field($key, $label, $type = '')
{
    $t = strtoupper((string)$type);
    if (in_array($t, ['PHONE', 'WORK_PHONE_NUMBER'], true)) return true;
    $s = mb_strtolower(trim($key.' '.$label));
    return (bool)preg_match('/(phone_number|phone|전화번호|연락처|휴대폰|핸드폰|휴대전화)/u', $s);
}
// 당근 시트에서 문의내용에 넣지 않을 열
function lt_skip_field($label)
{
    $s = mb_strtolower(trim((string)$label));
    return in_array($s, ['응답 일시', '캠페인 id', '광고그룹 id', '소재 id', 'id', 'created_time', 'ad_id', 'adset_id', 'campaign_id',
                         'form_id', 'is_organic', 'platform', 'lead_status'], true);
}

// 답변 목록에서 이름·전화 뽑기
function lt_pick_name_phone($answers)
{
    $name = ''; $phone = '';
    foreach ($answers as $a) {
        if (!$name && lt_is_name_field($a['key'], $a['label'], $a['type'] ?? '')) $name = $a['value'];
        if (!$phone && lt_is_phone_field($a['key'], $a['label'], $a['type'] ?? '')) $phone = lt_phone($a['value']);
    }
    if (!$name) { // 성 + 이름이 따로 있는 경우
        $first = ''; $last = '';
        foreach ($answers as $a) {
            if (strtolower($a['key']) === 'last_name') $last = $a['value'];
            if (strtolower($a['key']) === 'first_name') $first = $a['value'];
        }
        $name = trim($last.$first);
    }
    return [$name, $phone];
}

// 리드 저장 (중복이면 false)
// $extra = ['campaign' => 캠페인 이름, 'adset' => 광고 세트 이름] (메타만)
function lt_lead_save($src, $ext_id, $answers, $lead_time = null, $mark_status = 'none', $extra = [])
{
    $ext_id = (string)$ext_id;
    $dup = sql_fetch("select id from lt_lead where source_id = '".(int)$src['id']."' and ext_id = '".lt_esc($ext_id)."'");
    if ($dup) return false;
    // 리드 구간을 넘어 보관 중인 리드도 중복으로 봐요
    if (sql_fetch("select id from lt_lead_hold where source_id = '".(int)$src['id']."' and ext_id = '".lt_esc($ext_id)."'", false)) return false;
    list($name, $phone) = lt_pick_name_phone($answers);
    $lead_time = $lead_time ?: lt_now();
    sql_query("insert into lt_lead set
        mb_id = '".lt_esc($src['mb_id'])."',
        source_id = '".(int)$src['id']."',
        ext_id = '".lt_esc($ext_id)."',
        name = '".lt_esc(mb_substr($name, 0, 100))."',
        phone = '".lt_esc($phone)."',
        answers = '".lt_esc(json_encode($answers, JSON_UNESCAPED_UNICODE))."',
        lead_time = '".lt_esc($lead_time)."',
        received_at = '".lt_now()."',
        campaign_name = '".lt_esc(mb_substr((string)($extra['campaign'] ?? ''), 0, 255))."',
        adset_name = '".lt_esc(mb_substr((string)($extra['adset'] ?? ''), 0, 255))."',
        platform = '".lt_esc(mb_substr(strtolower((string)($extra['platform'] ?? '')), 0, 20))."',
        send_status = '".lt_esc($mark_status)."'", false);
    $id = (int)sql_insert_id();
    return $id ?: false;
}

/* ---------------- 리드 구간을 넘은 리드 보관 (새 요금제) ---------------- */
function lt_hold_ready()
{
    static $ok = null;
    if ($ok !== null) return $ok;
    sql_query("create table if not exists lt_lead_hold like lt_lead", false);
    return $ok = (bool)sql_fetch("show tables like 'lt_lead_hold'", false);
}
/** 두 표에 다 있는 칸 (lt_lead 에 칸이 늘어도 안전하게) */
function lt_hold_cols()
{
    static $c = null;
    if ($c !== null) return $c;
    $a = []; $b = [];
    $r = sql_query("show columns from lt_lead"); while ($x = sql_fetch_array($r)) $a[] = $x['Field'];
    $r = sql_query("show columns from lt_lead_hold"); while ($x = sql_fetch_array($r)) $b[] = $x['Field'];
    foreach (array_diff($a, $b) as $col) { // 빠진 칸은 lt_lead 와 같게 더해요
        $d = sql_fetch("show columns from lt_lead like '".lt_esc($col)."'");
        if ($d) sql_query("alter table lt_lead_hold add `{$col}` {$d['Type']}".($d['Null'] === 'NO' ? ' NOT NULL' : '').($d['Default'] !== null ? " DEFAULT '".lt_esc($d['Default'])."'" : ''), false);
    }
    return $c = '`'.implode('`,`', $a).'`';
}
function lt_lead_hold($id)
{
    if (!lt_hold_ready()) return false;
    $c = lt_hold_cols();
    sql_query("insert ignore into lt_lead_hold ({$c}) select {$c} from lt_lead where id='".(int)$id."'", false);
    if (!sql_fetch("select id from lt_lead_hold where id='".(int)$id."'", false)) return false;
    sql_query("update lt_lead_hold set send_status='held' where id='".(int)$id."'");
    sql_query("delete from lt_lead where id='".(int)$id."'");
    return true;
}
function lt_held_count($mb_id)
{
    if (!sql_fetch("show tables like 'lt_lead_hold'", false)) return 0;
    return (int)sql_fetch("select count(*) c from lt_lead_hold where mb_id='".lt_esc($mb_id)."'")['c'];
}
/** 보관한 리드를 꺼내 리드 목록에 다시 넣고 밀린 알림톡을 보내요 (구간이 또 차면 거기서 멈춰요) */
function lt_release_held($mb_id, $max = 300)
{
    static $busy = false;
    if ($busy || !lt_new_plans() || !lt_held_count($mb_id)) return 0;
    $lm = lt_member($mb_id, false); $plan = lt_member_plan($lm);
    if (!$plan || ($plan['leads'] > 0 && lt_month_lead_count($mb_id) >= $plan['leads'])) return 0;
    $busy = true; $n = 0; $c = lt_hold_cols();
    $r = sql_query("select id from lt_lead_hold where mb_id='".lt_esc($mb_id)."' order by id limit ".(int)$max);
    while ($x = sql_fetch_array($r)) {
        $id = (int)$x['id'];
        sql_query("insert ignore into lt_lead ({$c}) select {$c} from lt_lead_hold where id='{$id}'", false);
        if (!sql_fetch("select id from lt_lead where id='{$id}'")) continue;
        sql_query("delete from lt_lead_hold where id='{$id}'");
        sql_query("update lt_lead set send_status='none' where id='{$id}'");
        $res = lt_process_lead($id);
        if (($res['status'] ?? '') === 'held') break; // 구간이 다시 찼어요
        $n++;
    }
    $busy = false;
    if ($n && function_exists('lt_push')) lt_push($mb_id, 'lead_limit', '📥 보관해 둔 리드 '.$n.'건을 보여 드려요', '요금제가 올라가서 그동안 들어온 리드를 리드 목록에 넣고 밀린 알림톡도 보냈어요.', 'leads.php');
    return $n;
}

// 템플릿 변수 값 만들기
function lt_var_options($src)
{
    $opts = [
        'name' => '고객명', 'phone' => '고객 전화번호', 'time' => '접수일시',
        'form' => '폼 이름', 'all' => '질문·답변 전체', 'assignee' => '배정된 담당자 이름',
    ];
    if (($src['type'] ?? '') === 'meta') { $opts['campaign'] = '캠페인 이름'; $opts['adset'] = '광고 세트 이름'; $opts['platform'] = '유입 경로 (페이스북/인스타그램)'; }
    if (!empty($src['mb_id']) && lt_is_super($src['mb_id'])) $opts['fbtext'] = '상담 결과 남기기 문구 (최고관리자)';
    foreach ((array)json_decode($src['questions'] ?? '[]', true) as $q) {
        $opts['q:'.$q['key']] = '답변: '.$q['label'];
    }
    return $opts;
}
function lt_guess_var($var, $src)
{
    $v = mb_strtolower($var);
    if (preg_match('/(상품|현장|업체|브랜드)/u', $v)) return 'fixed'; // 상품명 등: 폼마다 직접 입력 (비우면 폼 이름)
    if (preg_match('/(폼|양식|form)/u', $v)) return 'form'; // '폼이름'이 고객 이름으로 잡히지 않게 먼저
    if (preg_match('/(담당)/u', $v)) return 'assignee';
    if (preg_match('/(고객명|이름|성명|성함|name)/u', $v)) return 'name';
    if (preg_match('/(연락처|전화|휴대폰|핸드폰|phone)/u', $v)) return 'phone';
    if (preg_match('/(일시|시간|날짜|접수)/u', $v)) return 'time';
    if (preg_match('/(담당)/u', $v)) return 'assignee';
    if (($src['type'] ?? '') === 'meta' && preg_match('/(유입|경로|매체|채널|platform)/u', $v)) return 'platform';
    if (($src['type'] ?? '') === 'meta' && preg_match('/(세트|adset)/u', $v)) return 'adset';
    if (($src['type'] ?? '') === 'meta' && preg_match('/(캠페인|campaign)/u', $v)) return 'campaign';
    if (preg_match('/(문의|내용|답변|질문|요청)/u', $v)) return 'all';
    foreach ((array)json_decode($src['questions'] ?? '[]', true) as $q) {
        if (mb_strpos(mb_strtolower($q['label']), $v) !== false) return 'q:'.$q['key'];
    }
    return 'form';
}

function lt_build_vars($src, $lead, $assignee = '')
{
    $map = (array)json_decode($src['var_map'] ?? '{}', true);
    $answers = (array)json_decode($lead['answers'] ?? '[]', true);
    $vars = [];

    $all = [];
    $bul = lt_bullet($src);
    foreach ($answers as $a) {
        if (lt_is_name_field($a['key'], $a['label'], $a['type'] ?? '') || lt_is_phone_field($a['key'], $a['label'], $a['type'] ?? '')) continue;
        if (lt_skip_field($a['label']) || trim((string)$a['value']) === '') continue;
        $q = lt_strip_emoji($a['label']);
        $v = lt_strip_emoji($a['value']);
        $all[] = $bul.($q !== '' ? $q.' : ' : '').($v !== '' ? $v : $a['value']);
    }
    // 질문마다 한 줄씩 · 템플릿의 "문의내용 :" 다음 줄부터 보이게 맨 앞에 줄바꿈
    $all_txt = $all ? "\n".implode("\n", $all) : '-';
    if (mb_strlen($all_txt) > 700) $all_txt = mb_substr($all_txt, 0, 700).'…';

    foreach ($map as $var => $m) {
        $type = $m['type'] ?? 'form';
        $val = '';
        if ($type === 'name') $val = $lead['name'];
        elseif ($type === 'phone') $val = lt_phone_fmt($lead['phone']);
        elseif ($type === 'time') $val = date('Y-m-d H:i', strtotime($lead['lead_time'] ?: $lead['received_at']));
        elseif ($type === 'form') $val = $src['name'];
        elseif ($type === 'all') $val = $all_txt;
        elseif ($type === 'assignee') $val = $assignee;
        elseif ($type === 'campaign') $val = $lead['campaign_name'] ?? '';
        elseif ($type === 'adset') $val = $lead['adset_name'] ?? '';
        elseif ($type === 'platform') $val = meta_platform_label($lead['platform'] ?? '');
        elseif ($type === 'fixed') $val = trim((string)($m['value'] ?? '')) !== '' ? $m['value'] : (preg_match('/(상품|현장|업체|브랜드)/u', $var) ? $src['name'] : '');
        elseif ($type === 'fbtext') $val = '';   // 상담 결과 문구 (보낼 때 채워요)
        elseif (strpos($type, 'q:') === 0) {
            $k = substr($type, 2);
            foreach ($answers as $a) if ($a['key'] === $k) { $val = $a['value']; break; }
        }
        $val = ($type === 'all') ? rtrim((string)$val) : trim((string)$val); // 문의내용은 맨 앞 줄바꿈을 살려 둠
        $vars['#{'.$var.'}'] = trim($val) === '' ? '-' : $val;
    }
    return $vars;
}

// 담당자 순번 뽑기 (동시에 여러 건 들어와도 겹치지 않게 DB 잠금)
function lt_pick_staff($src, $rr)
{
    $staff = (array)json_decode($src['staff'] ?? '[]', true);
    $staff = array_values(array_filter($staff, function ($s) { return !empty($s['phone']); }));
    if (!$staff) return null;
    if (!$rr) return $staff[0];

    $lock = 'lt_rr_'.(int)$src['id'];
    sql_fetch("select GET_LOCK('{$lock}', 10) as l");
    $row = sql_fetch("select rr_last from lt_source where id = '".(int)$src['id']."'");
    $next = ((int)$row['rr_last'] + 1) % count($staff);
    sql_query("update lt_source set rr_last = '{$next}' where id = '".(int)$src['id']."'");
    sql_fetch("select RELEASE_LOCK('{$lock}') as l");
    return $staff[$next];
}

// 📥 새 리드 앱 푸시 : "제일풍경채 양식 : 오늘 1건 · 누적 20건" (개인정보는 넣지 않아요)
function lt_push_new_lead($lead, $src)
{
    $cnt = sql_fetch("select count(*) total, sum(received_at >= '".date('Y-m-d')." 00:00:00') today from lt_lead where source_id = '".(int)$src['id']."'");
    lt_push($lead['mb_id'], 'new_lead', '📥 새 리드가 들어왔어요',
        $src['name']." 양식 : 오늘 ".number_format((int)$cnt['today'])."건 · 누적 ".number_format((int)$cnt['total'])."건",
        'leads.php?sid='.(int)$src['id']);
}

// 리드 1건 알림톡 처리
function lt_process_lead($lead_id, $force = false)
{
    $lead = sql_fetch("select * from lt_lead where id = '".(int)$lead_id."'");
    if (!$lead) return ['ok' => false, 'msg' => '리드 없음'];
    if (!$force && $lead['send_status'] !== 'none') return ['ok' => true, 'msg' => '이미 처리됨'];
    $src = sql_fetch("select * from lt_source where id = '".(int)$lead['source_id']."'");
    $lm = lt_member($lead['mb_id'], false);

    $set = function ($status, $msg, $assigned = '') use ($lead) {
        sql_query("update lt_lead set send_status = '".lt_esc($status)."', send_msg = '".lt_esc(mb_substr($msg, 0, 500))."',
                   assigned = '".lt_esc($assigned)."', sent_at = '".lt_now()."' where id = '".(int)$lead['id']."'");
        return ['ok' => in_array($status, ['sent', 'partial'], true), 'msg' => $msg, 'status' => $status];
    };

    if (!$src || !$src['active']) {
        if ($src && empty($src['box'])) // 보관함으로 옮긴 양식은 알리지 않아요
            lt_push($lead['mb_id'], 'off_form_lead', '🔕 알림톡이 꺼진 양식에 리드가 들어왔어요',
                "'".$src['name']."' 양식은 알림톡이 꺼져 있어서 담당자에게 알림톡이 가지 않았어요. 눌러서 켜 주세요.", 'forms.php', 'off_form:'.$src['id'], 3600);
        return $set('off', '알림톡 꺼짐');
    }
    $plan = lt_member_plan($lm);
    if (!$force && !lt_new_plans()) lt_push_new_lead($lead, $src); // 예전 요금제: 지금처럼 먼저 앱 알림
    if (!$plan) return $set('expired', '이용 기간이 끝나 알림톡을 보내지 않았어요');
    if ($plan['leads'] > 0) { // 이번 달 리드 구간: 다 차면 알림톡·앱 알림 모두 멈춤 (리드는 저장)
        $used = lt_month_lead_count($lead['mb_id']);
        if ($used >= $plan['leads']) {
            if (function_exists('lt_notify_limit') && lt_new_plans()) {
                lt_notify_limit($lead['mb_id'], 'full', $used, $plan['leads']);
                // 새 요금제: 구간을 넘은 리드는 보관함으로 옮겨 화면에 안 보이게 · 요금제를 올리면 꺼내서 밀린 알림톡까지 보내요
                if (lt_lead_hold((int)$lead['id'])) return ['ok' => false, 'msg' => '이번 달 리드 '.number_format($plan['leads']).'건을 넘어 보관했어요', 'status' => 'held'];
            }
            else lt_push($lead['mb_id'], 'lead_limit', '⛔ 이번 달 리드 한도를 다 썼어요', '이번 달 리드 '.$plan['leads'].'건을 다 써서 알림톡을 보내지 않고 있어요. 요금제를 올리면 바로 다시 보내요.', 'plan.php', 'limit100:'.date('Ym'), 40 * 86400);
            return $set('limit', '이번 달 리드 '.number_format($plan['leads']).'건을 넘었어요');
        }
        if (lt_new_plans()) { if ($used + 1 >= (int)ceil($plan['leads'] * 0.9) && function_exists('lt_notify_limit')) lt_notify_limit($lead['mb_id'], 'near', $used + 1, $plan['leads']); }
        elseif ($used + 1 >= ceil($plan['leads'] * 0.8))
            lt_push($lead['mb_id'], 'lead_limit', '📈 이번 달 리드 한도의 80%를 썼어요', '이번 달 '.($used + 1).'건 / '.$plan['leads'].'건이에요. 한도를 넘으면 알림톡이 멈춰요.', 'plan.php', 'limit80:'.date('Ym'), 40 * 86400);
    }
    if (!$force && lt_new_plans() && !empty($plan['push'])) lt_push_new_lead($lead, $src); // 📥 새 요금제: 구간 안일 때만 앱 알림
    if (!$src['template_id'] || !$src['pf_id']) return $set('off', '템플릿이 연결되지 않았어요');

    // 받는 사람: 관리자(항상) + 담당자(순번)
    $targets = [];
    foreach ((array)json_decode($src['admins'] ?? '[]', true) as $a) if (!empty($a['phone'])) $targets[$a['phone']] = '관리자'.($a['name'] ? ' '.$a['name'] : '');
    $staff = lt_pick_staff($src, $plan['rr']);
    $assignee = '';
    if ($staff) {
        $assignee = $staff['name'] ?: lt_phone_fmt($staff['phone']);
        if (!isset($targets[$staff['phone']])) $targets[$staff['phone']] = '담당자 '.$assignee;
    }
    if (!$targets) return $set('fail', '받을 번호가 없어요 (관리자·담당자 번호를 넣어 주세요)');

    $vars = lt_build_vars($src, $lead, $assignee);
    // 관리자에게 가는 알림톡만: 문의내용 끝에 유입 경로 + 담당자(이름·전화번호) 줄 (모든 회원 · 담당자 알림톡에는 안 붙어요)
    $admin_vars = $vars;
    $extra = '';
    $plabel = meta_platform_label($lead['platform'] ?? '');
    $bul = lt_bullet($src);
    if ($plabel !== '') $extra .= "\n".$bul."유입 경로 : ".$plabel;
    if ($staff) $extra .= "\n".$bul."담당자 : ".($staff['name'] ? $staff['name'].' ('.lt_phone_fmt($staff['phone']).')' : lt_phone_fmt($staff['phone']));
    // 이 양식으로 들어온 리드 수 (이번 리드 포함 · 오늘은 밤 12시 기준)
    $cnt = sql_fetch("select count(*) total, sum(received_at >= '".date('Y-m-d')." 00:00:00') today from lt_lead where source_id = '".(int)$src['id']."'");
    $extra .= "\n".$bul."이 양식 접수 : 오늘 ".number_format((int)$cnt['today'])."건 · 누적 ".number_format((int)$cnt['total'])."건";
    if ($extra !== '') {
        foreach ((array)json_decode($src['var_map'] ?? '{}', true) as $var => $m) {
            if (($m['type'] ?? '') !== 'all') continue;
            $k = '#{'.$var.'}';
            $cur = $admin_vars[$k] ?? '-';
            $admin_vars[$k] = ($cur === '-' ? '' : $cur).$extra;
        }
    }
    // 🌙 새벽·아침(0시~8시 전)에 들어온 리드 안내 — 최고관리자 양식만, 관리자·담당자 모두 문의내용 맨 아래에
    if (($nn = lt_night_note($lead)) !== '') { $vars = lt_vars_append($src, $vars, $nn); $admin_vars = lt_vars_append($src, $admin_vars, $nn); }
    // 상담 결과 남기기 문구 + 링크 (최고관리자 계정 · 양식에서 켰을 때) — 담당자와 관리자 모두 (담당자가 안 남기면 관리자가 남길 수 있게)
    $staff_vars = $vars;
    if (!empty($src['fb_on']) && lt_is_super($lead['mb_id'])) {
        $link = lt_fb_link($lead);
        $txt = (string)($src['fb_text'] ?? '') !== '' ? $src['fb_text'] : lt_fb_default_text();
        $txt = strpos($txt, '{링크}') !== false ? str_replace('{링크}', $link, $txt) : $txt."\n".$link;
        $staff_vars = lt_fb_put($src, $staff_vars, $txt);
        $admin_vars = lt_fb_put($src, $admin_vars, $txt);
    }
    $ok = 0; $fails = [];
    $wt = lt_use_wt($lm) && strpos((string)$src['template_id'], 'wt:') === 0; $gid = '';
    foreach ($targets as $phone => $who) {
        $vv = strpos($who, '관리자') === 0 ? $admin_vars : $staff_vars;
        $r = $wt ? lt_wt_send_lead($lm, $src, $lead, $phone, $who, $vv, $gid) : sol_send_alimtalk($lm, $phone, $src['pf_id'], $src['template_id'], $vv);
        sql_query("insert into lt_send_log set mb_id = '".lt_esc($lead['mb_id'])."', lead_id = '".(int)$lead['id']."',
                   to_phone = '".lt_esc($phone)."', who = '".lt_esc($who)."', ok = '".($r['ok'] ? 1 : 0)."',
                   message = '".lt_esc(mb_substr($r['msg'], 0, 300))."', created_at = '".lt_now()."'");
        if ($r['ok']) $ok++; else $fails[] = $who.': '.$r['msg'];
    }
    $status = $fails ? ($ok ? 'partial' : 'fail') : 'sent';
    if ($fails) lt_push($lead['mb_id'], 'send_fail', '❗ 알림톡 발송이 실패했어요', "'".$src['name']."' 리드(".($lead['name'] ?: lt_phone_fmt($lead['phone'])).") 알림톡이 ".($ok ? '일부 ' : '')."가지 않았어요.\n".mb_substr($fails[0], 0, 120), 'leads.php?sid='.(int)$src['id'], 'fail:'.$src['id'], 600);
    return $set($status, implode(' / ', $fails), $assignee);
}

// 메타 웹훅으로 들어온 리드 처리
function lt_handle_meta_lead($page_id, $form_id, $leadgen_id)
{
    $pages = sql_query("select * from lt_fb_page where page_id = '".lt_esc($page_id)."' and active = 1");
    $done = 0;
    while ($pg = sql_fetch_array($pages)) {
        $token = lt_dec($pg['page_token']);
        $src = sql_fetch("select * from lt_source where mb_id = '".lt_esc($pg['mb_id'])."' and type = 'meta' and form_id = '".lt_esc($form_id)."'");
        if (!$src) { // 새로 만든 폼이면 자동 등록
            $f = meta_form($form_id, $token);
            $name = $f['ok'] ? ($f['json']['name'] ?? $form_id) : $form_id;
            $qs = $f['ok'] ? meta_questions_normalize($f['json']['questions'] ?? []) : [];
            $sid = lt_source_add_meta($pg['mb_id'], $page_id, $pg['page_name'], $form_id, $name, $qs, $f['ok'] ? ($f['json']['status'] ?? '') : '', $f['ok'] ? ($f['json']['created_time'] ?? '') : '');
            $src = sql_fetch("select * from lt_source where id = '{$sid}'");
        }
        $r = meta_lead($leadgen_id, $token);
        lt_fb_page_track($pg, $r);
        if (!$r['ok']) {
            sql_query("insert into lt_error set mb_id = '".lt_esc($pg['mb_id'])."', kind = 'meta_lead', message = '".lt_esc($leadgen_id.' : '.$r['msg'])."', created_at = '".lt_now()."'");
            continue;
        }
        if (lt_meta_store_lead($src, $r['json'])) $done++;
    }
    return $done;
}

/** 메타 리드 1건 저장 + 알림톡 (웹훅·5분 확인 공용) · 이미 있으면 건너뜀 */
function lt_meta_store_lead($src, $j)
{
    $qs = (array)json_decode($src['questions'], true);
    $answers = meta_answers($j['field_data'] ?? [], $qs);
    $t = !empty($j['created_time']) ? date('Y-m-d H:i:s', strtotime($j['created_time'])) : null;
    $lead_id = lt_lead_save($src, (string)$j['id'], $answers, $t, 'none',
        ['campaign' => $j['campaign_name'] ?? '', 'adset' => $j['adset_name'] ?? '', 'platform' => $j['platform'] ?? '']);
    if (!$lead_id) return false;
    lt_process_lead($lead_id);
    return true;
}

function lt_source_add_meta($mb_id, $page_id, $page_name, $form_id, $name, $questions, $status = '', $created = '')
{
    $st = lt_esc(strtoupper((string)$status));
    $fc = $created ? "'".date('Y-m-d H:i:s', strtotime($created))."'" : 'NULL';
    $exist = sql_fetch("select id from lt_source where mb_id = '".lt_esc($mb_id)."' and type = 'meta' and form_id = '".lt_esc($form_id)."'");
    $qjson = lt_esc(json_encode($questions, JSON_UNESCAPED_UNICODE));
    if ($exist) {
        sql_query("update lt_source set name = '".lt_esc($name)."', page_id = '".lt_esc($page_id)."', page_name = '".lt_esc($page_name)."',
                   questions = '{$qjson}'".($st !== '' ? ", form_status = '{$st}'" : '').($created ? ", form_created = {$fc}" : '')." where id = '".(int)$exist['id']."'");
        return (int)$exist['id'];
    }
    sql_query("insert into lt_source set mb_id = '".lt_esc($mb_id)."', type = 'meta', page_id = '".lt_esc($page_id)."',
               page_name = '".lt_esc($page_name)."', form_id = '".lt_esc($form_id)."', name = '".lt_esc($name)."',
               questions = '{$qjson}', form_status = '{$st}', form_created = {$fc}, active = 0, var_map = '{}', admins = '[]', staff = '[]', created_at = '".lt_now()."'");
    $sid = (int)sql_insert_id();
    // 메타에서 지금 쓰는 새 양식이면 알려 주기 (처음 연결할 때 예전 양식이 한꺼번에 들어오는 건 빼고 · 최근 7일 안에 만든 양식만)
    if ($sid && ($st === '' || $st === 'ACTIVE') && (!$created || strtotime($created) > time() - 7 * 86400))
        lt_push($mb_id, 'new_form', '🆕 새 양식이 들어왔어요', "'".$name."' 양식이 리드톡에 들어왔어요. 템플릿과 받는 사람을 정하고 켜야 알림톡이 가요.", 'form_edit.php?id='.$sid);
    return $sid;
}

// 메타 페이지의 리드폼 목록 다시 불러오기 → ['ok','msg','count','new']
function lt_fb_sync_forms($pg, $subscribe = false)
{
    $token = lt_dec($pg['page_token']);
    if ($subscribe) {
        $sub = meta_subscribe_page($pg['page_id'], $token);
        sql_query("update lt_fb_page set subscribed='".($sub['ok'] ? 1 : 0)."', last_error='".lt_esc($sub['ok'] ? '' : '리드 알림 연결 실패: '.$sub['msg'])."' where id='".(int)$pg['id']."'");
    }
    $f = meta_page_forms($pg['page_id'], $token);
    lt_fb_page_track($pg, $f);
    if (!$f['ok']) return ['ok' => false, 'msg' => $f['msg'], 'count' => 0, 'new' => 0];
    $before = (int)sql_fetch("select count(*) c from lt_source where mb_id='".lt_esc($pg['mb_id'])."' and type='meta'")['c'];
    foreach ($f['forms'] as $form) {
        lt_source_add_meta($pg['mb_id'], $pg['page_id'], $pg['page_name'], $form['id'], $form['name'] ?? $form['id'], meta_questions_normalize($form['questions'] ?? []), $form['status'] ?? '', $form['created_time'] ?? '');
    }
    $after = (int)sql_fetch("select count(*) c from lt_source where mb_id='".lt_esc($pg['mb_id'])."' and type='meta'")['c'];
    return ['ok' => true, 'msg' => '', 'count' => count($f['forms']), 'new' => max(0, $after - $before)];
}

// 당근 시트 한 개 확인
function lt_check_daangn_source($src, $send = true)
{
    $v = gs_values($src['sheet_id'], $src['sheet_tab']);
    if (!$v['ok']) {
        sql_query("update lt_source set last_error = '".lt_esc($v['msg'])."' where id = '".(int)$src['id']."'");
        if ($send && !empty($src['active']))
            lt_push($src['mb_id'], 'daangn_fail', '⚠️ 당근 시트를 읽지 못했어요', "'".$src['name']."' 시트를 읽지 못해 당근 리드를 가져오지 못하고 있어요. 시트 공유가 풀렸는지 확인해 주세요.", 'daangn.php', 'daangn:'.$src['id'], 6 * 3600);
        return ['ok' => false, 'msg' => $v['msg'], 'new' => 0];
    }
    $rows = $v['rows'];
    if (count($rows) < 1) return ['ok' => true, 'new' => 0];
    $head = array_map('trim', $rows[0]);

    // 질문 목록(제목줄) 갱신
    $qs = [];
    foreach ($head as $i => $h) if ($h !== '') $qs[] = ['key' => 'c'.$i, 'label' => $h, 'type' => '', 'options' => []];
    $qjson = json_encode($qs, JSON_UNESCAPED_UNICODE);
    if ($qjson !== $src['questions']) {
        sql_query("update lt_source set questions = '".lt_esc($qjson)."' where id = '".(int)$src['id']."'");
        $src['questions'] = $qjson;
    }

    $total = count($rows) - 1;
    $start = (int)$src['last_row'];
    if ($total < $start) $start = 0; // 행이 지워졌으면 처음부터 다시 (중복은 자동으로 걸러짐)
    $new = 0;
    for ($i = $start + 1; $i <= $total; $i++) {
        $row = $rows[$i];
        if (!array_filter($row, function ($c) { return trim((string)$c) !== ''; })) continue;
        $answers = [];
        $lead_time = null;
        foreach ($head as $c => $h) {
            if ($h === '') continue;
            $val = trim((string)($row[$c] ?? ''));
            $answers[] = ['key' => 'c'.$c, 'label' => $h, 'value' => $val, 'type' => ''];
            if (!$lead_time && $val && preg_match('/(응답 일시|접수|일시|created_time)/u', $h)) {
                $ts = strtotime(str_replace(['. ', '.'], ['-', '-'], $val));
                if ($ts) $lead_time = date('Y-m-d H:i:s', $ts);
            }
        }
        $ext = md5(json_encode($row, JSON_UNESCAPED_UNICODE));
        $lead_id = lt_lead_save($src, $ext, $answers, $lead_time, $send ? 'none' : 'import');
        if ($lead_id) { $new++; if ($send) lt_process_lead($lead_id); }
    }
    sql_query("update lt_source set last_row = '{$total}', last_checked = '".lt_now()."', last_error = '' where id = '".(int)$src['id']."'");
    return ['ok' => true, 'new' => $new];
}

// 메타 양식 상태
function lt_form_status_label($s)
{
    return ['ACTIVE' => ['메타: 사용 중', 'green'], 'ARCHIVED' => ['메타: 보관됨', 'gray'], 'DRAFT' => ['메타: 임시 저장', 'orange'], 'DELETED' => ['메타: 삭제됨', 'red']][strtoupper((string)$s)] ?? null;
}

function lt_status_label($s)
{
    return [
        'none' => ['대기', 'gray'], 'sent' => ['발송', 'green'], 'partial' => ['일부 실패', 'orange'], 'fail' => ['실패', 'red'],
        'off' => ['알림톡 꺼짐', 'gray'], 'limit' => ['한도 초과', 'orange'], 'expired' => ['기간 만료', 'orange'], 'import' => ['가져옴', 'gray'],
    ][$s] ?? [$s, 'gray'];
}

/** 질문·답변 속 이모티콘 빼기 (알림톡에서 글자만 깔끔하게) */
function lt_strip_emoji($s)
{
    $s = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2300}-\x{23FF}\x{FE0F}\x{200D}\x{20E3}\x{3030}\x{303D}\x{3297}\x{3299}\x{E0020}-\x{E007F}]/u', '', (string)$s);
    $s = preg_replace('/\s*:\s*$/u', '', $s);
    return trim(preg_replace('/[ \t]{2,}/u', ' ', $s));
}


/* ── 상담 결과 받기 (담당자가 링크를 눌러 1~4번 선택) ── */
function lt_fb_default_text()
{
    return "📋 보내 주신 결과로 메타광고 최적화를 해 드리고 있어요.\n상담 결과를 남겨주세요\n\n1번 신청한 적 없음\n2번 전화 안 받음\n3번 통화함\n4번 내방 잡힘\n\n아래 링크를 눌러 몇 번인지 꼭 남겨 주세요 👇\n{링크}";
}
/** 상담 결과 링크 화면 맨 위 안내 문구 기본값 */
function lt_fb_page_default() { return '보내 주신 결과로 똥콜을 최대한 줄이려고 메타광고 설정을 최적화하고 있어요. 상담 결과를 꼭 남겨 주세요.'; }
function lt_fb_old_default() { return "📋 상담 결과를 알려 주세요\n\n1번 신청한 적 없음\n2번 전화 안 받음\n3번 통화함\n4번 내방 잡힘\n\n보내 주신 결과로 광고 최적화를 해 드리고 있어요.\n그러니 아래 링크를 눌러 몇 번인지 꼭 남겨 주세요 👇\n{링크}"; }
/** 문의내용 줄 앞 표시 (최고관리자 양식은 ✅, 그 밖은 ·) */
/** 새벽·아침(0시~7시 59분)에 고객이 남긴 리드면 안내 글 (최고관리자 양식만) */
function lt_night_note($lead)
{
    if (empty($lead['mb_id']) || !lt_is_super($lead['mb_id'])) return '';
    $t = strtotime($lead['lead_time'] ?: $lead['received_at']);
    if (!$t || (int)date('G', $t) >= 8) return '';
    return "\n\n🌙 새벽·아침에 온 리드양식이에요.\n오후 늦게 전화해 보세요.";
}
function lt_bullet($src) { return (!empty($src['mb_id']) && lt_is_super($src['mb_id'])) ? '✅ ' : '· '; }
/** 상담 결과 문구 넣기: 템플릿에 '상담 결과 문구' 변수가 있으면 거기(템플릿 맨 아래 등), 없으면 문의내용 끝에 */
function lt_fb_put($src, $vars, $txt)
{
    $has = false;
    foreach ((array)json_decode($src['var_map'] ?? '{}', true) as $var => $m) {
        if (($m['type'] ?? '') === 'fbtext') { $vars['#{'.$var.'}'] = $txt; $has = true; }
    }
    return $has ? $vars : lt_vars_append($src, $vars, "\n\n".$txt);
}
/** 결과 항목 (메타로 보낼 때: 1·2번 관심 없음 / 3·4번 전환됨) */
function lt_fb_options()
{
    return [1 => ['신청한 적 없음', 'no'], 2 => ['전화 안 받음', 'no'], 3 => ['통화함', 'yes'], 4 => ['내방 잡힘', 'yes']];
}
function lt_fb_link($lead)
{
    $tok = (string)($lead['fb_token'] ?? '');
    if ($tok === '') {
        $a = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($try = 0; $try < 5; $try++) {
            $tok = ''; for ($i = 0; $i < 10; $i++) $tok .= $a[random_int(0, strlen($a) - 1)];
            if (!sql_fetch("select id from lt_lead where fb_token='{$tok}'")) break;
        }
        sql_query("update lt_lead set fb_token='{$tok}' where id='".(int)$lead['id']."'");
    }
    // 자동실행(cron)에서도 주소가 맞게: 항상 https://도메인/lt/r.php
    $host = (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])) ? 'leadtok.kr' : preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST']);
    return 'https://'.$host.'/lt/r.php?k='.$tok;
}

/** 문의내용(all) 변수 끝에 글을 붙여요 */
function lt_vars_append($src, $vars, $text)
{
    if ($text === '') return $vars;
    foreach ((array)json_decode($src['var_map'] ?? '{}', true) as $var => $m) {
        if (($m['type'] ?? '') !== 'all') continue;
        $k = '#{'.$var.'}';
        $cur = $vars[$k] ?? '-';
        $vars[$k] = ($cur === '-' ? '' : $cur).$text;
    }
    return $vars;
}

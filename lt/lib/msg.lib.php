<?php
/* =====================================================================
   알림톡 발송 엔진 (딜러사 엠앤와이즈)
   · 채널: 회원 자기 채널(lt_channel mb_id=회원) 또는 리드톡 기본 채널(mb_id='')
   · 템플릿: 회원 템플릿(lt_tpl mb_id=회원, 그 채널 전용) + 리드톡 공용 템플릿(mb_id='', 그룹 → 그룹에 든 모든 채널)
   · 발송 묶음(lt_msg_group) → 메시지(lt_msg) · 1통마다 충전금 차감, 실패하면 돌려줌
   · 화면 코드가 예전(솔라피) 모양을 그대로 쓰도록 템플릿을 같은 모양으로 바꿔 줘요 (lt_tpl_as_sol)
   ===================================================================== */
if (!defined('_GNUBOARD_')) exit;

/** 이 회원이 딜러사로 보내는지 (관리자 설정에서 딜러사 발송을 켜고, 회원이 솔라피로 고정되지 않았을 때) */
function lt_use_wt($lm)
{
    if (!$lm) return false;
    if (lt_setting('wt_on', '0') !== '1') return false;
    return ($lm['msg_via'] ?? '') !== 'solapi';
}

/* ---------------- 채널 ---------------- */
function lt_default_channel()
{
    $sk = trim(lt_setting('wt_default_sk', ''));
    if ($sk === '') return null;
    $c = sql_fetch("select * from lt_channel where sender_key='".lt_esc($sk)."'");
    if (!$c) {
        sql_query("insert ignore into lt_channel set mb_id='', sender_key='".lt_esc($sk)."', yellow_id='".lt_esc(lt_setting('wt_default_yid', ''))."',
                   name='".lt_esc(lt_setting('wt_default_name', '리드톡'))."', status='A', in_group=0, created_at='".lt_now()."'");
        $c = sql_fetch("select * from lt_channel where sender_key='".lt_esc($sk)."'");
    }
    return $c;
}
/** 회원이 보낼 수 있는 채널 [sender_key => row] (리드톡 기본 채널 먼저) */
function lt_channels_for($mb_id)
{
    $out = [];
    if ($d = lt_default_channel()) { $d['is_default'] = 1; $out[$d['sender_key']] = $d; }
    $r = sql_query("select * from lt_channel where mb_id='".lt_esc($mb_id)."' and status <> 'D' order by id");
    while ($c = sql_fetch_array($r)) { $c['is_default'] = 0; $out[$c['sender_key']] = $c; }
    return $out;
}
function lt_channel_label($c) { return !empty($c['is_default']) || ($c['mb_id'] ?? 'x') === '' ? '리드톡 기본 채널 ('.($c['name'] ?: '리드톡').')' : (($c['name'] ?: $c['yellow_id']).($c['yellow_id'] ? ' · '.$c['yellow_id'] : '')); }

/* ---------------- 템플릿 ---------------- */
/** 회원이 쓸 수 있는 템플릿 (본인 것 + 공용) · $approved=true 면 승인된 것만 */
function lt_tpls_for($mb_id, $approved = false)
{
    $dsk = lt_esc((string)lt_setting('wt_default_sk', '')); // 그룹키가 없을 때는 리드톡 기본 채널에 등록한 공용 템플릿
    $w = "deleted=0 and (mb_id='".lt_esc($mb_id)."' or (mb_id='' and (key_type='G'".($dsk !== '' ? " or sender_key='{$dsk}'" : '')."))) ";
    if ((string)$mb_id !== '') { // 리드톡 시스템 템플릿(회원 안내·로그인 인증번호)은 회원 목록에서 빼요
        $sys = array_filter([(int)lt_setting('notice_tpl', 0), (int)lt_setting('otp_tpl', 0)]);
        if ($sys) $w .= " and id not in (".implode(',', $sys).")";
    }
    if ($approved) $w .= " and insp='APR' and block=0";
    $out = [];
    $r = sql_query("select * from lt_tpl where {$w} order by mb_id='' desc, id desc");
    while ($t = sql_fetch_array($r)) $out[(int)$t['id']] = $t;
    return $out;
}
function lt_tpl_row($id) { return sql_fetch("select * from lt_tpl where id='".(int)$id."'") ?: null; }
/** 템플릿을 이 채널로 보낼 수 있는지 */
function lt_tpl_usable($t, $c, $mb_id)
{
    if (!$t || !$c || $t['deleted'] || $t['insp'] !== 'APR' || $t['block']) return false;
    if ($t['mb_id'] === '' && $t['key_type'] === 'G') return !empty($c['in_group']) && (($c['mb_id'] ?? '') === '' || $c['mb_id'] === $mb_id);
    if ($t['mb_id'] === '') return $t['sender_key'] === $c['sender_key'] && ($c['mb_id'] ?? '') === ''; // 기본 채널 공용 템플릿은 기본 채널로만
    return $t['mb_id'] === $mb_id && $t['sender_key'] === $c['sender_key'];
}
function lt_tpl_buttons($t) { return array_values(array_filter((array)json_decode((string)$t['buttons'], true))); }
/** 화면용: 솔라피 템플릿과 같은 모양으로 */
function lt_tpl_as_sol($t)
{
    $st = ['APR' => 'APPROVED', 'REJ' => 'REJECTED', 'REQ' => 'INSPECTING', 'REG' => 'PENDING'][$t['insp']] ?? 'PENDING';
    return ['templateId' => 'wt:'.$t['id'], 'name' => $t['name'], 'content' => (string)$t['content'], 'emphasizeType' => $t['emph_type'] === 'TEXT' ? 'TEXT' : 'NONE',
            'emphasizeTitle' => $t['title'], 'emphasizeSubtitle' => $t['subtitle'], 'extra' => (string)$t['extra'], 'channelId' => $t['sender_key'], 'status' => $st,
            'shared' => $t['mb_id'] === '', 'buttons' => array_map(function ($b) { return ['buttonName' => $b['name'] ?? '', 'buttonType' => $b['linkType'] ?? 'WL',
            'linkMo' => $b['linkMo'] ?? '', 'linkPc' => $b['linkPc'] ?? '']; }, lt_tpl_buttons($t))];
}
/** #{변수} 를 값으로 바꿔 실제 보낼 내용 만들기 → [message, title, button(발송 형식)] */
function lt_tpl_render($t, $vars)
{
    $rep = function ($s) use ($vars) {
        return preg_replace_callback('/#\{([^}]+)\}/u', function ($m) use ($vars) {
            $k = '#{'.$m[1].'}';
            $v = array_key_exists($k, $vars) ? $vars[$k] : (array_key_exists($m[1], $vars) ? $vars[$m[1]] : '-');
            return (string)$v === '' ? '-' : (string)$v;
        }, (string)$s);
    };
    $btn = [];
    foreach (lt_tpl_buttons($t) as $b) {
        $x = ['name' => $b['name'] ?? '', 'type' => $b['linkType'] ?? 'WL'];
        if (!empty($b['linkMo'])) $x['url_mobile'] = $rep($b['linkMo']);
        if (!empty($b['linkPc'])) $x['url_pc'] = $rep($b['linkPc']);
        if (!empty($b['linkIos'])) $x['scheme_ios'] = $rep($b['linkIos']);
        if (!empty($b['linkAnd'])) $x['scheme_android'] = $rep($b['linkAnd']);
        $btn[] = $x;
    }
    return ['message' => mb_substr($rep($t['content']), 0, 1000), 'title' => $t['emph_type'] === 'TEXT' ? mb_substr($rep($t['title']), 0, 50) : '', 'button' => $btn];
}
function lt_tpl_vars($t)
{
    $txt = $t['content'].' '.$t['title'];
    foreach (lt_tpl_buttons($t) as $b) $txt .= ' '.($b['linkMo'] ?? '').' '.($b['linkPc'] ?? '');
    preg_match_all('/#\{([^}]+)\}/u', $txt, $m);
    return array_values(array_unique($m[1]));
}
/** 딜러사 응답(템플릿 1개) → lt_tpl 저장 */
function lt_tpl_store($mb_id, $d, $fallback = [])
{
    $d = array_merge($fallback, array_filter((array)$d, function ($v) { return $v !== null; }));
    $sk = (string)($d['senderKey'] ?? ''); $code = (string)($d['templateCode'] ?? '');
    if ($sk === '' || $code === '') return 0;
    $f = ['mb_id' => $mb_id, 'sender_key' => $sk, 'key_type' => ($d['senderKeyType'] ?? 'S') === 'G' ? 'G' : 'S', 'code' => $code,
          'name' => $d['templateName'] ?? '', 'msg_type' => $d['templateMessageType'] ?? 'BA', 'emph_type' => $d['templateEmphasizeType'] ?? 'NONE',
          'title' => $d['templateTitle'] ?? '', 'subtitle' => $d['templateSubtitle'] ?? '', 'content' => $d['templateContent'] ?? '', 'extra' => $d['templateExtra'] ?? '',
          'buttons' => json_encode(array_values((array)($d['buttons'] ?? [])), JSON_UNESCAPED_UNICODE), 'category' => $d['categoryCode'] ?? '',
          'insp' => $d['inspectionStatus'] ?? 'REG', 'status' => $d['status'] ?? 'R', 'block' => !empty($d['block']) ? 1 : 0, 'dormant' => !empty($d['dormant']) ? 1 : 0,
          'comments' => json_encode(array_values((array)($d['comments'] ?? [])), JSON_UNESCAPED_UNICODE)];
    $set = []; foreach ($f as $k => $v) $set[] = "`{$k}`='".lt_esc((string)$v)."'";
    $ex = sql_fetch("select id from lt_tpl where sender_key='".lt_esc($sk)."' and code='".lt_esc($code)."'");
    if ($ex) { sql_query("update lt_tpl set ".implode(',', $set).", deleted=0, updated_at='".lt_now()."' where id='".(int)$ex['id']."'"); return (int)$ex['id']; }
    sql_query("insert into lt_tpl set ".implode(',', $set).", created_at='".lt_now()."', updated_at='".lt_now()."'");
    return (int)sql_insert_id();
}
/** 저장된 행 → 딜러사 응답 모양 (빠진 칸 채우기용) */
function lt_tpl_row_as_wt($t)
{
    return ['senderKey' => $t['sender_key'], 'senderKeyType' => $t['key_type'], 'templateCode' => $t['code'], 'templateName' => $t['name'], 'templateMessageType' => $t['msg_type'],
            'templateEmphasizeType' => $t['emph_type'], 'templateTitle' => $t['title'], 'templateSubtitle' => $t['subtitle'], 'templateContent' => $t['content'], 'templateExtra' => $t['extra'],
            'buttons' => lt_tpl_buttons($t), 'categoryCode' => $t['category'], 'inspectionStatus' => $t['insp'], 'status' => $t['status'], 'block' => $t['block'], 'dormant' => $t['dormant'],
            'comments' => (array)json_decode((string)$t['comments'], true)];
}
/** 검수 중인 템플릿 상태 새로 받기 (크론 · 화면) */
function lt_tpl_sync($where = "insp in ('REQ','REG') and deleted=0", $limit = 50)
{
    $n = 0;
    $r = sql_query("select * from lt_tpl where {$where} order by updated_at limit ".(int)$limit);
    while ($t = sql_fetch_array($r)) {
        $g = lt_wt_tpl_get($t['sender_key'], $t['key_type'], $t['code']);
        if (!$g['ok'] || !$g['data']) { sql_query("update lt_tpl set updated_at='".lt_now()."' where id='".(int)$t['id']."'"); continue; }
        $before = $t['insp'];
        lt_tpl_store($t['mb_id'], $g['data'], lt_tpl_row_as_wt($t)); // 응답에 빠진 칸은 지금 값 그대로
        $after = $g['data']['inspectionStatus'] ?? $before;
        if ($before !== $after && $t['mb_id'] !== '' && in_array($after, ['APR', 'REJ'], true))
            lt_push($t['mb_id'], 'tpl_result', $after === 'APR' ? '✅ 알림톡 템플릿이 승인됐어요' : '❌ 알림톡 템플릿이 반려됐어요',
                "'".$t['name']."' ".($after === 'APR' ? '템플릿을 이제 쓸 수 있어요.' : '템플릿이 반려됐어요. 사유를 확인하고 고쳐서 다시 신청해 주세요.'), 'kakao.php?tab=tpl');
        $n++;
    }
    return $n;
}

/* ---------------- 발송 ---------------- */
function lt_msg_gid() { return 'G'.date('ymdHis').strtoupper(bin2hex(random_bytes(6))); }
function lt_msg_group_new($mb_id, $src, $title, $extra = [])
{
    $gid = lt_msg_gid();
    $f = array_merge(['gid' => $gid, 'mb_id' => $mb_id, 'src' => $src, 'title' => mb_substr($title, 0, 250), 'status' => 'wait',
                      'req_ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'created_at' => lt_now()], $extra);
    $set = []; foreach ($f as $k => $v) $set[] = "`{$k}`=".($v === null ? 'NULL' : "'".lt_esc((string)$v)."'");
    sql_query("insert into lt_msg_group set ".implode(',', $set));
    lt_msg_group_log($gid, '메시지 그룹을 만들었어요 ('.($_SERVER['REMOTE_ADDR'] ?? '서버').')');
    return $gid;
}
function lt_msg_group_log($gid, $text)
{
    $g = sql_fetch("select log from lt_msg_group where gid='".lt_esc($gid)."'");
    $log = (array)json_decode((string)($g['log'] ?? ''), true);
    $log[] = ['t' => lt_now(), 'm' => $text];
    sql_query("update lt_msg_group set log='".lt_esc(json_encode(array_slice($log, -50), JSON_UNESCAPED_UNICODE))."' where gid='".lt_esc($gid)."'");
}
/** 묶음 숫자 다시 세기 */
function lt_msg_group_refresh($gid)
{
    $g = lt_esc($gid);
    $c = sql_fetch("select count(*) total, sum(status='ok') ok, sum(status='fail') fail, sum(status in ('wait','sent')) wait, sum(cost) cost from lt_msg where gid='{$g}'");
    $st = (int)$c['wait'] > 0 ? 'sending' : 'done';
    $grp = sql_fetch("select status from lt_msg_group where gid='{$g}'");
    if (($grp['status'] ?? '') === 'sched' && (int)$c['wait'] > 0) $st = 'sched';
    sql_query("update lt_msg_group set total='".(int)$c['total']."', ok='".(int)$c['ok']."', fail='".(int)$c['fail']."', wait='".(int)$c['wait']."',
               cost='".(int)$c['cost']."', status='{$st}'".($st === 'done' ? ", done_at=ifnull(done_at,'".lt_now()."')" : '')." where gid='{$g}'");
}

/**
 * 메시지 여러 건을 묶음에 넣고 바로 보내기
 * $items = [['phone'=>, 'who'=>, 'sender_key'=>, 'tpl'=>lt_tpl row, 'vars'=>[], 'lead_id'=>0, 'message'=>(이미 만든 내용, 선택)], ...]
 * $send_now=false 면 예약(넣어만 둠)
 * 돌려줌 ['ok'=>성공수, 'fail'=>실패수, 'items'=>[i => ['ok'=>bool,'msg'=>]]]
 */
function lt_msg_send($mb_id, $gid, $items, $send_now = true)
{
    $price = lt_wallet_exempt($mb_id) ? 0 : lt_msg_price();
    $res = ['ok' => 0, 'fail' => 0, 'items' => []];
    $queue = [];
    foreach ($items as $i => $it) {
        $t = $it['tpl'];
        $phone = lt_phone($it['phone'] ?? '');
        $r = isset($it['message']) ? ['message' => $it['message'], 'title' => $it['title'] ?? '', 'button' => $it['button'] ?? []] : lt_tpl_render($t, (array)($it['vars'] ?? []));
        $sn = $gid.'-'.str_pad((string)$i, 4, '0', STR_PAD_LEFT).'-'.bin2hex(random_bytes(3));
        $row = ['gid' => $gid, 'mb_id' => $mb_id, 'cust_sn' => $sn, 'sender_key' => $it['sender_key'], 'tpl_code' => $t['code'], 'phone' => $phone ?: (string)($it['phone'] ?? ''),
                'who' => mb_substr((string)($it['who'] ?? ''), 0, 60), 'content' => $r['message'], 'title' => $r['title'],
                'buttons' => json_encode($r['button'], JSON_UNESCAPED_UNICODE), 'status' => 'wait', 'lead_id' => (int)($it['lead_id'] ?? 0), 'created_at' => lt_now()];
        $fail = '';
        if ($phone === '') $fail = '전화번호 오류';
        if ($fail === '' && $send_now && $price > 0 && !lt_wallet_add($mb_id, -$price, 'use', $sn, '알림톡 '.lt_phone_fmt($phone))) $fail = '충전금 부족';
        if ($fail !== '') { $row['status'] = 'fail'; $row['alt_msg'] = $fail; $row['done_at'] = lt_now(); }
        elseif ($send_now) $row['cost'] = $price;
        $set = []; foreach ($row as $k => $v) $set[] = "`{$k}`='".lt_esc((string)$v)."'";
        sql_query("insert into lt_msg set ".implode(',', $set));
        if ($fail !== '') { $res['fail']++; $res['items'][$i] = ['ok' => false, 'msg' => $fail]; if ($fail === '충전금 부족') lt_wallet_empty_notice($mb_id); continue; }
        if ($send_now) $queue[$sn] = ['i' => $i, 'custMsgSn' => $sn, 'senderKey' => $it['sender_key'], 'phoneNum' => $phone, 'templateCode' => $t['code'],
                                     'message' => $r['message'], 'title' => $r['title'], 'button' => $r['button'], 'msgType' => $t['emph_type'] === 'IMAGE' ? 'AI' : ''];
        else $res['items'][$i] = ['ok' => true, 'msg' => '예약'];
    }
    if ($queue) {
        lt_msg_group_log($gid, '딜러사에 '.count($queue).'건 발송 요청');
        sql_query("update lt_msg_group set sent_at=ifnull(sent_at,'".lt_now()."') where gid='".lt_esc($gid)."'");
        $out = lt_wt_send(array_values($queue));
        foreach ($queue as $sn => $q) {
            $o = $out[$sn] ?? ['sn' => '', 'code' => 'EE', 'alt' => '', 'msg' => '응답 없음'];
            $ok = lt_msg_apply($sn, $o);
            if ($ok === true) { $res['ok']++; $res['items'][$q['i']] = ['ok' => true, 'msg' => '']; }
            elseif ($ok === null) { $res['ok']++; $res['items'][$q['i']] = ['ok' => true, 'msg' => '발송 중']; }
            else { $res['fail']++; $res['items'][$q['i']] = ['ok' => false, 'msg' => lt_msg_fail_text($o)]; }
        }
    }
    lt_msg_group_refresh($gid);
    if ($price > 0) lt_wallet_after_use($mb_id);
    return $res;
}
function lt_msg_fail_text($o)
{
    $l = lt_wt_alt_label((string)($o['alt'] ?? ''));
    return trim(($l !== '' ? $l : ($o['msg'] ?? '실패')).((string)($o['alt'] ?? '') !== '' ? ' ('.$o['alt'].')' : ''));
}
/** 딜러사 결과 1건 반영 → true 성공 / false 실패(충전금 돌려줌) / null 아직 처리 중 */
function lt_msg_apply($sn, $o)
{
    $m = sql_fetch("select * from lt_msg where cust_sn='".lt_esc($sn)."'");
    if (!$m || in_array($m['status'], ['ok', 'fail'], true)) return $m && $m['status'] === 'ok';
    $code = (string)($o['code'] ?? '');
    $f = ['sn' => $o['sn'] ?: $m['sn'], 'code' => $code, 'alt' => (string)($o['alt'] ?? ''), 'alt_msg' => mb_substr((string)($o['msg'] ?? ''), 0, 250), 'sent_at' => $m['sent_at'] ?: lt_now()];
    $state = null;
    if ($code === 'AS') $state = true;
    elseif (in_array($code, ['AF', 'RF', 'EF', 'EE', 'EO'], true) || ($code === 'EL' && strtotime($m['created_at']) < time() - 3 * 86400)) $state = false;
    if ($state === true) { $f['status'] = 'ok'; $f['done_at'] = lt_now(); }
    elseif ($state === false) {
        $f['status'] = 'fail'; $f['done_at'] = lt_now(); $f['alt_msg'] = mb_substr(lt_msg_fail_text($o), 0, 250);
        if ((int)$m['cost'] > 0) { lt_wallet_add($m['mb_id'], (int)$m['cost'], 'refund', $sn, '실패 환급 '.lt_phone_fmt($m['phone'])); $f['cost'] = 0; }
    } else $f['status'] = 'sent';
    $set = []; foreach ($f as $k => $v) $set[] = "`{$k}`='".lt_esc((string)$v)."'";
    sql_query("update lt_msg set ".implode(',', $set)." where id='".(int)$m['id']."'");
    return $state;
}
/** 처리 중인 메시지 결과 확인 + 예약 발송 (크론에서 1분~5분마다) */
function lt_msg_cron()
{
    $out = ['poll' => 0, 'sched' => 0];
    if (lt_setting('msg_purge_day') !== date('Ymd')) { // 발송 내역 3개월 보관 (하루 한 번 정리)
        lt_setting_set('msg_purge_day', date('Ymd'));
        $cut = date('Y-m-d', strtotime('-3 month -1 day'));
        sql_query("delete from lt_msg where created_at < '{$cut}' limit 20000");
        sql_query("delete from lt_msg_group where created_at < '{$cut}' and status in ('done','cancel') limit 5000");
    }
    // 1) 처리 중 결과 확인
    $r = sql_query("select cust_sn, sn, gid from lt_msg where status='sent' and sn <> '' and created_at > '".date('Y-m-d H:i:s', time() - 4 * 86400)."' order by id limit 300");
    $pairs = []; $gids = [];
    while ($m = sql_fetch_array($r)) { $pairs[] = [$m['sn'], $m['cust_sn']]; $gids[$m['gid']] = 1; }
    if ($pairs) {
        foreach (lt_wt_results($pairs) as $sn => $o) { if (lt_msg_apply($sn, $o) !== null) $out['poll']++; }
        foreach (array_keys($gids) as $g) lt_msg_group_refresh($g);
    }
    // 2) 예약 시간이 된 묶음 보내기
    $gs = sql_query("select * from lt_msg_group where status='sched' and sched_at <= '".lt_now()."' limit 20");
    while ($g = sql_fetch_array($gs)) {
        sql_query("update lt_msg_group set status='sending' where id='".(int)$g['id']."' and status='sched'");
        lt_msg_group_log($g['gid'], '예약 시간이 되어 발송을 시작했어요');
        lt_msg_send_queued($g);
        $out['sched']++;
    }
    return $out;
}
/** 예약으로 넣어 둔 메시지 보내기 */
function lt_msg_send_queued($g)
{
    $mb_id = $g['mb_id']; $price = lt_wallet_exempt($mb_id) ? 0 : lt_msg_price();
    $r = sql_query("select * from lt_msg where gid='".lt_esc($g['gid'])."' and status='wait' and sn=''");
    $queue = [];
    while ($m = sql_fetch_array($r)) {
        if ($price > 0 && !lt_wallet_add($mb_id, -$price, 'use', $m['cust_sn'], '알림톡(예약) '.lt_phone_fmt($m['phone']))) {
            sql_query("update lt_msg set status='fail', alt_msg='충전금 부족', done_at='".lt_now()."' where id='".(int)$m['id']."'");
            lt_wallet_empty_notice($mb_id); continue;
        }
        sql_query("update lt_msg set cost='{$price}' where id='".(int)$m['id']."'");
        $queue[$m['cust_sn']] = ['custMsgSn' => $m['cust_sn'], 'senderKey' => $m['sender_key'], 'phoneNum' => $m['phone'], 'templateCode' => $m['tpl_code'],
                                 'message' => $m['content'], 'title' => $m['title'], 'button' => (array)json_decode((string)$m['buttons'], true)];
    }
    if ($queue) { $out = lt_wt_send(array_values($queue)); foreach ($queue as $sn => $q) lt_msg_apply($sn, $out[$sn] ?? ['code' => 'EE', 'msg' => '응답 없음']); }
    lt_msg_group_refresh($g['gid']);
    if ($price > 0) lt_wallet_after_use($mb_id);
}

/** 리드 알림 1건 보내기 (lead.lib 의 lt_process_lead 에서 씀) — 솔라피와 같은 모양으로 ['ok','msg'] */
function lt_wt_send_lead($lm, $src, $lead, $phone, $who, $vars, &$gid)
{
    $tid = (int)preg_replace('/^wt:/', '', (string)$src['template_id']);
    $t = lt_tpl_row($tid);
    $chs = lt_channels_for($lm['mb_id']);
    $c = $chs[$src['pf_id']] ?? null;
    if (!$t) return ['ok' => false, 'msg' => '템플릿을 찾지 못했어요'];
    if (!$c) return ['ok' => false, 'msg' => '보낼 카카오 채널이 없어요'];
    if (!lt_tpl_usable($t, $c, $lm['mb_id'])) return ['ok' => false, 'msg' => '이 채널에서 쓸 수 없는 템플릿이에요 (승인 상태 확인)'];
    if (lt_wt_ready() !== '') return ['ok' => false, 'msg' => '알림톡 발송 준비 중이에요'];
    if (!$gid) $gid = lt_msg_group_new($lm['mb_id'], 'lead', "'".$src['name']."' 리드 알림 · ".($lead['name'] ?: lt_phone_fmt($lead['phone'])),
                                       ['channel_name' => lt_channel_label($c), 'tpl_name' => $t['name']]);
    $r = lt_msg_send($lm['mb_id'], $gid, [['phone' => $phone, 'who' => $who, 'sender_key' => $c['sender_key'], 'tpl' => $t, 'vars' => $vars, 'lead_id' => (int)$lead['id']]]);
    return $r['items'][0] ?? ['ok' => false, 'msg' => '발송 실패'];
}

/* ---------------- 템플릿 만들기·고치기 (회원 화면 · 관리자 공용 템플릿 같이 씀) ---------------- */
/** POST 값 → 딜러사 템플릿 필드 */
function lt_tpl_post_fields()
{
    $btns = []; $ord = 1;
    $bt = (array)lt_in('btn_type', []); $bn = (array)lt_in('btn_name', []); $bm = (array)lt_in('btn_mo', []); $bp = (array)lt_in('btn_pc', []);
    foreach ($bt as $i => $t) {
        $t = preg_replace('/[^A-Z0-9]/', '', (string)$t); $name = trim((string)($bn[$i] ?? ''));
        if ($t === '' || ($name === '' && $t !== 'AC')) continue;
        $b = ['ordering' => $ord++, 'linkType' => $t, 'name' => $t === 'AC' ? '채널 추가' : mb_substr($name, 0, 14)];
        if ($t === 'WL') { $b['linkMo'] = trim((string)($bm[$i] ?? '')); if (trim((string)($bp[$i] ?? '')) !== '') $b['linkPc'] = trim((string)$bp[$i]); }
        $btns[] = $b;
    }
    $emph = lt_in('emph') === 'TEXT' ? 'TEXT' : 'NONE';
    $extra = trim(str_replace("\r\n", "\n", (string)lt_in('extra')));
    $hasAC = false; foreach ($btns as $b) if ($b['linkType'] === 'AC') $hasAC = true;
    $mtype = $extra !== '' ? ($hasAC ? 'MI' : 'EX') : ($hasAC ? 'AD' : 'BA');
    $d = ['templateName' => mb_substr(trim((string)lt_in('name')), 0, 200), 'templateMessageType' => $mtype, 'templateEmphasizeType' => $emph,
          'templateContent' => str_replace("\r\n", "\n", (string)lt_in('content')), 'categoryCode' => trim((string)lt_in('categoryCode')) ?: '999999',
          'securityFlag' => false, 'buttons' => $btns];
    if ($emph === 'TEXT') { $d['templateTitle'] = trim((string)lt_in('emTitle')); $d['templateSubtitle'] = trim((string)lt_in('emSub')); }
    if ($extra !== '') $d['templateExtra'] = $extra;
    return $d;
}
/** 새로 만들기 또는 고치기 → ['ok','msg','id'] */
function lt_tpl_save($mb_id, $sk, $type, $edit_id = 0, $inspect = false)
{
    $d = lt_tpl_post_fields();
    if ($d['templateName'] === '' || trim($d['templateContent']) === '') return ['ok' => false, 'msg' => '템플릿 이름과 내용을 넣어 주세요.', 'id' => 0];
    if (mb_strlen($d['templateContent']) > 1300) return ['ok' => false, 'msg' => '내용은 1,300자까지 쓸 수 있어요.', 'id' => 0];
    if ($type === 'G' && in_array($d['templateMessageType'], ['AD', 'MI'], true)) return ['ok' => false, 'msg' => '공용(그룹) 템플릿에는 [채널 추가] 버튼을 넣을 수 없어요. 버튼을 빼고 저장해 주세요.', 'id' => 0];
    $old = $edit_id ? lt_tpl_row($edit_id) : null;
    if ($old && ($old['mb_id'] !== $mb_id)) return ['ok' => false, 'msg' => '고칠 수 없는 템플릿이에요.', 'id' => 0];
    if ($old) {
        $r = lt_wt_tpl_update($old['sender_key'], $old['key_type'], $old['code'], [
            'templateCode' => $old['code'], 'templateName' => $d['templateName'], 'templateMessageType' => $d['templateMessageType'],
            'templateEmphasizeType' => $d['templateEmphasizeType'], 'templateContent' => $d['templateContent'], 'categoryCode' => $d['categoryCode'],
            'templateExtra' => $d['templateExtra'] ?? null, 'templateTitle' => $d['templateTitle'] ?? null, 'templateSubtitle' => $d['templateSubtitle'] ?? null,
            'securityFlag' => false, 'buttons' => $d['buttons']]);
        $code = $old['code']; $sk = $old['sender_key']; $type = $old['key_type'];
    } else {
        $code = 'LT'.date('ymdHis').strtoupper(bin2hex(random_bytes(3)));
        $r = lt_wt_tpl_create($sk, $type, array_merge(['templateCode' => $code], $d));
    }
    if (!$r['ok']) return ['ok' => false, 'msg' => '템플릿 저장 실패: '.$r['msg'], 'id' => $edit_id];
    $id = lt_tpl_store($mb_id, $r['data'] ?: [], array_merge($d, ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'inspectionStatus' => 'REG', 'status' => 'R']));
    if ($inspect) {
        $q = lt_wt_tpl_request($sk, $type, $code);
        if ($q['ok']) sql_query("update lt_tpl set insp='REQ', updated_at='".lt_now()."' where id='{$id}'");
        return ['ok' => true, 'msg' => $q['ok'] ? '저장하고 검수를 신청했어요. 보통 1~2 영업일 안에 결과가 나와요.' : '저장했지만 검수 신청 실패: '.$q['msg'], 'id' => $id];
    }
    return ['ok' => true, 'msg' => '템플릿을 저장했어요. 내용을 확인하고 [검수 신청]을 눌러 주세요.', 'id' => $id];
}
/** 검수 신청·취소·승인 취소·휴면 해제·숨기기 */
function lt_tpl_action($mb_id, $id, $act)
{
    $t = lt_tpl_row($id);
    if (!$t || $t['mb_id'] !== $mb_id) return ['ok' => false, 'msg' => '템플릿을 찾지 못했어요.'];
    $r = ['ok' => true, 'msg' => ''];
    if ($act === 'inspect') { $r = lt_wt_tpl_request($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REQ' where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '검수를 신청했어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'cancel') { $r = lt_wt_tpl_cancel_request($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REG' where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '검수를 취소했어요. 이제 고칠 수 있어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'unapprove') { $r = lt_wt_tpl_cancel_approval($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REG' where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '승인을 취소했어요. 고친 뒤 다시 검수를 신청해 주세요.' : '실패: '.$r['msg']; }
    elseif ($act === 'wake') { $r = lt_wt_tpl_dormant_release($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set dormant=0 where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '휴면을 풀었어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'hide' || $act === 'show') { sql_query("update lt_tpl set hidden='".($act === 'hide' ? 1 : 0)."' where id='".(int)$id."'"); $r['msg'] = $act === 'hide' ? '템플릿을 숨겼어요.' : '다시 보이게 했어요.'; }
    elseif ($act === 'sync') { lt_tpl_sync("id='".(int)$id."'", 1); $r['msg'] = '최신 상태로 새로 받았어요.'; }
    return $r;
}
/** 템플릿 만들기 화면 (폼 + 오른쪽 카톡 미리보기) */
function lt_tpl_form_html($t, $cats, $hidden = [])
{
    $t = $t ?: ['id' => 0, 'name' => '', 'content' => '', 'emph_type' => 'NONE', 'title' => '', 'subtitle' => '', 'extra' => '', 'buttons' => '[]', 'category' => '999999'];
    $btns = lt_tpl_buttons($t);
    ob_start(); ?>
<div class="tp-wrap">
  <form method="post" class="lt-card lt-form tp-form"><?php echo lt_token_field(); ?>
    <?php foreach ($hidden as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">'; ?>
    <input type="hidden" name="tpl_id" value="<?php echo (int)$t['id']; ?>">
    <h2><?php echo $t['id'] ? '템플릿 고치기' : '새 템플릿 만들기'; ?></h2>
    <label>템플릿 이름 <span class="hint">· 나만 보는 이름 (예: 상담 접수 알림)</span></label>
    <input type="text" name="name" value="<?php echo lt_h($t['name']); ?>" maxlength="100" required>
    <label>카테고리</label>
    <select name="categoryCode"><?php foreach ($cats as $c) { $cc = $c['code'] ?? ''; ?><option value="<?php echo lt_h($cc); ?>" <?php echo $cc === $t['category'] ? 'selected' : ''; ?>><?php echo lt_h(trim(($c['groupName'] ?? '').' · '.($c['name'] ?? ''), ' ·')); ?></option><?php } ?>
      <?php if (!$cats) echo '<option value="999999">기타</option>'; ?></select>
    <label>강조 표기 <span class="hint">· 말풍선 위에 크게 보이는 한 줄</span></label>
    <select name="emph" id="tpEmph"><option value="NONE">사용 안 함</option><option value="TEXT" <?php echo $t['emph_type'] === 'TEXT' ? 'selected' : ''; ?>>강조 표기형</option></select>
    <div id="tpEmphBox" style="<?php echo $t['emph_type'] === 'TEXT' ? '' : 'display:none'; ?>">
      <div class="lt-grid c2"><div><label>강조 제목 (#{변수} 가능)</label><input type="text" name="emTitle" id="tpTitle" value="<?php echo lt_h($t['title']); ?>" maxlength="50"></div>
        <div><label>강조 보조 문구</label><input type="text" name="emSub" id="tpSub" value="<?php echo lt_h($t['subtitle']); ?>" maxlength="50"></div></div>
    </div>
    <label>내용 <span class="hint">· 바뀌는 곳은 #{고객명} 처럼 써요 · 1,300자까지</span></label>
    <textarea name="content" id="tpContent" rows="10" maxlength="1000" required><?php echo lt_h($t['content']); ?></textarea>
    <div class="tp-vars"><?php foreach (['고객명', '연락처', '접수일시', '문의내용', '현장명', '담당자'] as $v) echo '<button type="button" class="lt-btn xs gray" data-v="#{'.$v.'}">#{'.$v.'}</button> '; ?>
      <span class="lt-muted" id="tpCount">0 / 1000</span></div>
    <label>부가 정보 <span class="hint">· 말풍선 아래 회색 글씨 (변수 안 됨 · 선택)</span></label>
    <textarea name="extra" id="tpExtra" rows="2" maxlength="500"><?php echo lt_h($t['extra']); ?></textarea>
    <label>버튼 <span class="hint">· 최대 5개</span></label>
    <div id="tpBtns">
      <?php for ($i = 0; $i < 5; $i++) { $b = $btns[$i] ?? []; ?>
      <div class="tp-btn lt-grid c4" style="<?php echo $b || $i === 0 ? '' : 'display:none'; ?>">
        <select name="btn_type[]"><option value="">없음</option><option value="WL" <?php echo ($b['linkType'] ?? '') === 'WL' ? 'selected' : ''; ?>>웹링크</option>
          <option value="AC" <?php echo ($b['linkType'] ?? '') === 'AC' ? 'selected' : ''; ?>>채널 추가</option><option value="BK" <?php echo ($b['linkType'] ?? '') === 'BK' ? 'selected' : ''; ?>>봇 키워드</option>
          <option value="MD" <?php echo ($b['linkType'] ?? '') === 'MD' ? 'selected' : ''; ?>>메시지 전달</option></select>
        <input type="text" name="btn_name[]" placeholder="버튼 이름 (14자)" maxlength="14" value="<?php echo lt_h($b['name'] ?? ''); ?>">
        <input type="url" name="btn_mo[]" placeholder="모바일 주소 https://" value="<?php echo lt_h($b['linkMo'] ?? ''); ?>">
        <input type="url" name="btn_pc[]" placeholder="PC 주소 (선택)" value="<?php echo lt_h($b['linkPc'] ?? ''); ?>">
      </div><?php } ?>
    </div>
    <button type="button" class="lt-btn xs gray" id="tpAddBtn">+ 버튼 추가</button>
    <div class="lt-actions"><button class="lt-btn" name="act" value="tpl_save">저장만 하기</button>
      <button class="lt-btn" name="act" value="tpl_save_inspect" style="background:var(--pri-d)">저장하고 검수 신청</button></div>
    <p class="lt-muted">· 알림톡은 <b>정보성 내용</b>만 보낼 수 있어요 (광고 문구는 반려돼요). · 검수는 보통 1~2 영업일 걸려요. · 승인된 뒤 한 번이라도 보낸 템플릿은 고칠 수 없어요.</p>
  </form>
  <div class="tp-prev-wrap"><div class="tp-prev"><div class="tp-ch">카카오 알림톡</div><div class="tp-bubble"><div class="tp-head">알림톡 도착</div>
    <div class="tp-body"><div class="tp-emsub" id="pvSub"></div><div class="tp-emtitle" id="pvTitle"></div><div id="pvContent" class="tp-text"></div><div id="pvExtra" class="tp-extra"></div><div id="pvBtns"></div></div></div></div></div>
</div>
<style>.tp-wrap{display:grid;grid-template-columns:1fr 340px;gap:16px;align-items:start}@media(max-width:900px){.tp-wrap{grid-template-columns:1fr}}
.tp-prev-wrap{position:sticky;top:80px}.tp-prev{background:#abc1d1;border-radius:16px;padding:16px;min-height:300px}.tp-ch{font-size:13px;color:#333;margin-bottom:8px}
.tp-bubble{background:#fff;border-radius:12px;overflow:hidden;max-width:280px}.tp-head{background:#fee500;font-weight:800;padding:10px 14px;font-size:14px}
.tp-body{padding:14px}.tp-emsub{font-size:13px;color:#888}.tp-emtitle{font-size:18px;font-weight:800;margin:2px 0 10px}.tp-text{white-space:pre-wrap;font-size:14px;line-height:1.6;word-break:break-all}
.tp-extra{white-space:pre-wrap;font-size:12px;color:#888;margin-top:10px}.tp-pbtn{display:block;text-align:center;background:#f2f2f2;border-radius:6px;padding:9px;margin-top:8px;font-size:14px}
.tp-vars{margin:6px 0 4px}.tp-btn{margin-bottom:6px}</style>
<script>
(function(){
  var $=function(i){return document.getElementById(i)};
  function esc(s){return String(s).replace(/[&<>]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;'}[c]})}
  function hl(s){return esc(s).replace(/#\{([^}]+)\}/g,'<b style="color:#0e9f8e">#{$1}</b>')}
  function draw(){
    var em=$('tpEmph').value==='TEXT'; $('tpEmphBox').style.display=em?'':'none';
    $('pvTitle').innerHTML=em?hl($('tpTitle').value):''; $('pvSub').innerHTML=em?esc($('tpSub').value):'';
    $('pvContent').innerHTML=hl($('tpContent').value)||'<span style="color:#aaa">내용을 쓰면 여기에 보여요</span>';
    $('pvExtra').textContent=$('tpExtra').value; $('tpCount').textContent=$('tpContent').value.length+' / 1000';
    var h=''; document.querySelectorAll('.tp-btn').forEach(function(r){var t=r.querySelector('select').value,n=r.querySelector('input').value; if(t) h+='<span class="tp-pbtn">'+esc(t==='AC'?'채널 추가':(n||'버튼'))+'</span>'}); $('pvBtns').innerHTML=h;
  }
  document.querySelectorAll('.tp-form input,.tp-form textarea,.tp-form select').forEach(function(e){e.addEventListener('input',draw);e.addEventListener('change',draw)});
  document.querySelectorAll('.tp-vars button').forEach(function(b){b.addEventListener('click',function(){var c=$('tpContent'),p=c.selectionStart||c.value.length;c.value=c.value.slice(0,p)+b.dataset.v+c.value.slice(p);c.focus();draw();})});
  $('tpAddBtn').addEventListener('click',function(){var h=[].filter.call(document.querySelectorAll('.tp-btn'),function(r){return r.style.display==='none'}); if(h[0]) h[0].style.display='';});
  draw();
})();
</script>
<?php return ob_get_clean();
}

/**
 * 리드톡이 회원에게 보내는 안내 알림톡 (리드 한도 초과 등) — 리드톡 기본 채널 + 공용 '안내' 템플릿
 * 관리자 > 알림톡·충전 에서 안내 템플릿(#{내용} 변수 하나)을 골라 두면 보내요. 1통 단가는 회원 충전금에서 빠져요.
 * $key 로 같은 안내는 한 번만 보내요.
 */
function lt_sys_notice($mb_id, $text, $key)
{
    if (lt_setting('wt_on') !== '1') return false;
    $tid = (int)lt_setting('notice_tpl', 0); $def = lt_default_channel();
    if (!$tid || !$def || !($t = lt_tpl_row($tid)) || $t['insp'] !== 'APR') return false;
    $done = (array)json_decode((string)lt_setting('sys_notice_sent', '{}'), true);
    $k = $mb_id.'|'.$key;
    if (isset($done[$k])) return false;
    $mb = get_member($mb_id); $phone = lt_phone($mb['mb_hp'] ?? '');
    if ($phone === '') return false;
    $done[$k] = date('ymd');
    if (count($done) > 3000) $done = array_slice($done, -2000, null, true);
    lt_setting_set('sys_notice_sent', json_encode($done));
    $gid = lt_msg_group_new($mb_id, 'notice', '리드톡 안내');
    $vars = [];
    foreach (lt_tpl_vars($t) as $v) $vars[$v] = $text;
    lt_msg_send($mb_id, $gid, [['tpl' => $t, 'sender_key' => $def['sender_key'], 'phone' => $phone, 'who' => '리드톡 안내', 'vars' => $vars]]);
    return true;
}

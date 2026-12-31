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
    $out = ['message' => mb_substr($rep($t['content']), 0, 1300), 'title' => $t['emph_type'] === 'TEXT' ? lt_bytes_cut($rep($t['title']), 50) : '', 'button' => $btn,
            'msgType' => !empty($t['image_url']) || $t['emph_type'] === 'IMAGE' ? 'AI' : ''];
    if ($t['emph_type'] === 'ITEM_LIST') { // 리스트형: 헤더·하이라이트·목록도 같이 (변수 채워서)
        if (!empty($t['header'])) $out['header'] = lt_bytes_cut($rep($t['header']), 16);
        $hl = json_decode((string)($t['highlight'] ?? ''), true);
        if ($hl) $out['itemHighlight'] = ['title' => $rep($hl['title'] ?? ''), 'description' => $rep($hl['description'] ?? '')];
        $it = json_decode((string)($t['item'] ?? ''), true);
        if ($it && !empty($it['list'])) {
            $x = ['list' => array_map(function ($r) use ($rep) { return ['title' => $rep($r['title'] ?? ''), 'description' => $rep($r['description'] ?? '')]; }, $it['list'])];
            if (!empty($it['summary']['title'])) $x['summary'] = ['title' => $rep($it['summary']['title']), 'description' => $rep($it['summary']['description'] ?? '')];
            $out['item'] = $x;
        }
    }
    return $out;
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
          'comments' => json_encode(array_values((array)($d['comments'] ?? [])), JSON_UNESCAPED_UNICODE),
          'image_name' => $d['templateImageName'] ?? '', 'image_url' => $d['templateImageUrl'] ?? '', 'header' => $d['templateHeader'] ?? '',
          'highlight' => !empty($d['templateItemHighlight']) ? json_encode($d['templateItemHighlight'], JSON_UNESCAPED_UNICODE) : '',
          'item' => !empty($d['templateItem']) ? json_encode($d['templateItem'], JSON_UNESCAPED_UNICODE) : '', 'security' => !empty($d['securityFlag']) ? 1 : 0];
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
            'comments' => (array)json_decode((string)$t['comments'], true),
            'templateImageName' => $t['image_name'] ?? '', 'templateImageUrl' => $t['image_url'] ?? '', 'templateHeader' => $t['header'] ?? '',
            'templateItemHighlight' => json_decode((string)($t['highlight'] ?? ''), true) ?: null, 'templateItem' => json_decode((string)($t['item'] ?? ''), true) ?: null,
            'securityFlag' => !empty($t['security'])];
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
        if ($before !== $after && in_array($after, ['APR', 'REJ'], true) && function_exists('lt_mail_tpl')) lt_mail_tpl(lt_tpl_row((int)$t['id']), $after === 'APR' ? 'apr' : 'rej');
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
        $r = isset($it['message']) ? array_merge(lt_tpl_render($t, []), ['message' => $it['message'], 'title' => $it['title'] ?? '', 'button' => $it['button'] ?? []]) : lt_tpl_render($t, (array)($it['vars'] ?? []));
        $sn = $gid.'-'.str_pad((string)$i, 4, '0', STR_PAD_LEFT).'-'.bin2hex(random_bytes(3));
        $row = ['gid' => $gid, 'mb_id' => $mb_id, 'cust_sn' => $sn, 'sender_key' => $it['sender_key'], 'tpl_code' => $t['code'], 'phone' => $phone ?: (string)($it['phone'] ?? ''),
                'who' => mb_substr((string)($it['who'] ?? ''), 0, 60), 'content' => $r['message'], 'title' => $r['title'],
                'buttons' => json_encode($r['button'], JSON_UNESCAPED_UNICODE), 'status' => 'wait',
                'xtra' => json_encode(array_filter(['msgType' => $r['msgType'] ?? '', 'header' => $r['header'] ?? '', 'itemHighlight' => $r['itemHighlight'] ?? null, 'item' => $r['item'] ?? null]), JSON_UNESCAPED_UNICODE), 'lead_id' => (int)($it['lead_id'] ?? 0), 'created_at' => lt_now()];
        $fail = '';
        if ($phone === '') $fail = '전화번호 오류';
        if ($fail === '' && $send_now && $price > 0 && !lt_wallet_add($mb_id, -$price, 'use', $sn, '알림톡 '.lt_phone_fmt($phone))) $fail = '충전금 부족';
        if ($fail !== '') { $row['status'] = 'fail'; $row['alt_msg'] = $fail; $row['done_at'] = lt_now(); }
        elseif ($send_now) $row['cost'] = $price;
        $set = []; foreach ($row as $k => $v) $set[] = "`{$k}`='".lt_esc((string)$v)."'";
        sql_query("insert into lt_msg set ".implode(',', $set));
        if ($fail !== '') { $res['fail']++; $res['items'][$i] = ['ok' => false, 'msg' => $fail]; if ($fail === '충전금 부족') lt_wallet_empty_notice($mb_id); continue; }
        if ($send_now) $queue[$sn] = ['i' => $i, 'custMsgSn' => $sn, 'senderKey' => $it['sender_key'], 'phoneNum' => $phone, 'templateCode' => $t['code'],
                                     'message' => $r['message'], 'title' => $r['title'], 'button' => $r['button'], 'msgType' => $r['msgType'] ?? '',
                                     'header' => $r['header'] ?? '', 'itemHighlight' => $r['itemHighlight'] ?? null, 'item' => $r['item'] ?? null];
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
                                 'message' => $m['content'], 'title' => $m['title'], 'button' => (array)json_decode((string)$m['buttons'], true)] + (array)json_decode((string)($m['xtra'] ?? ''), true);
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
/** 검수 신청·취소·승인 취소·휴면 해제·숨기기 */
function lt_tpl_action($mb_id, $id, $act)
{
    $t = lt_tpl_row($id);
    if (!$t || $t['mb_id'] !== $mb_id) return ['ok' => false, 'msg' => '템플릿을 찾지 못했어요.'];
    $r = ['ok' => true, 'msg' => ''];
    if ($act === 'inspect') { $r = lt_wt_tpl_request($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REQ' where id='".(int)$id."'"); if ($r['ok']) lt_mail_tpl($t, 'req'); $r['msg'] = $r['ok'] ? '검수를 신청했어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'cancel') { $r = lt_wt_tpl_cancel_request($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REG' where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '검수를 취소했어요. 이제 고칠 수 있어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'unapprove') { $r = lt_wt_tpl_cancel_approval($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set insp='REG' where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '승인을 취소했어요. 고친 뒤 다시 검수를 신청해 주세요.' : '실패: '.$r['msg']; }
    elseif ($act === 'wake') { $r = lt_wt_tpl_dormant_release($t['sender_key'], $t['key_type'], $t['code']); if ($r['ok']) sql_query("update lt_tpl set dormant=0 where id='".(int)$id."'"); $r['msg'] = $r['ok'] ? '휴면을 풀었어요.' : '실패: '.$r['msg']; }
    elseif ($act === 'hide' || $act === 'show') { sql_query("update lt_tpl set hidden='".($act === 'hide' ? 1 : 0)."' where id='".(int)$id."'"); $r['msg'] = $act === 'hide' ? '템플릿을 숨겼어요.' : '다시 보이게 했어요.'; }
    elseif ($act === 'sync') { lt_tpl_sync("id='".(int)$id."'", 1); $r['msg'] = '최신 상태로 새로 받았어요.'; }
    return $r;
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

function lt_tpl_type_label($t) { return ['TEXT' => '강조표기형', 'IMAGE' => '이미지첨부형', 'ITEM_LIST' => '리스트형'][$t['emph_type'] ?? ''] ?? '기본형'; }

/** 딜러사 바이트 기준으로 자르기 (영문·숫자 1, 한글 등 2) — 강조 제목 50 · 헤더 16 */
function lt_bytes_len($s) { $n = 0; foreach (preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) as $c) $n += strlen($c) === 1 ? 1 : 2; return $n; }
function lt_bytes_cut($s, $max)
{
    $s = (string)$s; if (lt_bytes_len($s) <= $max) return $s;
    $o = ''; $n = 0;
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $c) { $w = strlen($c) === 1 ? 1 : 2; if ($n + $w > $max - 2) break; $o .= $c; $n += $w; }
    return rtrim($o).'…';
}

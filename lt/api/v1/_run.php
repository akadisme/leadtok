<?php
// 리드톡 외부 API v1 — 각 폴더의 index.php 가 LT_API_ROUTE 를 정하고 이 파일을 불러요 (주소 다시쓰기 설정 없이 동작)
include_once(dirname(__DIR__, 2).'/_common.php');
$route = defined('LT_API_ROUTE') ? LT_API_ROUTE : '';
header('Access-Control-Allow-Origin: *');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { header('Access-Control-Allow-Headers: Authorization, Content-Type'); header('Access-Control-Allow-Methods: GET, POST'); exit; }
$MB = lt_api_auth(); $M = lt_esc($MB);
$q = function ($k, $d = '') { return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $d; };
$lim = function () use ($q) { return max(1, min(500, (int)$q('limit', 20))); };

switch ($route) {
case 'messages/send':
    lt_api_method('POST');
    $b = lt_api_body();
    $list = $b['messages'] ?? (isset($b['message']) ? [$b['message']] : []);
    if (!is_array($list) || !$list) lt_api_err('ValidationError', 'messages 배열에 보낼 메시지를 넣어 주세요.');
    if (count($list) > 10000) lt_api_err('ValidationError', '한 번에 10,000건까지 보낼 수 있어요.');
    $chs = lt_channels_for($MB); $tpls = lt_tpls_for($MB, true); $def = lt_default_channel();
    $sched = null;
    if (!empty($b['scheduledDate'])) {
        $ts = strtotime((string)$b['scheduledDate']);
        if (!$ts || $ts < time() + 60 || $ts > time() + 30 * 86400) lt_api_err('ValidationError', 'scheduledDate 는 1분 뒤부터 30일 안이어야 해요.');
        $sched = date('Y-m-d H:i:00', $ts);
    }
    $items = []; $errs = [];
    foreach ($list as $i => $m) {
        $tid = (string)($m['templateId'] ?? '');
        $t = $tpls[(int)$tid] ?? null;
        if (!$t) foreach ($tpls as $x) if ($x['code'] === $tid) $t = $x;
        if (!$t) { $errs[] = ['index' => $i, 'errorMessage' => '승인된 템플릿이 아니에요 ('.$tid.')']; continue; }
        $sk = (string)($m['channelId'] ?? '');
        if ($sk === '') $sk = $t['mb_id'] === '' ? ($def['sender_key'] ?? '') : $t['sender_key'];
        if (!isset($chs[$sk]) || !lt_tpl_usable($t, $chs[$sk], $MB)) { $errs[] = ['index' => $i, 'errorMessage' => '이 채널에서 쓸 수 없는 템플릿이에요']; continue; }
        if (lt_phone((string)($m['to'] ?? '')) === '') { $errs[] = ['index' => $i, 'errorMessage' => '받는 번호(to)가 올바르지 않아요']; continue; }
        $vars = [];
        foreach ((array)($m['variables'] ?? []) as $k => $v) $vars[preg_replace('/^#\{(.*)\}$/u', '$1', (string)$k)] = (string)$v;
        $items[] = ['tpl' => $t, 'sender_key' => $sk, 'phone' => $m['to'], 'who' => mb_substr((string)($m['name'] ?? ''), 0, 60), 'vars' => $vars];
    }
    if (!$items) lt_api_out(['errorCode' => 'ValidationError', 'errorMessage' => '보낼 수 있는 메시지가 없어요.', 'failedList' => $errs], 400);
    $price = lt_wallet_exempt($MB) ? 0 : lt_msg_price();
    if (!$sched && $price && lt_wallet_balance($MB) < $price * count($items)) lt_api_err('NotEnoughBalance', '충전금이 모자라요. 필요 '.($price * count($items)).'원 · 잔액 '.lt_wallet_balance($MB).'원', 402);
    $t0 = $items[0]['tpl'];
    $gid = lt_msg_group_new($MB, 'api', mb_substr((string)($b['title'] ?? ''), 0, 100) ?: 'API · '.count($items).'건',
                            ['channel_name' => lt_channel_label($chs[$items[0]['sender_key']]), 'tpl_name' => $t0['name'], 'status' => $sched ? 'sched' : 'wait', 'sched_at' => $sched]);
    lt_msg_group_log($gid, 'API 접수 '.count($items).'건'.($sched ? ' · '.$sched.' 예약' : '').' (IP '.($_SERVER['REMOTE_ADDR'] ?? '').')');
    $r = lt_msg_send($MB, $gid, $items, !$sched);
    $g = sql_fetch("select * from lt_msg_group where gid='".lt_esc($gid)."'");
    lt_api_out(['groupInfo' => lt_api_group_out($g), 'failedList' => $errs]);

case 'messages/groups':
    lt_api_method('GET');
    if ($q('groupId') !== '') {
        $g = sql_fetch("select * from lt_msg_group where gid='".lt_esc($q('groupId'))."' and mb_id='{$M}'");
        if (!$g) lt_api_err('NotFound', '그룹을 찾지 못했어요.', 404);
        lt_api_out(lt_api_group_out($g));
    }
    $w = "mb_id='{$M}'";
    if ($q('startDate') !== '' && strtotime($q('startDate'))) $w .= " and created_at>='".date('Y-m-d H:i:s', strtotime($q('startDate')))."'";
    if ($q('endDate') !== '' && strtotime($q('endDate'))) $w .= " and created_at<'".date('Y-m-d H:i:s', strtotime($q('endDate')))."'";
    if ($q('startKey') !== '') $w .= " and id < ".(int)$q('startKey');
    $r = sql_query("select * from lt_msg_group where {$w} order by id desc limit ".$lim());
    $out = []; $last = 0; while ($g = sql_fetch_array($r)) { $out[] = lt_api_group_out($g); $last = (int)$g['id']; }
    lt_api_out(['groupList' => $out, 'nextKey' => count($out) === $lim() ? (string)$last : null]);

case 'messages/list':
    lt_api_method('GET');
    $w = "mb_id='{$M}'";
    if ($q('groupId') !== '') $w .= " and gid='".lt_esc($q('groupId'))."'";
    if ($q('messageId') !== '') $w .= " and cust_sn='".lt_esc($q('messageId'))."'";
    if ($q('to') !== '') $w .= " and phone='".lt_esc(lt_phone($q('to')))."'";
    $smap = ['SUCCESS' => 'ok', 'FAILED' => 'fail', 'PENDING' => 'sent', 'SCHEDULED' => 'wait'];
    if (isset($smap[$q('status')])) $w .= " and status='".$smap[$q('status')]."'";
    if ($q('startKey') !== '') $w .= " and id < ".(int)$q('startKey');
    $r = sql_query("select * from lt_msg where {$w} order by id desc limit ".$lim());
    $out = []; $last = 0; while ($m = sql_fetch_array($r)) { $out[] = lt_api_msg_out($m); $last = (int)$m['id']; }
    lt_api_out(['messageList' => $out, 'nextKey' => count($out) === $lim() ? (string)$last : null]);

case 'messages/cancel':
    lt_api_method('POST');
    $b = lt_api_body();
    $g = sql_fetch("select * from lt_msg_group where gid='".lt_esc((string)($b['groupId'] ?? ''))."' and mb_id='{$M}'");
    if (!$g) lt_api_err('NotFound', '그룹을 찾지 못했어요.', 404);
    if ($g['status'] !== 'sched') lt_api_err('InvalidStatus', '예약 대기 중인 그룹만 취소할 수 있어요.', 409);
    sql_query("update lt_msg set status='fail', alt_msg='예약 취소', done_at='".lt_now()."' where gid='".lt_esc($g['gid'])."' and status='wait'");
    sql_query("update lt_msg_group set status='cancel' where id='".(int)$g['id']."'");
    lt_msg_group_log($g['gid'], 'API 예약 취소');
    lt_api_out(lt_api_group_out(sql_fetch("select * from lt_msg_group where id='".(int)$g['id']."'")));

case 'cash/balance':
    lt_api_method('GET');
    lt_api_out(['balance' => lt_wallet_balance($MB), 'price' => ['ATA' => lt_msg_price()], 'currency' => 'KRW']);

case 'templates':
    if (lt_api_method(['GET', 'POST']) === 'GET') {
        $out = [];
        foreach (lt_tpls_for($MB) as $t) {
            if ($t['hidden']) continue;
            $o = lt_api_tpl_out($t);
            if ($q('status') !== '' && $o['status'] !== strtoupper($q('status'))) continue;
            $out[] = $o;
        }
        lt_api_out(['templateList' => $out]);
    }
    $b = lt_api_body();
    $chs = lt_channels_for($MB); $sk = (string)($b['channelId'] ?? '');
    if (!isset($chs[$sk]) || !empty($chs[$sk]['is_default'])) lt_api_err('ValidationError', 'channelId 에 내 채널을 넣어 주세요. (리드톡 기본 채널은 공용 템플릿만 써요)');
    $_POST = ['name' => (string)($b['name'] ?? ''), 'content' => (string)($b['content'] ?? ''), 'categoryCode' => (string)($b['categoryCode'] ?? ''), 'extra' => (string)($b['extra'] ?? ''),
              'emph' => !empty($b['emphasizeTitle']) ? 'TEXT' : 'NONE', 'emTitle' => (string)($b['emphasizeTitle'] ?? ''), 'emSub' => (string)($b['emphasizeSubtitle'] ?? ''),
              'btn_type' => [], 'btn_name' => [], 'btn_mo' => [], 'btn_pc' => []];
    foreach ((array)($b['buttons'] ?? []) as $bt) {
        $_POST['btn_type'][] = (string)($bt['buttonType'] ?? ($bt['linkType'] ?? 'WL')); $_POST['btn_name'][] = (string)($bt['buttonName'] ?? ($bt['name'] ?? ''));
        $_POST['btn_mo'][] = (string)($bt['linkMo'] ?? ''); $_POST['btn_pc'][] = (string)($bt['linkPc'] ?? '');
    }
    $r = lt_tpl_save($MB, $sk, 'S', 0, !empty($b['inspect']));
    if (!$r['ok']) lt_api_err('TemplateError', $r['msg']);
    lt_api_out(lt_api_tpl_out(lt_tpl_row($r['id'])));

case 'templates/inspect':
    lt_api_method('POST');
    $b = lt_api_body();
    $act = ['inspect' => 'inspect', 'cancel' => 'cancel', 'unapprove' => 'unapprove', 'wake' => 'wake', 'sync' => 'sync'][(string)($b['action'] ?? 'inspect')] ?? '';
    if ($act === '') lt_api_err('ValidationError', 'action 은 inspect · cancel · unapprove · wake · sync 중 하나예요.');
    $r = lt_tpl_action($MB, (int)($b['templateId'] ?? 0), $act);
    if (!$r['ok']) lt_api_err('TemplateError', $r['msg']);
    lt_api_out(lt_api_tpl_out(lt_tpl_row((int)$b['templateId'])));

case 'templates/categories':
    lt_api_method('GET');
    lt_api_out(['categoryList' => lt_wt_tpl_categories()]);

case 'channels':
    if (lt_api_method(['GET', 'POST']) === 'GET') {
        $out = [];
        foreach (lt_channels_for($MB) as $c) $out[] = ['channelId' => $c['sender_key'], 'searchId' => $c['yellow_id'], 'name' => $c['name'], 'isDefault' => !empty($c['is_default']), 'sharedTemplates' => (bool)$c['in_group'], 'status' => $c['status'] === 'A' ? 'ACTIVE' : 'BLOCKED'];
        lt_api_out(['channelList' => $out]);
    }
    $b = lt_api_body();
    $yid = trim((string)($b['searchId'] ?? '')); if ($yid !== '' && $yid[0] !== '@') $yid = '@'.$yid;
    $ph = preg_replace('/[^0-9]/', '', (string)($b['phoneNumber'] ?? ''));
    $r = lt_wt_sender_create(trim((string)($b['token'] ?? '')), $ph, $yid, trim((string)($b['categoryCode'] ?? '')));
    if (!$r['ok'] || empty($r['data']['senderKey'])) lt_api_err('ChannelError', '채널 연결 실패: '.($r['msg'] ?: '발신프로필키 없음'));
    $d = $r['data'];
    sql_query("insert into lt_channel set mb_id='{$M}', sender_key='".lt_esc($d['senderKey'])."', yellow_id='".lt_esc($yid)."', name='".lt_esc($d['name'] ?? '')."', phone='".lt_esc($ph)."', category='".lt_esc((string)($b['categoryCode'] ?? ''))."', status='A', created_at='".lt_now()."'
               on duplicate key update mb_id=values(mb_id), name=values(name), status='A'");
    $g = lt_wt_group_add($d['senderKey']);
    if ($g['ok']) sql_query("update lt_channel set in_group=1 where sender_key='".lt_esc($d['senderKey'])."'");
    lt_api_out(['channelId' => $d['senderKey'], 'searchId' => $yid, 'name' => $d['name'] ?? '', 'sharedTemplates' => $g['ok']]);

case 'channels/token':
    lt_api_method('POST');
    $b = lt_api_body();
    $yid = trim((string)($b['searchId'] ?? '')); if ($yid !== '' && $yid[0] !== '@') $yid = '@'.$yid;
    $r = lt_wt_sender_token($yid, preg_replace('/[^0-9]/', '', (string)($b['phoneNumber'] ?? '')));
    if (!$r['ok']) lt_api_err('ChannelError', '인증번호 요청 실패: '.$r['msg']);
    lt_api_out(['success' => true, 'message' => '채널 관리자 카카오톡으로 인증번호를 보냈어요.']);

case 'channels/categories':
    lt_api_method('GET');
    lt_api_out(['categoryList' => lt_wt_sender_categories()]);
}
lt_api_err('NotFound', '없는 주소예요.', 404);

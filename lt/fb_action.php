<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
lt_check_token();
$mb = lt_esc($member['mb_id']);
$act = lt_in('act');

if ($act === 'import') { // 폼의 지난 리드 가져오기 (알림톡은 안 보냄)
    $src = sql_fetch("select * from lt_source where id='".(int)lt_in('sid')."' and mb_id='{$mb}' and type='meta'");
    if (!$src) lt_go(LT_URL.'/forms.php', '폼을 찾을 수 없어요.', 'err');
    $pg = sql_fetch("select * from lt_fb_page where mb_id='{$mb}' and page_id='".lt_esc($src['page_id'])."' and active=1");
    if (!$pg) lt_go(LT_URL.'/forms.php', '페이지 연결이 끊겨 있어요.', 'err');
    $r = meta_form_leads($src['form_id'], lt_dec($pg['page_token']));
    lt_fb_page_track($pg, $r);
    if (!$r['ok'] && !$r['leads'] && meta_is_token_error($r)) lt_go(LT_URL.'/connect.php', '메타 연결이 끊겨서 리드를 가져올 수 없어요. [페이스북으로 연결하기]를 다시 눌러 주세요.', 'err');
    $qs = (array)json_decode($src['questions'], true);
    $n = 0;
    foreach ($r['leads'] as $L) {
        $t = !empty($L['created_time']) ? date('Y-m-d H:i:s', strtotime($L['created_time'])) : null;
        if (lt_lead_save($src, $L['id'], meta_answers($L['field_data'] ?? [], $qs), $t, 'import',
            ['campaign' => $L['campaign_name'] ?? '', 'adset' => $L['adset_name'] ?? '', 'platform' => $L['platform'] ?? ''])) $n++;
    }
    lt_go(LT_URL.'/leads.php?sid='.(int)$src['id'], '지난 리드 '.$n.'건을 가져왔어요. (알림톡은 보내지 않았어요)'.(!$r['ok'] ? "\n일부 실패: ".$r['msg'] : ''), $r['ok'] ? 'ok' : 'err');
}

if ($act === 'sync_all') { // 폼·발송 설정에서 연결된 모든 페이지의 양식 불러오기
    $ps = sql_query("select * from lt_fb_page where mb_id='{$mb}' and active=1");
    $cnt = 0; $new = 0; $err = [];
    while ($p = sql_fetch_array($ps)) {
        $r = lt_fb_sync_forms($p, true);
        if ($r['ok']) { $cnt++; $new += $r['new']; } else $err[] = $p['page_name'].': '.$r['msg'];
    }
    if (!$cnt && !$err) lt_go(LT_URL.'/connect.php', '먼저 메타 연결에서 [페이스북으로 연결하기]를 눌러 페이지를 연결해 주세요.', 'err');
    if ($err && !$cnt) lt_go(LT_URL.'/connect.php', "양식을 불러오지 못했어요.\n".implode("\n", $err)."\n[페이스북으로 연결하기]를 다시 눌러 주세요.", 'err');
    lt_go(LT_URL.'/forms.php?type=meta', $new ? '새 양식 '.$new.'개를 불러왔어요. 맨 위에 있어요. [설정]에서 템플릿과 받는 사람을 정한 뒤 켜 주세요.' : '메타 양식을 다시 확인했어요. 새로 생긴 양식은 없어요.'.($err ? "\n일부 실패: ".implode(', ', $err) : ''), $err ? 'err' : 'ok');
}

$pg = sql_fetch("select * from lt_fb_page where id='".(int)lt_in('pid')."' and mb_id='{$mb}'");
if (!$pg) lt_go(LT_URL.'/connect.php', '페이지를 찾을 수 없어요.', 'err');
$token = lt_dec($pg['page_token']);

if ($act === 'sync') {
    $r = lt_fb_sync_forms($pg, true);
    if (!$r['ok']) lt_go(LT_URL.'/connect.php', '양식을 불러오지 못했어요: '.$r['msg']."\n권한이 바뀌었다면 [페이스북으로 연결하기]를 다시 눌러 주세요.", 'err');
    lt_go(LT_URL.'/connect.php', $pg['page_name'].' 리드폼 '.$r['count'].'개를 새로 불러왔어요.'.($r['new'] ? ' (새 양식 '.$r['new'].'개)' : ''));
}

if ($act === 'off') {
    meta_unsubscribe_page($pg['page_id'], $token);
    sql_query("update lt_fb_page set active=0, subscribed=0 where id='".(int)$pg['id']."'");
    sql_query("update lt_source set active=0 where mb_id='{$mb}' and type='meta' and page_id='".lt_esc($pg['page_id'])."'");
    lt_go(LT_URL.'/connect.php', '연결을 끊었어요. 받은 리드는 그대로 남아 있어요.');
}
lt_go(LT_URL.'/connect.php');

<?php
// 메타 리드 5분마다 직접 확인 (웹훅이 빠뜨린 리드 대비 · 연결 끊김 감지)
// 실행: php /var/www/leadtok/lt/cron/meta_poll.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
include_once(dirname(__DIR__).'/_common.php');

$lockf = fopen(sys_get_temp_dir().'/leadtok_meta_poll.lock', 'c');
if (!flock($lockf, LOCK_EX | LOCK_NB)) exit;

// 지난 확인 10분 전부터 (처음엔 1시간 전부터, 아무리 길어도 24시간 안)
$last = (int)lt_setting('meta_poll_last');
$since = $last ? $last - 600 : time() - 3600;
$since = max($since, time() - 86400);
$start = time();

$pages = sql_query("select p.* from lt_fb_page p join lt_member m on m.mb_id = p.mb_id
                    where p.active = 1 and exists (select 1 from lt_source s where s.mb_id = p.mb_id and s.page_id = p.page_id and s.type = 'meta' and s.active = 1)");
$np = 0; $new = 0;
while ($pg = sql_fetch_array($pages)) {
    $np++;
    $token = lt_dec($pg['page_token']);
    $srcs = sql_query("select * from lt_source where mb_id = '".lt_esc($pg['mb_id'])."' and page_id = '".lt_esc($pg['page_id'])."' and type = 'meta' and active = 1");
    while ($src = sql_fetch_array($srcs)) {
        $params = ['fields' => 'id,created_time,form_id,field_data,campaign_name,adset_name', 'limit' => 50, 'access_token' => $token,
                   'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since]])];
        $r = meta_get($src['form_id'].'/leads', $params);
        if (!$r['ok'] && !meta_is_token_error($r)) { // 광고 이름 권한이 없으면 기본 항목만
            $params['fields'] = 'id,created_time,form_id,field_data';
            $r = meta_get($src['form_id'].'/leads', $params);
        }
        lt_fb_page_track($pg, $r);
        if (!$r['ok']) {
            if (meta_is_token_error($r)) break; // 이 페이지는 연결이 끊김 → 다음 페이지로
            sql_query("insert into lt_error set mb_id='".lt_esc($pg['mb_id'])."', kind='meta_poll', message='".lt_esc($src['name'].' : '.$r['msg'])."', created_at='".lt_now()."'");
            continue;
        }
        foreach (($r['json']['data'] ?? []) as $L) {
            if (!empty($L['created_time']) && strtotime($L['created_time']) < time() - 86400) continue;
            if (lt_meta_store_lead($src, $L)) $new++;
        }
    }
}
// 10분마다 연결된 페이지의 양식 목록도 다시 불러오기 (새로 만든 양식 자동 추가)
$fs = 0;
if (time() - (int)lt_setting('meta_forms_sync_last') >= 570) {
    lt_setting_set('meta_forms_sync_last', (string)time());
    $ps = sql_query("select p.* from lt_fb_page p join lt_member m on m.mb_id = p.mb_id where p.active = 1 and p.broken_at is null");
    while ($p = sql_fetch_array($ps)) { $r = lt_fb_sync_forms($p); if ($r['ok']) $fs += $r['new']; }
}

lt_setting_set('meta_poll_last', (string)$start);
echo date('Y-m-d H:i:s')." 페이지 {$np}개 확인 · 놓친 리드 {$new}건 처리 · 새 양식 {$fs}개\n";
flock($lockf, LOCK_UN);

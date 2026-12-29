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
                    where p.active = 1 and p.mb_id <> '".LT_REVIEW_ID."' and exists (select 1 from lt_source s where s.mb_id = p.mb_id and s.page_id = p.page_id and s.type = 'meta' and s.active = 1)");
$np = 0; $new = 0;
while ($pg = sql_fetch_array($pages)) {
    $np++;
    $token = lt_dec($pg['page_token']);
    $srcs = sql_query("select * from lt_source where mb_id = '".lt_esc($pg['mb_id'])."' and page_id = '".lt_esc($pg['page_id'])."' and type = 'meta' and active = 1");
    while ($src = sql_fetch_array($srcs)) {
        $params = ['limit' => 50, 'access_token' => $token,
                   'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since]])];
        foreach (meta_lead_field_sets() as $f) { // 안 되는 항목이 있으면 줄여서 다시
            $params['fields'] = $f;
            $r = meta_get($src['form_id'].'/leads', $params);
            if ($r['ok'] || meta_is_token_error($r)) break;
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
    $ps = sql_query("select p.* from lt_fb_page p join lt_member m on m.mb_id = p.mb_id where p.active = 1 and p.broken_at is null and p.mb_id <> '".LT_REVIEW_ID."'");
    while ($p = sql_fetch_array($ps)) { $r = lt_fb_sync_forms($p); if ($r['ok']) $fs += $r['new']; }
}

// 하루 한 번(오전 10시 이후) 이용 기간 종료 안내 푸시 — 3일 전 · 1일 전 · 끝난 다음 날
if ((int)date('G') >= 10 && lt_setting('plan_push_day') !== date('Y-m-d')) {
    lt_setting_set('plan_push_day', date('Y-m-d'));
    $days = [3 => '3일 뒤', 1 => '내일', -1 => '어제'];
    foreach ($days as $d => $txt) {
        $day = date('Y-m-d', strtotime(($d >= 0 ? '+' : '').$d.' days'));
        // 카드 정기결제가 켜진 회원은 결제일에 자동 결제되니 '끝나요' 안내는 보내지 않아요
        $ms = sql_query("select mb_id, plan from lt_member where expire_date = '{$day}' and plan <> 'none' and mb_id <> '".LT_REVIEW_ID."'"
                        .($d > 0 ? " and not (bill_key <> '' and auto_renew = 1)" : ''));
        while ($m = sql_fetch_array($ms)) {
            if (lt_is_super($m['mb_id'])) continue;
            $name = lt_plan_info($m['plan'])['name'] ?? '이용';
            if ($d > 0) lt_push($m['mb_id'], 'plan_expiring', '⏰ 이용 기간이 '.$txt.' 끝나요', $name.' 기간이 '.$day.'까지예요. 끝나면 알림톡이 멈춰요. 미리 연장해 두세요.', 'plan.php');
            else lt_push($m['mb_id'], 'plan_expiring', '⛔ 이용 기간이 끝났어요', $name.' 기간이 끝나서 알림톡이 멈췄어요. 연장하면 바로 다시 보내요.', 'plan.php');
        }
    }
}

// 하루 한 번(오전 10시 이후) 카드 정기결제 — 결제일이 된 회원을 자동 결제
$bill = ['ok' => 0, 'fail' => 0];
// 알림톡(딜러사) 처리 중 결과 확인 · 예약 발송 · 템플릿 검수 상태
if (lt_setting('wt_on', '0') === '1' || lt_setting('wt_fake', '0') === '1') {
    $mc = lt_msg_cron(); 
    if ($mc['poll'] || $mc['sched']) echo date('H:i')." 알림톡 결과 {$mc['poll']}건 · 예약 {$mc['sched']}묶음\n";
    lt_tpl_sync();
}
if ((int)date('G') >= 10 && lt_setting('bill_run_day') !== date('Y-m-d')) {
    lt_setting_set('bill_run_day', date('Y-m-d'));
    $bill = lt_bill_run();
}

lt_setting_set('meta_poll_last', (string)$start);
echo date('Y-m-d H:i:s')." 페이지 {$np}개 확인 · 놓친 리드 {$new}건 처리 · 새 양식 {$fs}개".($bill['ok'] + $bill['fail'] ? " · 정기결제 {$bill['ok']}건 완료 {$bill['fail']}건 실패" : '')."\n";
flock($lockf, LOCK_UN);

// 놓친 새 기기 로그인 알림
if (function_exists('lt_login_alerts')) lt_login_alerts();

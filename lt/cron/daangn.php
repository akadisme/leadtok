<?php
// 당근 시트 자동 확인 (5분마다 cron 으로 실행)
// 실행: php /var/www/leadtok/lt/cron/daangn.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
include_once(dirname(__DIR__).'/_common.php');

$lockf = fopen(sys_get_temp_dir().'/leadtok_daangn.lock', 'c');
if (!flock($lockf, LOCK_EX | LOCK_NB)) exit; // 이전 실행이 아직 도는 중

$r = sql_query("select s.* from lt_source s join lt_member m on m.mb_id = s.mb_id
                where s.type='daangn' and s.active=1 and m.expire_date >= curdate() and m.plan <> 'none' and m.mb_id <> '".LT_REVIEW_ID."'");
$n = 0; $new = 0;
while ($src = sql_fetch_array($r)) {
    $res = lt_check_daangn_source($src, true);
    $n++; $new += (int)$res['new'];
    if (!$res['ok']) {
        sql_query("insert into lt_error set mb_id='".lt_esc($src['mb_id'])."', kind='daangn', message='".lt_esc($src['name'].' : '.$res['msg'])."', created_at='".lt_now()."'");
    }
}
echo date('Y-m-d H:i:s')." 시트 {$n}개 확인 · 새 리드 {$new}건\n";
flock($lockf, LOCK_UN);

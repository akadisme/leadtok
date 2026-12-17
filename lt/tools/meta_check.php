<?php
/**
 * 메타 리드 연결 점검 (보기만 하고 아무것도 바꾸지 않아요)
 * 코디야 서버에서:  sudo -u www-data php /var/www/leadtok/lt/tools/meta_check.php
 */
if (PHP_SAPI !== 'cli') exit('CLI only');
include_once(dirname(__DIR__).'/_common.php');
$site = $argv[1] ?? 'https://leadtok.kr';
function out($s) { echo $s."\n"; }

out('===== 1) 웹훅 주소 확인 응답 =====');
$tok = (string)lt_setting('meta_verify_token');
$r = lt_http('GET', $site.'/lt/webhook/meta.php?hub.mode=subscribe&hub.challenge=12345&hub.verify_token='.urlencode($tok));
$body = (string)($r['body'] ?? '');
out('HTTP '.$r['code'].' · '.strlen($body).'바이트 · 처음 부분: '.mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($body))), 0, 150));
out(trim($body) === '12345' ? '→ 정상 (12345만 돌려줌)' : '→ ⚠️ 12345만 돌려줘야 하는데 다른 내용이 섞여 있어요');

out('');
out('===== 2) 앱 웹훅 구독 (앱 설정) =====');
$app_id = lt_setting('meta_app_id'); $sec = lt_setting('meta_app_secret');
$s = meta_get($app_id.'/subscriptions', ['access_token' => $app_id.'|'.$sec]);
if (!$s['ok']) out('조회 실패: '.$s['msg']);
foreach (($s['json']['data'] ?? []) as $sub) {
    $f = array_map(function ($x) { return is_array($x) ? ($x['name'] ?? '') : $x; }, $sub['fields'] ?? []);
    out('- '.$sub['object'].' · 활성: '.(!empty($sub['active']) ? '예' : '아니요').' · 주소: '.($sub['callback_url'] ?? '').' · 항목: '.implode(',', $f));
}
if ($s['ok'] && empty($s['json']['data'])) out('⚠️ 앱에 웹훅 구독이 하나도 없어요');

out('');
out('===== 3) 페이지 ↔ 리드톡 앱 연결 =====');
$q = sql_query("select * from lt_fb_page where active=1");
while ($pg = sql_fetch_array($q)) {
    $pt = lt_dec($pg['page_token']);
    $a = meta_get($pg['page_id'].'/subscribed_apps', ['access_token' => $pt]);
    out('['.$pg['page_name'].' '.$pg['page_id'].'] 회원 '.$pg['mb_id']);
    if (!$a['ok']) { out('  조회 실패: '.$a['msg']); continue; }
    $found = false;
    foreach (($a['json']['data'] ?? []) as $app) {
        $mine = ((string)($app['id'] ?? '') === (string)$app_id);
        if ($mine) $found = true;
        out('  - '.($app['name'] ?? '').($mine ? ' ← 리드톡' : '').' · 항목: '.implode(',', (array)($app['subscribed_fields'] ?? [])));
    }
    if (!$found) out('  ⚠️ 이 페이지에 리드톡 앱이 연결(구독)돼 있지 않아요');
}

out('');
out('===== 4) 켜 둔 양식의 최근 리드 (메타에서 직접 조회) =====');
$q = sql_query("select s.*, p.page_token from lt_source s join lt_fb_page p on p.mb_id=s.mb_id and p.page_id=s.page_id where s.type='meta' and s.active=1");
while ($src = sql_fetch_array($q)) {
    $l = meta_get($src['form_id'].'/leads', ['fields' => 'id,created_time', 'limit' => 3, 'access_token' => lt_dec($src['page_token'])]);
    $n = (int)sql_fetch("select count(*) c from lt_lead where source_id='".(int)$src['id']."'")['c'];
    out('['.$src['name'].' '.$src['form_id'].'] 리드톡에 저장된 리드 '.$n.'건');
    if (!$l['ok']) { out('  조회 실패: '.$l['msg']); continue; }
    foreach (($l['json']['data'] ?? []) as $ld) out('  - 메타 리드 '.$ld['id'].' · '.date('m/d H:i', strtotime($ld['created_time'])));
    if (empty($l['json']['data'])) out('  (메타에도 리드 없음)');
}
out('');
out('그래프 버전: '.meta_ver().' · 앱 ID: '.$app_id);

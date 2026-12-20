<?php
// 구글·애플 앱 심사용 계정 (playreview) — 예시 데이터만 들어 있는 일반 회원 · 관리자 화면은 못 들어가요
// 비밀번호는 여기 적지 않아요 (해시만 보관). 비밀번호는 플레이 콘솔 '앱 액세스' 칸에만 적어 두세요.
if (!defined('_GNUBOARD_')) exit;

define('LT_REVIEW_ID', 'playreview');
define('LT_REVIEW_HASH', 'sha256:12000:St8Z2F6hwxrgfsn8kmBAZSX6wqHy6qjL:KK4i0E8NquIVkt4n64bxf2KWabvcLrfl');

function lt_is_review($mb_id) { return (string)$mb_id === LT_REVIEW_ID; }

function lt_review_seed()
{
    global $g5;
    if (lt_setting('review_seed_v1')) return;
    if (!defined('G5_STRING_ENCRYPT_FUNCTION') || G5_STRING_ENCRYPT_FUNCTION !== 'create_hash') { echo "심사용 계정: 비밀번호 방식이 달라서 만들지 않았어요\n"; return; }
    $mb = LT_REVIEW_ID; $now = date('Y-m-d H:i:s');
    if (!sql_fetch("select mb_id from {$g5['member_table']} where mb_id = '{$mb}'")) {
        sql_query("insert into {$g5['member_table']} set mb_id='{$mb}', mb_password='".LT_REVIEW_HASH."', mb_name='김대표', mb_nick='김대표', mb_nick_date='".G5_TIME_YMD."',
            mb_email='playreview@leadtok.kr', mb_level='2', mb_hp='010-0000-0000', mb_datetime='{$now}', mb_ip='127.0.0.1', mb_email_certify='{$now}',
            mb_open='0', mb_open_date='".G5_TIME_YMD."', mb_today_login='{$now}', mb_login_ip='127.0.0.1'");
    }
    lt_member($mb);
    foreach (['lt_lead', 'lt_source', 'lt_fb_page'] as $t) sql_query("delete from {$t} where mb_id='{$mb}'", false);
    sql_query("update lt_member set plan='pro', expire_date='2027-12-31', show_key=0 where mb_id='{$mb}'");

    sql_query("insert into lt_fb_page set mb_id='{$mb}', page_id='100200300', page_name='그린파크 분양센터', page_token='', active=1, subscribed=1, created_at='{$now}'", false);
    $q1 = json_encode([['key'=>'full_name','label'=>'이름','type'=>'FULL_NAME','options'=>[]],['key'=>'phone','label'=>'전화번호','type'=>'PHONE','options'=>[]],
        ['key'=>'q1','label'=>'관심 평형은?','type'=>'CUSTOM','options'=>['a'=>'84㎡ A타입','b'=>'84㎡ B타입','c'=>'101㎡']],
        ['key'=>'q2','label'=>'방문 상담도 원하세요?','type'=>'CUSTOM','options'=>['y'=>'네, 방문할게요','n'=>'자료 먼저 받아 볼게요']]], JSON_UNESCAPED_UNICODE);
    $admins = json_encode([['name'=>'김대표','phone'=>'01000000000']], JSON_UNESCAPED_UNICODE);
    $staff  = json_encode([['name'=>'박팀장','phone'=>'01000000001'],['name'=>'이실장','phone'=>'01000000002'],['name'=>'최대리','phone'=>'01000000003']], JSON_UNESCAPED_UNICODE);
    $vm = json_encode(['고객명'=>['type'=>'name'],'연락처'=>['type'=>'phone'],'접수일시'=>['type'=>'time'],'문의내용'=>['type'=>'all'],'폼이름'=>['type'=>'form']], JSON_UNESCAPED_UNICODE);
    $srcs = [];
    foreach ([['그린파크 시티 분양가표 받기','rv111',1],['그린파크 시티 방문 예약','rv222',1],['리버뷰 타운 관심고객','rv333',0]] as $i => $f) {
        sql_query("insert into lt_source set mb_id='{$mb}', type='meta', page_id='100200300', page_name='그린파크 분양센터', form_id='{$f[1]}', name='".lt_esc($f[0])."',
            form_status='ACTIVE', form_created='".date('Y-m-d H:i:s', strtotime('-'.(3 + $i * 4).' days'))."', questions='".lt_esc($q1)."', active='{$f[2]}',
            template_id='".($f[2] ? 'SAMPLE' : '')."', template_name='".($f[2] ? '상담 문의 알림' : '')."', var_map='".lt_esc($vm)."',
            admins='".lt_esc($admins)."', staff='".lt_esc($f[2] ? $staff : '[]')."', box=2, created_at='{$now}'", false);
        $srcs[] = sql_insert_id();
    }
    sql_query("insert into lt_source set mb_id='{$mb}', type='daangn', name='당근 상담 신청', sheet_id='sample', sheet_tab='상담신청', questions='[]', active=1,
        template_id='SAMPLE', template_name='상담 문의 알림', var_map='".lt_esc($vm)."', admins='".lt_esc($admins)."', staff='".lt_esc($staff)."', created_at='{$now}'", false);
    $dg = sql_insert_id();
    $t = date('Y-m-d H:i:s', strtotime('-5 hours'));
    sql_query("insert into lt_lead set mb_id='{$mb}', source_id='{$dg}', ext_id='rvd1', name='윤가람', phone='01000001234',
        answers='".lt_esc(json_encode([['key'=>'name','label'=>'이름','value'=>'윤가람'],['key'=>'phone','label'=>'연락처','value'=>'01000001234'],['key'=>'q','label'=>'문의 내용','value'=>'모델하우스 위치가 궁금해요']], JSON_UNESCAPED_UNICODE))."',
        lead_time='{$t}', received_at='{$t}', send_status='sent', assigned='박팀장', sent_at='{$t}'", false);
    $people = [['김하늘','01000001111','fb','84㎡ A타입','네, 방문할게요',0,'박팀장'],['이바다','01000002222','ig','84㎡ B타입','자료 먼저 받아 볼게요',0,'이실장'],
        ['박서준','01000003333','ig','101㎡','네, 방문할게요',1,'최대리'],['정유나','01000004444','fb','84㎡ A타입','자료 먼저 받아 볼게요',0,'박팀장'],
        ['최민호','01000005555','ig','84㎡ B타입','네, 방문할게요',1,'이실장'],['한지우','01000006666','fb','101㎡','자료 먼저 받아 볼게요',0,'최대리']];
    foreach (array_reverse($people, true) as $i => $p) {
        $ans = [['key'=>'full_name','label'=>'이름','value'=>$p[0],'type'=>'FULL_NAME'],['key'=>'phone','label'=>'전화번호','value'=>$p[1],'type'=>'PHONE'],
            ['key'=>'q1','label'=>'관심 평형은?','value'=>$p[3]],['key'=>'q2','label'=>'방문 상담도 원하세요?','value'=>$p[4]]];
        $t = date('Y-m-d H:i:s', strtotime('-'.($i * 37 + 3).' minutes'));
        sql_query("insert into lt_lead set mb_id='{$mb}', source_id='{$srcs[$p[5]]}', ext_id='rv{$i}', name='{$p[0]}', phone='{$p[1]}',
            answers='".lt_esc(json_encode($ans, JSON_UNESCAPED_UNICODE))."', lead_time='{$t}', received_at='{$t}', send_status='sent', assigned='{$p[6]}',
            campaign_name='그린파크 분양', adset_name='수도권 30~50대', platform='{$p[2]}', sent_at='{$t}'", false);
    }
    lt_setting_set('review_seed_v1', $now);
    echo "심사용 계정(playreview)을 예시 데이터로 만들었어요\n";
}

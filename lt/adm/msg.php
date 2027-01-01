<?php
// 관리자 · 알림톡·충전 — 딜러사(엠앤와이즈) 설정 · 리드톡 기본 채널 · 공용 템플릿 · 충전 내역 · 세금계산서/환불 신청 · 충전금 조정
include_once(dirname(__DIR__).'/_common.php');
lt_require_admin();
$tab = lt_in('tab', 'conf');
$self = LT_URL.'/adm/msg.php';
$super = $member['mb_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');
    $go = function ($t, $msg, $type = 'ok', $extra = '') use ($self) { lt_go($self.'?tab='.$t.$extra, $msg, $type); };
    if ($act === 'conf' || $act === 'test_conn') { // [연결 확인]도 먼저 화면 값을 저장해요 (켜기 스위치가 다시 꺼지지 않게)
        foreach (['wt_id', 'wt_gubun', 'wt_group', 'wt_ip'] as $k) lt_setting_set($k, trim((string)lt_in($k)));
        if (trim((string)lt_in('wt_key')) !== '') lt_setting_set('wt_key', lt_enc(trim((string)lt_in('wt_key'))));
        lt_setting_set('wt_on', lt_in('wt_on') ? '1' : '0');
        lt_setting_set('wt_fake', lt_in('wt_fake') ? '1' : '0');
        lt_setting_set('msg_price', (string)max(1, (int)lt_in('msg_price')));
        lt_setting_set('wt_default_uuid', trim((string)lt_in('def_uuid')));
        $dsk = trim((string)lt_in('def_sk'));
        if ($dsk !== '' && $dsk !== lt_setting('wt_default_sk', '')) lt_def_channel_set($dsk, trim((string)lt_in('def_yid')), trim((string)lt_in('def_name')) ?: '리드톡');
        if ($dsk !== '' && lt_wt_conf()['group'] !== '' && ($dc = lt_default_channel()) && empty($dc['in_group'])) lt_def_channel_set($dsk, $dc['yellow_id'], $dc['name']); // 그룹키를 새로 넣으면 기본 채널도 그룹에
        if ($dsk !== '' && trim((string)lt_in('def_yid')) !== '') { lt_setting_set('wt_default_yid', trim((string)lt_in('def_yid'))); sql_query("update lt_channel set yellow_id='".lt_esc(trim((string)lt_in('def_yid')))."' where sender_key='".lt_esc($dsk)."'"); }
        $mv = lt_in('super_via') ? 'wiset' : 'solapi';
        sql_query("update lt_member set msg_via='{$mv}' where mb_id='".lt_esc($super)."'");
        if ($act === 'conf') $go('conf', '알림톡 설정을 저장했어요.');
    }
    if ($act === 'plans') {
        lt_setting_set('np_free', (string)max(1, (int)lt_in('np_free')));
        $tiers = [];
        foreach ((array)($_POST['tier_leads'] ?? []) as $i => $tl) {
            $tl = (int)$tl; $tp = (int)(($_POST['tier_price'] ?? [])[$i] ?? 0);
            if ($tp <= 0) continue;
            $tiers[] = [$tl, $tp];
        }
        usort($tiers, function ($a, $b) { return ($a[0] ?: PHP_INT_MAX) <=> ($b[0] ?: PHP_INT_MAX); });
        if ($tiers) lt_setting_set('np_tiers', json_encode($tiers));
        lt_setting_set('notice_tpl', (string)(int)lt_in('notice_tpl'));
        lt_setting_set('console_notice', trim((string)lt_in('console_notice')));
        lt_setting_set('otp_tpl', (string)(int)lt_in('otp_tpl'));
        $on = lt_in('new_plans') ? '1' : '0'; $was = lt_new_plans();
        lt_setting_set('new_plans', $on);
        $n = ($on === '1' && !$was) ? lt_new_plans_migrate() : 0;
        $go('conf', $on === '1' ? '새 요금제를 켰어요.'.($n ? ' 기존 회원 '.$n.'명을 새 요금제로 옮겼어요.' : '') : '새 요금제 설정을 저장했어요. (꺼짐)');
    }
    if ($act === 'test_conn') {
        $r = lt_wt_admin('GET', 'v1', 'template/category/all');
        $n = $r['ok'] && is_array($r['data']) ? count($r['data']) : 0;
        if ($n) { lt_setting_set('wt_tpl_cats', json_encode($r['data'], JSON_UNESCAPED_UNICODE)); lt_setting_set('wt_tpl_cats_at', (string)time()); }
        lt_setting_set('wt_conn', json_encode(['ok' => $n > 0, 't' => date('Y-m-d H:i'), 'msg' => $n ? '' : (string)($r['msg'] ?? '')], JSON_UNESCAPED_UNICODE)); // 마지막 연결 확인 결과
        $go('conf', $n ? '딜러사 연결 성공! 템플릿 카테고리 '.$n.'개를 받았어요.' : '연결 실패: '.($r['msg'] ?? '').' — custGubun 값과, 딜러사에 이 서버 IP를 등록했는지 확인해 주세요.', $n ? 'ok' : 'err');
    }
    if ($act === 'def_token') {
        $yid = trim(lt_in('yellowId')); if ($yid !== '' && $yid[0] !== '@') $yid = '@'.$yid;
        $ph = preg_replace('/[^0-9]/', '', lt_in('phone'));
        $r = lt_wt_sender_token($yid, $ph);
        if (!$r['ok']) $go('conf', '인증번호 요청 실패: '.$r['msg'], 'err');
        set_session('lt_wt_def', json_encode(['y' => $yid, 'p' => $ph]));
        $go('conf', '채널 관리자 카카오톡으로 인증번호를 보냈어요.');
    }
    if ($act === 'def_create') {
        $q = json_decode((string)get_session('lt_wt_def'), true);
        if (!$q) $go('conf', '인증번호부터 요청해 주세요.', 'err');
        $r = lt_wt_sender_create(trim(lt_in('token')), $q['p'], $q['y'], trim(lt_in('categoryCode')));
        if (!$r['ok'] || empty($r['data']['senderKey'])) $go('conf', '등록 실패: '.($r['msg'] ?: '발신프로필키 없음'), 'err');
        lt_def_channel_set($r['data']['senderKey'], $q['y'], $r['data']['name'] ?? '리드톡');
        set_session('lt_wt_def', '');
        $go('conf', '리드톡 기본 채널을 등록하고 그룹에 넣었어요.');
    }
    if ($act === 'def_manual') { // 딜러사에서 받은 발신프로필키를 직접 넣기
        $sk = trim(lt_in('sk'));
        if ($sk === '') { lt_setting_set('wt_default_sk', ''); $go('conf', '기본 채널을 비웠어요.'); }
        lt_def_channel_set($sk, trim(lt_in('yid')), trim(lt_in('name')) ?: '리드톡');
        $go('conf', '기본 채널을 저장했어요.');
    }
    if ($act === 'tpl_save' || $act === 'tpl_save_inspect') {
        $grp = lt_wt_conf()['group']; $dsk = (string)lt_setting('wt_default_sk', '');
        if ($grp === '' && $dsk === '' && !lt_in('tpl_id')) $go('tpl', '먼저 [딜러사·기본 채널]에 발신 프로필키를 넣어 주세요.', 'err');
        // 그룹키가 있으면 그룹 템플릿(모든 회원 채널에서 사용), 없으면 리드톡 기본 채널 템플릿
        $r = lt_tpl_save('', $grp !== '' ? $grp : $dsk, $grp !== '' ? 'G' : 'S', (int)lt_in('tpl_id'), $act === 'tpl_save_inspect');
        $go('tpl', $r['msg'], $r['ok'] ? 'ok' : 'err', $r['ok'] ? '' : '&mode=edit&id='.(int)lt_in('tpl_id'));
    }
    if (strpos($act, 'tpl_') === 0) { $r = lt_tpl_action('', (int)lt_in('tpl_id'), substr($act, 4)); $go('tpl', $r['msg'], $r['ok'] ? 'ok' : 'err'); }
    if ($act === 'sync_all') { $n = lt_tpl_sync("(insp in ('REQ','REG') or dormant=1) and deleted=0", 200); $go('tpl', '템플릿 '.(int)$n.'개 상태를 새로 받았어요.'); }
    if ($act === 'req_done' || $act === 'req_no') {
        $q = sql_fetch("select * from lt_wallet_req where id='".(int)lt_in('id')."' and status='req'");
        if (!$q) $go('reqs', '신청을 찾지 못했어요.', 'err');
        $memo = trim(lt_in('memo'));
        if ($act === 'req_done' && $q['kind'] === 'refund') {
            $r = lt_wallet_add($q['mb_id'], -(int)$q['amount'], 'payback', 'REQ'.$q['id'], '충전금 환불'.($memo ? ' · '.$memo : ''));
            if (!$r) $go('reqs', '잔액이 모자라 환불 처리를 못 했어요. (회원이 그 사이 사용했어요)', 'err');
        }
        sql_query("update lt_wallet_req set status='".($act === 'req_done' ? 'done' : 'no')."', memo='".lt_esc($memo)."', done_at='".lt_now()."' where id='".(int)$q['id']."'");
        $what = $q['kind'] === 'tax' ? '세금계산서' : '충전금 환불';
        lt_push($q['mb_id'], 'paid', $act === 'req_done' ? '✅ '.$what.' 처리 완료' : '⚠️ '.$what.' 신청 반려', number_format($q['amount']).'원'.($memo ? ' · '.$memo : ''), 'wallet.php?tab='.($q['kind'] === 'tax' ? 'charges' : 'refund'));
        $go('reqs', $what.' 신청을 '.($act === 'req_done' ? '처리 완료' : '반려').'했어요.');
    }
    if ($act === 'adjust') {
        $id = trim(lt_in('mb_id')); $amt = (int)lt_in('amount');
        if (!lt_member($id) || $amt === 0) $go('wallet', '회원 아이디와 금액(+/-)을 확인해 주세요.', 'err');
        $r = lt_wallet_add($id, $amt, 'admin', 'ADM'.date('ymdHis'), '관리자 조정'.(lt_in('memo') ? ' · '.lt_in('memo') : ''));
        $go('wallet', $r ? $id.' 님 충전금을 '.($amt > 0 ? '+' : '').number_format($amt).'원 조정했어요.' : '잔액이 모자라요.', $r ? 'ok' : 'err');
    }
}

/** 기본 채널 저장 + 그룹 넣기 */
function lt_def_channel_set($sk, $yid, $name)
{
    lt_setting_set('wt_default_sk', $sk); lt_setting_set('wt_default_yid', $yid); lt_setting_set('wt_default_name', $name);
    sql_query("insert into lt_channel set mb_id='', sender_key='".lt_esc($sk)."', yellow_id='".lt_esc($yid)."', name='".lt_esc($name)."', status='A', in_group=0, created_at='".lt_now()."'
               on duplicate key update mb_id='', yellow_id=values(yellow_id), name=values(name), status='A'");
    if (lt_wt_conf()['group'] === '') return; // 그룹키를 받으면 그때 그룹에 넣어요
    $g = lt_wt_group_add($sk);
    if ($g['ok'] || strpos((string)$g['msg'], '이미') !== false) sql_query("update lt_channel set in_group=1 where sender_key='".lt_esc($sk)."'");
}

$c = lt_wt_conf();
lt_head('알림톡·충전 관리', 'adm');
$cnt_req = (int)sql_fetch("select count(*) c from lt_wallet_req where status='req'")['c'];
?>
<div class="lt-wrap">
  <h1 class="lt-h1">알림톡·충전 관리</h1>
  <div class="lt-tabs">
    <a href="<?php echo LT_URL; ?>/adm/">← 관리자</a>
    <?php foreach (['conf' => '딜러사·기본 채널', 'tpl' => '공용 템플릿', 'channels' => '회원 채널', 'charges' => '충전 내역', 'reqs' => '신청 처리'.($cnt_req ? ' <span class="lt-badge red">'.$cnt_req.'</span>' : ''), 'wallet' => '회원 잔액'] as $k => $v) echo '<a href="?tab='.$k.'" class="'.($tab === $k ? 'on' : '').'">'.$v.'</a>'; ?>
  </div>

<?php if ($tab === 'conf') { $sv = sql_fetch("select msg_via from lt_member where mb_id='".lt_esc($super)."'")['msg_via'] ?? 'solapi'; $def = lt_default_channel(); $dq = json_decode((string)get_session('lt_wt_def'), true); ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="conf">
    <?php $cn = json_decode((string)lt_setting('wt_conn', ''), true); ?>
    <div class="lt-row" style="justify-content:flex-start;gap:10px;flex-wrap:wrap"><h2 style="margin:0">딜러사(엠앤와이즈) 연결</h2>
      <?php if (!$cn) echo '<span class="lt-badge">아직 [연결 확인] 전</span>';
            elseif ($cn['ok']) echo '<span class="lt-badge green" style="font-size:14px">✅ 연결 완료 · '.lt_h($cn['t']).' 확인</span>';
            else echo '<span class="lt-badge red" style="font-size:14px">⚠️ 연결 안 됨 · '.lt_h($cn['t']).'</span> <span class="lt-muted">'.lt_h($cn['msg']).'</span>'; ?></div>
    <div class="lt-grid c2">
      <label class="lt-toggle"><input type="checkbox" name="wt_on" value="1" <?php echo lt_setting('wt_on') === '1' ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span><b>딜러사 알림톡 켜기</b> · 회원 알림톡·충전금·발송 화면이 열려요</span></label>
      <label class="lt-toggle"><input type="checkbox" name="wt_fake" value="1" <?php echo $c['fake'] ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>테스트 모드 · 실제로 보내지 않고 성공 처리</span></label>
    </div>
    <div class="lt-grid c2">
      <?php $dfc = lt_default_channel(); ?>
      <div><label>발신프로필 UUID</label><input type="text" name="def_uuid" value="<?php echo lt_h(lt_setting('wt_default_uuid', '')); ?>"></div>
      <div><label>발신프로필 <span class="hint">· 예: @readtik</span></label><input type="text" name="def_yid" value="<?php echo lt_h($dfc['yellow_id'] ?? ''); ?>"><input type="hidden" name="def_name" value="<?php echo lt_h($dfc['name'] ?? '리드톡'); ?>"></div>
      <div><label>발신 프로필키</label><input type="text" name="def_sk" value="<?php echo lt_h($dfc['sender_key'] ?? ''); ?>"></div>
      <div><label>알림톡 발송 시 사용되는 고객사ID(토픽)</label><input type="text" name="wt_id" value="<?php echo lt_h($c['id']); ?>"></div>
      <div><label>API 문서 내 고객사 KEY</label><input type="password" name="wt_key" autocomplete="new-password" placeholder="<?php echo $c['key'] !== '' ? '✔ 저장됨 · 바꿀 때만 새로 입력' : '받은 고객사 KEY를 넣어 주세요'; ?>"></div>
      <div><label>템플릿·발신프로필 API 호출 시 사용되는 고객사ID(custGubun)</label><input type="text" name="wt_gubun" value="<?php echo lt_h($c['gubun']); ?>"></div>
      <div><label>발신프로필 그룹키 <span class="hint">· 아직 안 받았으면 비워 두기</span></label><input type="text" name="wt_group" value="<?php echo lt_h($c['group']); ?>"></div>
      <div><label>딜러사 서버 IP</label><input type="text" name="wt_ip" value="<?php echo lt_h($c['ip']); ?>"></div>
      <div><label>회원 단가 (원/통, 부가세 포함)</label><input type="number" name="msg_price" value="<?php echo lt_msg_price(); ?>" min="1"></div>
    </div>
    <label class="lt-toggle" style="margin-top:10px"><input type="checkbox" name="super_via" value="1" <?php echo $sv === 'wiset' ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>최고관리자(나)도 딜러사로 보내기 · 끄면 지금처럼 솔라피로 보내요</span></label>
    <p class="lt-muted"><?php echo !empty($cn['ok']) ? '' : '⚠️ 딜러사에 이 서버 공인 IP를 8443·8445 포트로 등록해야 연결돼요. '; ?>최고관리자는 충전금이 빠지지 않아요. 스위치를 바꾼 뒤에는 [저장]을 눌러 주세요.</p>
    <div class="lt-actions"><button class="lt-btn">저장</button><button class="lt-btn gray" name="act" value="test_conn">연결 확인</button></div>
  </form>

  <div class="lt-card lt-form">
    <h2>리드톡 기본 채널</h2>
    <p class="lt-muted" style="margin-top:-4px">자기 카카오 채널이 없는 회원은 이 채널 이름으로 알림톡이 가요.</p>
    <?php if ($def) { ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:12px 0">
      <div style="border:1px solid var(--line);border-radius:12px;padding:14px"><div class="lt-muted">채널</div><b style="font-size:17px"><?php echo lt_h(($def['name'] ?: '리드톡').($def['yellow_id'] ? ' · '.$def['yellow_id'] : '')); ?></b><div style="margin-top:6px"><span class="lt-badge green">✅ 등록 완료</span></div></div>
      <div style="border:1px solid var(--line);border-radius:12px;padding:14px"><div class="lt-muted">발신프로필 그룹</div>
        <?php if ($def['in_group']) { ?><b style="font-size:17px">✅ 그룹에 들어가 있어요</b><div class="lt-muted" style="margin-top:6px">공용 템플릿을 이 채널과 회원 채널 모두에서 쓸 수 있어요</div>
        <?php } else { ?><b style="font-size:17px;color:#d63c3c">⚠️ 그룹에 안 들어가 있어요</b><div class="lt-muted" style="margin-top:6px">그룹키를 넣고 위 [저장]을 누르면 자동으로 들어가요</div><?php } ?></div>
    </div>
    <?php } else { ?><div class="lt-alert warn" style="margin:12px 0">아직 기본 채널이 없어요. 위 [발신 프로필키] 칸에 넣고 저장하거나, 아래에서 인증번호로 등록해 주세요.</div><?php } ?>
    <details <?php echo !$def || $dq ? 'open' : ''; ?> style="margin-top:6px"><summary><b><?php echo $def ? '다른 채널로 바꾸기' : '인증번호로 등록하기'; ?></b></summary>
    <form method="post" style="margin-top:10px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="def_token">
      <div class="lt-grid c2"><div><label>채널 검색용 아이디</label><input type="text" name="yellowId" value="<?php echo lt_h($dq['y'] ?? ''); ?>" placeholder="@readtik"></div>
        <div><label>채널 관리자 휴대폰</label><input type="text" inputmode="tel" name="phone" value="<?php echo lt_h($dq['p'] ?? ''); ?>"></div></div>
      <div class="lt-actions" style="margin-top:14px"><button class="lt-btn gray">인증번호 받기</button></div></form>
    <?php if ($dq) { ?><form method="post" style="margin-top:12px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="def_create">
      <div class="lt-grid c2"><div><label>인증번호</label><input type="text" name="token"></div>
        <div><label>업종</label><select name="categoryCode"><?php foreach (lt_wt_sender_categories() as $x) echo '<option value="'.lt_h($x['code'] ?? '').'">'.lt_h($x['name'] ?? '').'</option>'; ?></select></div></div>
      <div class="lt-actions" style="margin-top:14px"><button class="lt-btn">기본 채널 등록</button></div></form><?php } ?>
    </details>
  </div>

  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="plans">
    <h2>새 요금제 (월 리드 건수 구간)</h2>
    <label class="lt-toggle"><input type="checkbox" name="new_plans" value="1" <?php echo lt_new_plans() ? 'checked' : ''; ?> onchange="if(this.checked&&!confirm('새 요금제를 켤까요?\n· 무료 체험 회원 → 무료 요금제\n· 유료 회원 → 남은 기간을 새 요금 기준으로 바꿔 바로 적용\n· 이니시스 심사가 끝난 뒤에 켜 주세요')){this.checked=false}"><span class="lt-toggle-ui"></span><span><b>새 요금제 켜기</b><?php echo lt_setting('new_plans_migrated') ? ' · 회원 옮기기 완료 '.substr(lt_setting('new_plans_migrated'), 0, 16) : ''; ?></span></label>
    <p class="lt-muted">모든 요금제가 페이지 무제한 · 모든 기능이고, 한 달에 받는 리드 건수만 달라요. 다 차면 새 리드는 보관만 하고(화면에 안 보임) 알림톡·앱 알림도 멈춰요. 요금제를 올리면 꺼내서 밀린 알림톡까지 보내요.</p>
    <label>무료 월 리드 건수</label><input type="number" name="np_free" value="<?php echo lt_tier_free(); ?>" style="max-width:160px">
    <label style="margin-top:10px">유료 구간 <span class="hint">· 월 리드 건수를 비우면(0) '무제한' · 월 요금을 비우면 그 줄은 빠져요</span></label>
    <?php $tl = lt_tier_list(); for ($i = 0; $i < max(6, count($tl) + 1); $i++) { $r = $tl[$i] ?? [null, null]; ?>
    <div class="lt-row" style="gap:8px;justify-content:flex-start;margin-bottom:6px"><input type="number" name="tier_leads[]" value="<?php echo $r[0] === null ? '' : (int)$r[0]; ?>" placeholder="월 리드 건수" style="max-width:160px"> 건까지 <input type="number" name="tier_price[]" value="<?php echo $r[1] === null ? '' : (int)$r[1]; ?>" placeholder="월 요금" style="max-width:160px"> 원</div>
    <?php } ?>
    <label>회원 안내 알림톡 템플릿 <span class="hint">· 회원 안내 등 · 공용 템플릿 중 #{내용} 변수 하나짜리 · 회원 충전금에서 1통 차감</span></label>
    <select name="notice_tpl"><option value="0">보내지 않음</option><?php $nr = sql_query("select id, name, insp from lt_tpl where mb_id='' and deleted=0 order by id desc"); while ($x = sql_fetch_array($nr)) echo '<option value="'.(int)$x['id'].'" '.((int)lt_setting('notice_tpl') === (int)$x['id'] ? 'selected' : '').'>'.lt_h($x['name'].' · '.lt_wt_insp_label($x['insp'])).'</option>'; ?></select>
    <label>2단계 인증 템플릿 <span class="hint">· 지금 인증번호는 메일로 가요 · 나중에 카카오톡 선택지를 열 때 쓸 공용 템플릿(#{인증번호} 변수 하나짜리)</span></label>
    <select name="otp_tpl"><option value="0">사용 안 함 (회원 2단계 인증 꺼짐)</option><?php $nr = sql_query("select id, name, insp from lt_tpl where mb_id='' and deleted=0 order by id desc"); while ($x = sql_fetch_array($nr)) echo '<option value="'.(int)$x['id'].'" '.((int)lt_setting('otp_tpl') === (int)$x['id'] ? 'selected' : '').'>'.lt_h($x['name'].' · '.lt_wt_insp_label($x['insp'])).'</option>'; ?></select>
    <label>발송 현황 화면 공지 <span class="hint">· 회원 [발송 현황]에 보여요</span></label><textarea name="console_notice" rows="2"><?php echo lt_h(lt_setting('console_notice', '')); ?></textarea>
    <div class="lt-actions"><button class="lt-btn">저장</button></div>
  </form>
<?php } elseif ($tab === 'tpl') {
    if (lt_in('mode') === 'edit') { $t = (int)lt_in('id') ? lt_tpl_row((int)lt_in('id')) : null; if ($t && $t['mb_id'] !== '') $t = null;
        echo '<p class="lt-muted">공용 템플릿은 그룹에 든 모든 채널(리드톡 기본 채널 + 회원 채널)에서 바로 쓸 수 있어요. 리드 알림용이면 #{폼이름} #{이름} #{연락처} 같은 변수를 넣어 주세요.</p>';
        echo lt_tpl_form_html($t, lt_wt_tpl_categories());
    } else { $r = sql_query("select * from lt_tpl where mb_id='' and deleted=0 order by id desc"); ?>
  <div class="lt-row" style="margin-bottom:10px"><form method="post" class="auto"><?php echo lt_token_field(); ?><button class="lt-btn gray" name="act" value="sync_all">검수 상태 새로 받기</button></form><a class="lt-btn" href="?tab=tpl&mode=edit">+ 공용 템플릿</a></div>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>이름</th><th>코드</th><th>상태</th><th>내용</th><th></th></tr>
  <?php $n = 0; while ($t = sql_fetch_array($r)) { $n++; ?>
    <tr><td><b><?php echo lt_h($t['name']); ?></b></td><td class="lt-muted"><?php echo lt_h($t['code']); ?></td><td><?php echo lt_h(lt_wt_insp_label($t['insp'])); ?></td>
      <td style="max-width:360px;white-space:pre-wrap;font-size:13px"><?php echo lt_h(mb_strimwidth($t['content'], 0, 160, '…')); ?></td>
      <td><form method="post" class="auto" style="display:flex;gap:4px;flex-wrap:wrap"><?php echo lt_token_field(); ?><input type="hidden" name="tpl_id" value="<?php echo (int)$t['id']; ?>">
        <?php if (in_array($t['insp'], ['REG', 'REJ'], true)) { ?><a class="lt-btn xs" href="?tab=tpl&mode=edit&id=<?php echo (int)$t['id']; ?>">고치기</a><button class="lt-btn xs" name="act" value="tpl_inspect">검수 신청</button><?php } ?>
        <?php if ($t['insp'] === 'REQ') { ?><button class="lt-btn xs gray" name="act" value="tpl_cancel">검수 취소</button><?php } ?>
        <button class="lt-btn xs gray" name="act" value="tpl_sync">새로고침</button><button class="lt-btn xs gray" name="act" value="<?php echo $t['hidden'] ? 'tpl_show' : 'tpl_hide'; ?>"><?php echo $t['hidden'] ? '보이기' : '숨기기'; ?></button></form></td></tr>
  <?php } if (!$n) echo '<tr><td colspan="5" class="lt-muted">공용 템플릿이 없어요.</td></tr>'; ?></table></div></div>
<?php } } elseif ($tab === 'channels') { $r = sql_query("select * from lt_channel where status<>'D' order by id desc limit 300"); ?>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>회원</th><th>채널</th><th>발신프로필키</th><th>그룹</th><th>상태</th><th>연결일</th></tr>
  <?php while ($x = sql_fetch_array($r)) echo '<tr><td>'.lt_h($x['mb_id'] ?: '(기본)').'</td><td>'.lt_h(lt_channel_label($x)).'</td><td class="lt-muted">'.lt_h(substr($x['sender_key'], 0, 12)).'…</td><td>'.($x['in_group'] ? '✅' : '-').'</td><td>'.lt_h($x['status']).'</td><td>'.substr($x['created_at'], 0, 10).'</td></tr>'; ?>
  </table></div></div>
<?php } elseif ($tab === 'charges') { $r = sql_query("select * from lt_charge where status in ('paid','fail') order by id desc limit 300");
    $sum = sql_fetch("select sum(amount) s, count(*) c from lt_charge where status='paid' and paid_at>='".date('Y-m-01')."'"); ?>
  <p class="lt-desc">이번 달 충전 <?php echo number_format((int)$sum['c']); ?>건 · <?php echo number_format((int)$sum['s']); ?>원</p>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>일시</th><th>회원</th><th>금액</th><th>구분</th><th>카드</th><th>상태</th><th>세금계산서</th></tr>
  <?php while ($x = sql_fetch_array($r)) echo '<tr><td>'.substr($x['paid_at'] ?: $x['created_at'], 0, 16).'</td><td>'.lt_h($x['mb_id']).'</td><td>'.number_format($x['amount']).'</td><td>'.($x['kind'] === 'auto' ? '자동' : '충전').'</td><td>'.lt_h($x['card']).'</td><td>'.($x['status'] === 'paid' ? '완료' : '실패 · '.lt_h($x['msg'])).'</td><td>'.($x['tax'] ? '신청' : '').'</td></tr>'; ?>
  </table></div></div>
<?php } elseif ($tab === 'reqs') { $st = lt_in('st', 'req'); $r = sql_query("select * from lt_wallet_req where status='".lt_esc($st)."' order by id desc limit 200"); ?>
  <div class="lt-tabs"><?php foreach (['req' => '처리 대기', 'done' => '완료', 'no' => '반려'] as $k => $v) echo '<a href="?tab=reqs&st='.$k.'" class="'.($st === $k ? 'on' : '').'">'.$v.'</a>'; ?></div>
  <?php $n = 0; while ($q = sql_fetch_array($r)) { $n++; $d = (array)json_decode((string)$q['data'], true); ?>
  <div class="lt-card"><div class="lt-row" style="align-items:flex-start"><div>
    <span class="lt-badge <?php echo $q['kind'] === 'tax' ? '' : 'orange'; ?>"><?php echo $q['kind'] === 'tax' ? '🧾 세금계산서' : '💸 환불'; ?></span>
    <b><?php echo lt_h($q['mb_id']); ?></b> · <b><?php echo number_format($q['amount']); ?>원</b> · <span class="lt-muted"><?php echo substr($q['created_at'], 0, 16); ?><?php echo $q['ref'] ? ' · '.lt_h($q['ref']) : ''; ?></span>
    <div class="lt-muted" style="margin-top:6px"><?php if ($q['kind'] === 'tax') echo '사업자번호 '.lt_h($d['no'] ?? '').' · '.lt_h($d['name'] ?? '').' · 대표 '.lt_h($d['ceo'] ?? '').' · '.lt_h($d['email'] ?? '').'<br>'.lt_h($d['addr'] ?? '').'<br>공급가액 '.number_format(round($q['amount'] / 1.1)).'원 + 부가세 '.number_format($q['amount'] - round($q['amount'] / 1.1)).'원 → 홈택스에서 발행 후 [완료]';
      else echo lt_h(($d['bank'] ?? '').' '.($d['account'] ?? '').' · 예금주 '.($d['holder'] ?? '')).($d['reason'] ?? '' ? '<br>사유: '.lt_h($d['reason']) : '').'<br>지금 잔액 '.number_format(lt_wallet_balance($q['mb_id'])).'원 · 계좌 이체 후 [완료]를 누르면 잔액에서 빠져요'; ?></div>
    <?php if ($q['memo']) echo '<div class="lt-muted">메모: '.lt_h($q['memo']).'</div>'; ?></div>
    <?php if ($q['status'] === 'req') { ?><form method="post" style="min-width:200px"><?php echo lt_token_field(); ?><input type="hidden" name="id" value="<?php echo (int)$q['id']; ?>">
      <input type="text" name="memo" placeholder="메모 (회원에게도 보여요)"><div class="lt-actions"><button class="lt-btn xs" name="act" value="req_done">완료</button><button class="lt-btn xs gray" name="act" value="req_no">반려</button></div></form><?php } ?>
  </div></div>
  <?php } if (!$n) echo '<div class="lt-card lt-muted">신청이 없어요.</div>'; ?>
<?php } elseif ($tab === 'wallet') { $r = sql_query("select * from lt_wallet order by balance desc limit 300"); ?>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="adjust">
    <h2>충전금 조정</h2><div class="lt-grid c2"><div><label>회원 아이디</label><input type="text" name="mb_id"></div><div><label>금액 (빼려면 -)</label><input type="number" name="amount"></div></div>
    <label>메모</label><input type="text" name="memo" placeholder="예: 무통장 입금 확인, 이벤트 지급"><div class="lt-actions"><button class="lt-btn">조정</button></div></form>
  <div class="lt-card"><table class="lt-table"><tr><th>회원</th><th>잔액</th><th>자동충전</th><th>충전용 카드</th></tr>
  <?php while ($x = sql_fetch_array($r)) echo '<tr><td>'.lt_h($x['mb_id']).'</td><td><b>'.number_format($x['balance']).'</b></td><td>'.($x['auto_on'] ? number_format($x['auto_below']).' 미만 → '.number_format($x['auto_amount']) : '-').'</td><td>'.lt_h($x['card_name']).'</td></tr>'; ?></table></div>
<?php } ?>
</div>
<?php lt_tail();

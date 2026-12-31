<?php
// 알림톡 (딜러사 엠앤와이즈) — 카카오 채널 연결 · 템플릿 만들기/검수 · kakao.php 에서 불러요 ($lm, $mb, $tab 준비됨)
if (!defined('_GNUBOARD_')) exit;
$back = function ($t, $extra = '') { return LT_URL.'/kakao.php?tab='.$t.$extra; };
$mbid = $member['mb_id'];
$chs = lt_channels_for($mbid);
$own = array_filter($chs, function ($c) { return empty($c['is_default']); });

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');
    if ($act === 'ch_token') {
        $yid = trim(lt_in('yellowId')); if ($yid !== '' && $yid[0] !== '@') $yid = '@'.$yid;
        $ph = preg_replace('/[^0-9]/', '', lt_in('phone'));
        if ($yid === '@' || strlen($ph) < 10) lt_go($back('ch'), '채널 검색용 아이디와 관리자 휴대폰 번호를 넣어 주세요.', 'err');
        $r = lt_wt_sender_token($yid, $ph);
        if (!$r['ok']) lt_go($back('ch'), '인증번호 요청 실패: '.$r['msg'], 'err');
        set_session('lt_wt_ch', json_encode(['y' => $yid, 'p' => $ph]));
        lt_go($back('ch'), $yid.' 채널 관리자 휴대폰의 카카오톡으로 인증번호를 보냈어요. 아래에 넣어 주세요. (7일 동안 쓸 수 있어요)');
    }
    if ($act === 'ch_create') {
        $req = json_decode((string)get_session('lt_wt_ch'), true);
        if (!$req) lt_go($back('ch'), '인증번호부터 요청해 주세요.', 'err');
        $r = lt_wt_sender_create(trim(lt_in('token')), $req['p'], $req['y'], trim(lt_in('categoryCode')));
        if (!$r['ok'] || empty($r['data']['senderKey'])) lt_go($back('ch'), '채널 연결 실패: '.($r['msg'] ?: '발신프로필키를 받지 못했어요'), 'err');
        $d = $r['data'];
        sql_query("insert into lt_channel set mb_id='".lt_esc($mbid)."', sender_key='".lt_esc($d['senderKey'])."', yellow_id='".lt_esc($req['y'])."',
                   name='".lt_esc($d['name'] ?? '')."', phone='".lt_esc($req['p'])."', category='".lt_esc(lt_in('categoryCode'))."', status='A',
                   info='".lt_esc(json_encode($d, JSON_UNESCAPED_UNICODE))."', created_at='".lt_now()."', checked_at='".lt_now()."'
                   on duplicate key update mb_id=values(mb_id), name=values(name), status='A', info=values(info), checked_at=values(checked_at)");
        // 리드톡 그룹에 넣기 → 공용 템플릿(리드 알림 등)을 검수 없이 바로 씀
        $g = lt_wt_group_add($d['senderKey']);
        if ($g['ok']) sql_query("update lt_channel set in_group=1 where sender_key='".lt_esc($d['senderKey'])."'");
        set_session('lt_wt_ch', '');
        lt_push_admin('adm_deposit', '🔗 카카오 채널 연결', $mbid.' 님 · '.$req['y'], 'adm/msg.php?tab=channels');
        lt_go($back('ch'), ($d['name'] ?? $req['y']).' 채널을 연결했어요!'.($g['ok'] ? ' 리드톡 기본 템플릿도 바로 쓸 수 있어요.' : ' 이제 템플릿을 만들어 검수를 신청해 주세요.'));
    }
    if ($act === 'ch_check') {
        $c = $own[lt_in('sk')] ?? null;
        if (!$c) lt_go($back('ch'), '채널을 찾지 못했어요.', 'err');
        $r = lt_wt_sender_get($c['sender_key']);
        if ($r['ok'] && $r['data']) {
            $d = $r['data']; $bad = !empty($d['block']) || ($d['profileStatus'] ?? 'A') !== 'A';
            sql_query("update lt_channel set name='".lt_esc($d['name'] ?? $c['name'])."', status='".($bad ? 'B' : 'A')."', info='".lt_esc(json_encode($d, JSON_UNESCAPED_UNICODE))."', checked_at='".lt_now()."' where id='".(int)$c['id']."'");
            if (!empty($d['dormant'])) lt_wt_sender_recover($c['sender_key']);
            lt_go($back('ch'), $bad ? '이 채널은 지금 차단·휴면 상태예요. 카카오 비즈니스 파트너센터에서 확인해 주세요.' : '채널 상태가 정상이에요.', $bad ? 'err' : 'ok');
        }
        lt_go($back('ch'), '상태 확인 실패: '.$r['msg'], 'err');
    }
    if ($act === 'ch_del') {
        $c = $own[lt_in('sk')] ?? null;
        if ($c) sql_query("update lt_channel set status='D' where id='".(int)$c['id']."'");
        lt_go($back('ch'), '채널 연결을 리드톡에서 뺐어요. (이 채널로 보내던 양식은 다른 채널로 바꿔 주세요)');
    }
    if ($act === 'tpl_save' || $act === 'tpl_save_inspect') {
        $sk = lt_in('sender_key');
        if (!isset($own[$sk]) && !lt_in('tpl_id')) lt_go($back('tpl', '&mode=edit'), '템플릿을 만들 내 채널을 골라 주세요. (리드톡 기본 채널은 공용 템플릿만 쓸 수 있어요)', 'err');
        $r = lt_tpl_save($mbid, $sk, 'S', (int)lt_in('tpl_id'), $act === 'tpl_save_inspect');
        lt_go($r['ok'] ? $back('tpl') : $back('tpl', '&mode=edit&id='.(int)lt_in('tpl_id')), $r['msg'], $r['ok'] ? 'ok' : 'err');
    }
    if (strpos($act, 'tpl_') === 0) {
        $r = lt_tpl_action($mbid, (int)lt_in('tpl_id'), substr($act, 4));
        lt_go($back('tpl', $act === 'tpl_show' ? '&st=HIDDEN' : ''), $r['msg'], $r['ok'] ? 'ok' : 'err');
    }
}

lt_head('알림톡', 'kakao');
$why = lt_wt_admin_ready();
?>
<div class="lt-wrap">
  <h1 class="lt-h1">알림톡</h1>
  <p class="lt-desc">카카오 채널을 연결하고 알림톡 템플릿을 만들어요. 내 채널이 없어도 <b>리드톡 기본 채널</b>로 바로 보낼 수 있어요. 1통 <?php echo number_format(lt_msg_price()); ?>원 · <a href="<?php echo LT_URL; ?>/wallet.php">충전금 <?php echo number_format(lt_wallet_balance($mbid)); ?>원</a></p>
  <div class="lt-tabs">
    <a href="?tab=ch" class="<?php echo $tab === 'ch' ? 'on' : ''; ?>">카카오 채널</a>
    <a href="?tab=tpl" class="<?php echo $tab === 'tpl' ? 'on' : ''; ?>">템플릿</a>
    <a href="<?php echo LT_URL; ?>/msg/log.php">발송 내역</a>
  </div>
  <?php if ($why !== '') { ?><div class="lt-alert warn">알림톡 연결을 준비하고 있어요. 채널 연결·템플릿 등록은 잠시 뒤에 할 수 있어요.</div><?php } ?>

<?php if ($tab === 'ch') { $req = json_decode((string)get_session('lt_wt_ch'), true); $cats = lt_wt_sender_categories(); ?>
  <div class="lt-card">
    <h2>보낼 수 있는 채널</h2>
    <div class="lt-scroll"><table class="lt-table"><tr><th>채널</th><th>상태</th><th>공용 템플릿</th><th></th></tr>
      <?php foreach ($chs as $c) { ?>
      <tr><td><b><?php echo lt_h(lt_channel_label($c)); ?></b><?php if (!empty($c['is_default'])) echo '<br><span class="lt-muted">내 채널이 없어도 쓸 수 있어요. 고객에게 "리드톡" 이름으로 가요.</span>'; ?></td>
        <td><?php echo $c['status'] === 'A' ? '<span class="lt-badge green">정상</span>' : '<span class="lt-badge orange">확인 필요</span>'; ?></td>
        <td><?php echo !empty($c['in_group']) ? '바로 사용' : '<span class="lt-muted">-</span>'; ?></td>
        <td style="white-space:nowrap"><?php if (empty($c['is_default'])) { ?>
          <form method="post" class="auto" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="sk" value="<?php echo lt_h($c['sender_key']); ?>">
            <button class="lt-btn xs gray" name="act" value="ch_check">상태 확인</button>
            <button class="lt-btn xs gray" name="act" value="ch_del" onclick="return confirm('이 채널을 리드톡에서 뺄까요?')">빼기</button></form><?php } ?></td></tr>
      <?php } if (!$chs) echo '<tr><td colspan="4" class="lt-muted">아직 보낼 수 있는 채널이 없어요.</td></tr>'; ?>
    </table></div>
  </div>
  <div class="lt-card lt-form">
    <h2>내 카카오 채널 연결하기</h2>
    <p class="lt-muted">내 채널 이름으로 보내려면 연결해요. 그 전에 <a href="https://business.kakao.com/" target="_blank">카카오 비즈니스 파트너센터</a>에서 세 가지를 확인해 주세요.<br>
      ① <b>비즈니스 인증</b> 받은 채널 (사업자등록증 필요) ② <b>고객센터 전화번호</b> 입력 ③ 채널 <b>홈 공개</b> 켜기</p>
    <form method="post"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_token">
      <div class="lt-grid c2"><div><label>1. 채널 검색용 아이디</label><input type="text" name="yellowId" placeholder="@김팀장분양" value="<?php echo lt_h($req['y'] ?? ''); ?>"></div>
        <div><label>채널 관리자 휴대폰 번호</label><input type="text" inputmode="tel" name="phone" placeholder="010-0000-0000" value="<?php echo lt_h(lt_phone_fmt($req['p'] ?? '')); ?>"></div></div>
      <button class="lt-btn">인증번호 받기</button></form>
    <?php if ($req) { ?>
    <form method="post" style="margin-top:16px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_create">
      <div class="lt-grid c2"><div><label>2. 카카오톡으로 받은 인증번호</label><input type="text" name="token" required></div>
        <div><label>채널 업종</label><select name="categoryCode"><?php foreach ($cats as $c) echo '<option value="'.lt_h($c['code'] ?? '').'">'.lt_h($c['name'] ?? '').'</option>'; if (!$cats) echo '<option value="">기타</option>'; ?></select></div></div>
      <button class="lt-btn">채널 연결하기</button></form>
    <?php } ?>
  </div>

<?php } elseif ($tab === 'tpl') {
    $mode = lt_in('mode');
    if ($mode === 'edit') {
        $t = (int)lt_in('id') ? lt_tpl_row((int)lt_in('id')) : null;
        if ($t && $t['mb_id'] !== $mbid) $t = null;
        if (!$own && !$t) { ?><div class="lt-alert warn">템플릿을 직접 만들려면 먼저 <a href="?tab=ch">내 카카오 채널</a>을 연결해 주세요. 내 채널이 없으면 리드톡 공용 템플릿을 쓰면 돼요.</div><?php }
        else {
            $hidden = [];
            if (!$t) { ?><div class="lt-card lt-form"><label>템플릿을 만들 채널</label><select onchange="document.querySelector('.tp-form [name=sender_key]').value=this.value">
              <?php foreach ($own as $c) echo '<option value="'.lt_h($c['sender_key']).'">'.lt_h(lt_channel_label($c)).'</option>'; ?></select></div><?php $hidden['sender_key'] = array_key_first($own); }
            echo lt_tpl_form_html($t, lt_wt_tpl_categories(), $hidden);
        }
    } else {
        $st = lt_in('st');
        $all = lt_tpls_for($mbid);
        $cnt = ['ALL' => 0, 'APR' => 0, 'REQ' => 0, 'REG' => 0, 'REJ' => 0, 'HIDDEN' => 0];
        foreach ($all as $t) { if ($t['hidden']) { $cnt['HIDDEN']++; continue; } $cnt['ALL']++; $cnt[$t['insp']] = ($cnt[$t['insp']] ?? 0) + 1; } ?>
  <div class="lt-row" style="margin:8px 0 12px"><div class="lt-tabs" style="margin:0">
    <?php foreach (['' => '전체 '.$cnt['ALL'], 'APR' => '승인 '.$cnt['APR'], 'REQ' => '검수 중 '.$cnt['REQ'], 'REG' => '검수 전 '.$cnt['REG'], 'REJ' => '반려 '.$cnt['REJ'], 'HIDDEN' => '숨김 '.$cnt['HIDDEN']] as $k => $v) { ?>
      <a href="?tab=tpl&st=<?php echo $k; ?>" class="<?php echo $st === (string)$k ? 'on' : ''; ?>"><?php echo $v; ?></a><?php } ?></div>
    <a class="lt-btn" style="flex:none" href="?tab=tpl&mode=edit">+ 새 템플릿</a></div>
  <?php $n = 0; foreach ($all as $t) {
      if ($st === 'HIDDEN' ? !$t['hidden'] : ($t['hidden'] || ($st !== '' && $t['insp'] !== $st))) continue; $n++;
      $mine = $t['mb_id'] === $mbid; $cm = (array)json_decode((string)$t['comments'], true); $last = $cm ? end($cm) : null; ?>
  <div class="lt-card">
    <div class="lt-row" style="align-items:flex-start">
      <div style="flex:1;min-width:0">
        <b style="font-size:17px"><?php echo lt_h($t['name']); ?></b>
        <?php echo $t['mb_id'] === '' ? ' <span class="lt-badge">리드톡 공용</span>' : ''; ?>
        <span class="lt-badge"><?php echo lt_tpl_type_label($t); ?></span>
        <span class="lt-badge <?php echo $t['insp'] === 'APR' ? 'green' : ($t['insp'] === 'REJ' ? 'red' : 'orange'); ?>"><?php echo lt_h(lt_wt_insp_label($t['insp'])); ?></span>
        <?php echo $t['dormant'] ? '<span class="lt-badge orange">휴면</span>' : ''; ?><?php echo $t['block'] ? '<span class="lt-badge red">차단</span>' : ''; ?>
        <div class="lt-muted" style="margin:4px 0"><?php echo lt_h($mine ? lt_channel_label($chs[$t['sender_key']] ?? ['name' => $t['sender_key']]) : '그룹에 든 모든 채널에서 사용'); ?> · 코드 <?php echo lt_h($t['code']); ?></div>
        <?php if (!empty($t['image_url'])) echo '<img src="'.lt_h($t['image_url']).'" alt="" style="display:block;max-width:240px;aspect-ratio:2/1;object-fit:cover;border-radius:8px;margin-bottom:6px">'; ?>
        <div style="white-space:pre-wrap;background:#f6f8fa;border-radius:10px;padding:12px;font-size:14px;max-height:180px;overflow:auto"><?php echo $t['emph_type'] === 'TEXT' ? '<b>'.lt_h($t['title'])."</b>\n" : ''; ?><?php echo lt_h($t['content']); ?></div>
        <?php if ($last && $t['insp'] === 'REJ') echo '<div class="lt-alert err" style="margin-top:8px">반려 사유: '.lt_h($last['content'] ?? '').'</div>'; ?>
      </div>
      <?php if ($mine) { ?>
      <form method="post" class="auto" style="display:flex;flex-direction:column;gap:6px;min-width:120px"><?php echo lt_token_field(); ?><input type="hidden" name="tpl_id" value="<?php echo (int)$t['id']; ?>">
        <?php if (in_array($t['insp'], ['REG', 'REJ'], true)) { ?><a class="lt-btn xs" href="?tab=tpl&mode=edit&id=<?php echo (int)$t['id']; ?>">고치기</a><button class="lt-btn xs" name="act" value="tpl_inspect">검수 신청</button><?php } ?>
        <?php if ($t['insp'] === 'REQ') { ?><button class="lt-btn xs gray" name="act" value="tpl_cancel">검수 취소</button><?php } ?>
        <?php if ($t['insp'] === 'APR' && $t['status'] === 'R') { ?><button class="lt-btn xs gray" name="act" value="tpl_unapprove" onclick="return confirm('승인을 취소하고 다시 고칠까요? (다시 검수를 받아야 해요)')">승인 취소</button><?php } ?>
        <?php if ($t['dormant']) { ?><button class="lt-btn xs" name="act" value="tpl_wake">휴면 풀기</button><?php } ?>
        <button class="lt-btn xs gray" name="act" value="tpl_sync">새로고침</button>
        <button class="lt-btn xs gray" name="act" value="<?php echo $t['hidden'] ? 'tpl_show' : 'tpl_hide'; ?>"><?php echo $t['hidden'] ? '다시 보이기' : '숨기기'; ?></button>
      </form><?php } ?>
    </div>
  </div>
  <?php } if (!$n) echo '<div class="lt-card lt-muted">템플릿이 없어요.'.($own ? ' [+ 새 템플릿]으로 만들어 보세요.' : ' 내 채널을 연결하면 직접 만들 수 있어요.').'</div>';
    }
} ?>
</div>
<?php lt_tail();

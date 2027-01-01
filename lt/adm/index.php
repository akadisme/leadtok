<?php
include_once(dirname(__DIR__).'/_common.php');
lt_require_admin();
$tab = lt_in('tab', 'members');
$plans = lt_plans();
$plan_names = ['trial' => '무료 체험', 'none' => '없음'] + array_map(function ($p) { return $p['name']; }, $plans);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');

    if ($act === 'member') {
        $id = lt_esc(lt_in('mb_id'));
        $plan = lt_in('plan'); $exp = lt_in('expire_date');
        if (!isset($plan_names[$plan])) $plan = 'none';
        $exp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) ? "'{$exp}'" : 'NULL';
        sql_query("update lt_member set plan='".lt_esc($plan)."', expire_date={$exp}, memo='".lt_esc(lt_in('memo'))."' where mb_id='{$id}'");
        if (function_exists('lt_release_held')) lt_release_held(lt_in('mb_id'));
        lt_go(LT_URL.'/adm/?tab=members&q='.urlencode(lt_in('q')), lt_in('mb_id').' 회원 정보를 바꿨어요.');
    }
    if ($act === 'approve' || $act === 'reject') {
        $o = sql_fetch("select * from lt_order where id='".(int)lt_in('oid')."' and status='pending'");
        if (!$o) lt_go(LT_URL.'/adm/?tab=orders', '신청을 찾을 수 없어요.', 'err');
        if ($act === 'reject') {
            sql_query("update lt_order set status='canceled', done_at='".lt_now()."' where id='".(int)$o['id']."'");
            lt_go(LT_URL.'/adm/?tab=orders', '신청을 취소 처리했어요.');
        }
        $lm = lt_member($o['mb_id']);
        // 남은 기간(체험 포함)이 있으면 그 뒤로 이어서, 없으면 오늘부터
        $base = (lt_member_active($lm) && $lm['expire_date'] >= date('Y-m-d')) ? $lm['expire_date'] : date('Y-m-d');
        $exp = date('Y-m-d', strtotime($base.' +'.(int)$o['months'].' months'));
        sql_query("update lt_member set plan='".lt_esc($o['plan'])."', expire_date='{$exp}' where mb_id='".lt_esc($o['mb_id'])."'");
        sql_query("update lt_order set status='approved', done_at='".lt_now()."' where id='".(int)$o['id']."'");
        lt_push($o['mb_id'], 'paid', '✅ 입금이 확인됐어요', $plan_names[$o['plan']].' '.$o['months'].'개월을 열어 드렸어요. '.$exp.'까지 쓸 수 있어요.', 'plan.php');
        lt_go(LT_URL.'/adm/?tab=orders', $o['mb_id'].' 님 '.$plan_names[$o['plan']].' '.$o['months'].'개월 · '.$exp.'까지 열어 드렸어요.');
    }
    if ($act === 'mail_test') {
        $to = trim((string)lt_in('to'));
        list($ok, $info) = lt_mail_send($to, '[리드톡] 메일 시험', lt_mail_html('[리드톡] 메일 시험', ['리드톡 메일 시험입니다.', '이 메일이 보이면 검수 알림·로그인 알림·가입 메일 인증 메일도 잘 나가요.'], [['리드톡 열기', G5_URL.'/lt/']]));
        $hint = strpos($info, '"status":101') !== false || strpos($info, '"status": 101') !== false ? ' (아이디·키가 맞지 않아요)' : (strpos($info, '205') !== false ? ' (다이렉트센드 잔액이 부족해요)' : '');
        lt_go(LT_URL.'/adm/?tab=settings#mail', $ok ? '✅ 시험 메일을 보냈어요. 메일함(스팸함 포함)을 확인해 주세요.'.(strpos($info, '미등록') !== false ? ' · noreply@leadtok.kr 이 다이렉트센드 발신자로 등록 안 돼서 코디야 발신 주소로 보냈어요.' : '') : '❌ 보내지 못했어요'.$hint.' · '.$info, $ok ? 'ok' : 'err');
    }
    if ($act === 'settings') {
        $keys = ['site_name', 'meta_app_id', 'meta_config_id', 'meta_scope', 'meta_graph_version', 'meta_verify_token', 'trial_days',
                 'price_basic', 'price_pro', 'price_agency', 'month_discounts', 'bank_info', 'company_name', 'company_ceo', 'company_bizno',
                 'company_addr', 'company_tel', 'company_email', 'privacy_officer', 'privacy_date', 'company_mailorder', 'ini_mid'];
        foreach ($keys as $k) lt_setting_set($k, trim((string)lt_in($k)));
        lt_setting_set('bank_show', lt_in('bank_show') ? '1' : '0');
        lt_setting_set('ini_test', lt_in('ini_test') ? '1' : '0');
        // 이니시스 키는 암호화해서 보관 (빈칸이면 그대로 둬요)
        foreach (['ini_signkey', 'ini_litekey', 'ini_apikey'] as $k) if (trim(lt_in($k)) !== '') lt_setting_set($k, lt_enc(trim(lt_in($k))));
        if (trim(lt_in('meta_app_secret')) !== '') lt_setting_set('meta_app_secret', trim(lt_in('meta_app_secret')));
        $sa = trim(lt_in('google_sa_json'));
        if ($sa !== '') {
            $j = json_decode($sa, true);
            if (!$j || empty($j['client_email']) || empty($j['private_key'])) lt_go(LT_URL.'/adm/?tab=settings', '구글 서비스 계정 JSON 형식이 맞지 않아요. 다운로드한 파일 내용을 통째로 붙여넣어 주세요.', 'err');
            lt_setting_set('google_sa_json', $sa);
            lt_setting_set('google_token_cache', '');
        }
        // 메일 (다이렉트센드)
        foreach (['ds_user', 'ds_sender', 'ds_name'] as $k) lt_setting_set($k, trim((string)lt_in($k)));
        if (trim(lt_in('ds_key')) !== '') lt_setting_set('ds_key', lt_enc(trim(lt_in('ds_key'))));
        if (lt_in('ds_key_del')) lt_setting_set('ds_key', '');
        lt_setting_set('ds_tpl_mail', lt_in('ds_tpl_mail') ? '1' : '0');
        lt_setting_set('ds_login_mail', lt_in('ds_login_mail') ? '1' : '0');
        lt_setting_set('ds_mail_code', lt_in('ds_mail_code') ? '1' : '0');
        sql_query("update {$g5['config_table']} set cf_email_use='".(lt_in('cf_email_use') ? 1 : 0)."', cf_use_email_certify='0'"); // 링크 인증은 쓰지 않고 인증번호로
        lt_go(LT_URL.'/adm/?tab=settings', '설정을 저장했어요.');
    }
}

lt_head('관리자', 'adm');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">리드톡 관리자</h1>
  <?php $pending = (int)sql_fetch("select count(*) c from lt_order where status='pending'")['c']; ?>
  <div class="lt-tabs">
    <a href="?tab=members" class="<?php echo $tab === 'members' ? 'on' : ''; ?>">회원</a>
    <a href="?tab=bills" class="<?php echo $tab === 'bills' ? 'on' : ''; ?>">카드 정기결제</a>
    <a href="?tab=orders" class="<?php echo $tab === 'orders' ? 'on' : ''; ?>">입금 신청 <?php echo $pending ? '<span class="lt-badge red">'.$pending.'</span>' : ''; ?></a>
    <?php $chat_need = cd_chat_need_count(); ?>
    <a href="<?php echo LT_URL; ?>/adm/chat.php">고객센터 채팅 <?php echo $chat_need ? '<span class="lt-badge red">'.$chat_need.'</span>' : ''; ?></a>
    <a href="<?php echo LT_URL; ?>/adm/push.php">앱·푸시</a>
    <?php $wreq = (int)sql_fetch("select count(*) c from lt_wallet_req where status='req'")['c']; ?>
    <a href="<?php echo LT_URL; ?>/adm/msg.php">알림톡·충전 <?php echo $wreq ? '<span class="lt-badge red">'.$wreq.'</span>' : ''; ?></a>
    <a href="?tab=settings" class="<?php echo $tab === 'settings' ? 'on' : ''; ?>">설정</a>
    <a href="?tab=errors" class="<?php echo $tab === 'errors' ? 'on' : ''; ?>">오류 기록</a>
    <a href="<?php echo G5_ADMIN_URL; ?>/">그누보드 관리</a>
  </div>

<?php if ($tab === 'members') {
    $q = trim(lt_in('q'));
    $w = $q !== '' ? "where (m.mb_id like '%".lt_esc($q)."%' or g.mb_name like '%".lt_esc($q)."%' or g.mb_hp like '%".lt_esc($q)."%')" : '';
    $r = sql_query("select m.*, g.mb_name, g.mb_hp, g.mb_email from lt_member m left join {$g5['member_table']} g on g.mb_id=m.mb_id {$w} order by m.created_at desc limit 300");
    $stat = sql_fetch("select count(*) c, sum(plan not in ('trial','none') and expire_date >= curdate()) paid, sum(plan='trial' and expire_date >= curdate()) trial from lt_member"); ?>
  <div class="lt-grid c3">
    <div class="lt-stat"><b><?php echo (int)$stat['c']; ?></b><span>전체 회원</span></div>
    <div class="lt-stat"><b><?php echo (int)$stat['paid']; ?></b><span>유료 이용 중</span></div>
    <div class="lt-stat"><b><?php echo (int)$stat['trial']; ?></b><span>무료 체험 중</span></div>
  </div>
  <form class="lt-card lt-form" style="margin-top:14px;padding:12px 16px"><input type="hidden" name="tab" value="members">
    <div class="lt-row"><input type="text" name="q" value="<?php echo lt_h($q); ?>" placeholder="아이디·이름·휴대폰"><button class="lt-btn sm auto">찾기</button></div></form>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table">
    <tr><th>회원</th><th>폼/리드</th><th>요금제 · 만료일 · 메모</th></tr>
    <?php while ($m = sql_fetch_array($r)) {
      $c = sql_fetch("select (select count(*) from lt_source where mb_id='".lt_esc($m['mb_id'])."') s, (select count(*) from lt_lead where mb_id='".lt_esc($m['mb_id'])."') l"); ?>
    <tr><td><?php if (!lt_is_super($m['mb_id'])) { ?><a href="#" class="lt-la" data-la="<?php echo lt_h($m['mb_id']); ?>" title="이 아이디로 로그인"><b><?php echo lt_h($m['mb_id']); ?></b></a> <a href="#" class="lt-btn xs line" data-la="<?php echo lt_h($m['mb_id']); ?>">로그인</a><?php } else { ?><b><?php echo lt_h($m['mb_id']); ?></b><?php } ?> <?php echo lt_h($m['mb_name']); ?><div class="lt-muted"><?php echo lt_h($m['mb_hp']); ?> · <?php echo lt_h($m['mb_email']); ?></div>
        <div class="lt-muted">가입 <?php echo substr($m['created_at'], 0, 10); ?> · 알림톡 API <?php echo $m['solapi_key'] ? '연결' : '미연결'; ?> · 자동 연장 <?php echo !empty($m['auto_renew']) ? '켜짐' : '꺼짐'; ?> · <?php echo lt_has_app($m['mb_id']) ? '<b style="color:var(--pri-d)">📱 앱 설치</b> (알림은 앱으로)' : '앱 없음 (알림은 메일로)'; ?></div></td>
      <td><?php echo (int)$c['s']; ?> / <?php echo number_format($c['l']); ?></td>
      <td><form method="post" class="lt-row lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="member"><input type="hidden" name="q" value="<?php echo lt_h($q); ?>">
          <input type="hidden" name="mb_id" value="<?php echo lt_h($m['mb_id']); ?>">
          <select name="plan"><?php foreach ($plan_names as $k => $v) echo '<option value="'.$k.'" '.($m['plan'] === $k ? 'selected' : '').'>'.$v.'</option>'; ?></select>
          <input type="date" name="expire_date" value="<?php echo lt_h($m['expire_date']); ?>" class="lt-input">
          <input type="text" name="memo" value="<?php echo lt_h($m['memo']); ?>" placeholder="메모">
          <button class="lt-btn xs auto">저장</button></form></td></tr>
    <?php } ?>
  </table></div></div>
  <form method="post" action="<?php echo LT_URL; ?>/adm/login_as.php" id="fLa"><input type="hidden" name="tok" value="<?php echo lt_h(lt_la_token()); ?>"><input type="hidden" name="mb_id" value=""></form>
  <script>
  document.querySelectorAll('[data-la]').forEach(function(a){ a.addEventListener('click', function(e){ e.preventDefault();
    var id = a.getAttribute('data-la'); if (!confirm('['+id+'] 회원 아이디로 로그인할까요?\n왼쪽 아래 [↩ 관리자] 버튼으로 언제든 돌아올 수 있어요.')) return;
    var f = document.getElementById('fLa'); f.mb_id.value = id; f.submit(); }); });
  </script>

<?php } elseif ($tab === 'orders') {
    $r = sql_query("select o.*, g.mb_name from lt_order o left join {$g5['member_table']} g on g.mb_id=o.mb_id order by (o.status='pending') desc, o.id desc limit 200"); ?>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table">
    <tr><th>신청일</th><th>회원</th><th>입금자</th><th>내용</th><th>금액</th><th>상태</th></tr>
    <?php $n = 0; while ($o = sql_fetch_array($r)) { $n++; ?>
    <tr><td><?php echo substr($o['created_at'], 0, 16); ?></td><td><?php echo lt_h($o['mb_id'].' '.$o['mb_name']); ?></td><td><b><?php echo lt_h($o['depositor']); ?></b></td>
      <td><?php echo lt_h(($plan_names[$o['plan']] ?? $o['plan']).' '.$o['months'].'개월'); ?></td><td><b><?php echo number_format($o['amount']); ?>원</b></td>
      <td><?php if ($o['status'] === 'pending') { ?>
        <form method="post" style="display:inline" data-confirm-submit="입금을 확인했나요? 이용 기간을 늘려 드려요."><?php echo lt_token_field(); ?><input type="hidden" name="act" value="approve"><input type="hidden" name="oid" value="<?php echo (int)$o['id']; ?>"><button class="lt-btn xs">입금 확인</button></form>
        <form method="post" style="display:inline"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="reject"><input type="hidden" name="oid" value="<?php echo (int)$o['id']; ?>"><button class="lt-btn xs gray">취소</button></form>
      <?php } else echo $o['status'] === 'approved' ? '<span class="lt-badge green">완료</span> <span class="lt-muted">'.substr((string)$o['done_at'], 5, 11).'</span>' : '<span class="lt-badge gray">취소</span>'; ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="6" class="lt-muted">신청이 없어요.</td></tr>'; ?>
  </table></div></div>

<?php } elseif ($tab === 'settings') { $S = function ($k, $d = '') { return lt_h(lt_setting($k, $d)); }; ?>
  <form method="post" class="lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="settings">
  <div class="lt-grid c2">
    <div class="lt-card">
      <h2>메타 앱</h2>
      <p class="lt-muted">아래 주소를 메타 개발자 앱 설정에 넣어 주세요.</p>
      <ul class="lt-qa">
        <li><b>로그인 리디렉션 URI</b> <?php echo lt_h(meta_redirect_uri()); ?></li>
        <li><b>웹훅 콜백 URL</b> <?php echo lt_h(LT_URL.'/webhook/meta.php'); ?></li>
        <li><b>개인정보처리방침 URL</b> <?php echo lt_h(LT_URL.'/privacy.php'); ?></li>
        <li><b>데이터 삭제 안내 URL</b> <?php echo lt_h(LT_URL.'/data_deletion.php'); ?></li>
        <li><b>서비스 약관 URL</b> <?php echo lt_h(LT_URL.'/terms.php'); ?></li>
      </ul>
      <label>앱 ID</label><input type="text" name="meta_app_id" value="<?php echo $S('meta_app_id'); ?>">
      <label>앱 시크릿 <?php echo lt_setting('meta_app_secret') ? '<span class="lt-badge green">저장됨</span>' : ''; ?></label><input type="password" name="meta_app_secret" autocomplete="new-password" placeholder="<?php echo lt_setting('meta_app_secret') ? '✔ 저장됨 · 바꿀 때만 새로 입력' : '메타 앱 시크릿 코드를 넣어 주세요'; ?>">
      <label>웹훅 확인 토큰 <span class="hint">(메타 웹훅 설정의 '토큰 확인'에 똑같이 입력)</span></label><input type="text" name="meta_verify_token" value="<?php echo $S('meta_verify_token'); ?>">
      <label>비즈니스 로그인 구성 ID <span class="hint">(비즈니스 유형 앱이면 입력, 비우면 권한 목록 방식)</span></label><input type="text" name="meta_config_id" value="<?php echo $S('meta_config_id'); ?>">
      <label>요청 권한 <span class="hint">(구성 ID를 안 쓸 때)</span></label><input type="text" name="meta_scope" value="<?php echo $S('meta_scope', meta_default_scope()); ?>">
      <label>Graph API 버전</label><input type="text" name="meta_graph_version" value="<?php echo $S('meta_graph_version', 'v25.0'); ?>">
    </div>
    <div class="lt-card">
      <h2>구글 (당근 시트 읽기)</h2>
      <?php if (function_exists('gs_sa_email') && gs_sa_email() !== '') echo '<p>✅ 연결됨 · 회원이 당근 시트를 공유할 메일: <b>'.lt_h(gs_sa_email()).'</b></p>'; ?>
      <p class="lt-muted">구글 클라우드에서 만든 <b>서비스 계정 JSON 키</b> 내용을 통째로 붙여넣어 주세요.
</p>
      <textarea name="google_sa_json" rows="5" placeholder="<?php echo gs_sa_email() ? '✔ 저장됨 · 바꿀 때만 새 키 내용을 붙여 넣으세요' : '{ &quot;type&quot;: &quot;service_account&quot;, ... } 내려받은 키 파일 내용을 통째로 붙여 넣으세요'; ?>"></textarea>

      <?php if (lt_new_plans()) { // 새 요금제가 켜져 있으면 옛 요금제 칸은 숨김 (값은 그대로 보관)
        foreach (['price_basic' => 9900, 'price_pro' => 19800, 'price_agency' => 49500, 'trial_days' => 14, 'month_discounts' => '{"1":0,"3":0,"6":0,"12":0}'] as $hk => $hd) echo '<input type="hidden" name="'.$hk.'" value="'.$S($hk, $hd).'">'; ?>
      <h2 style="margin-top:20px">요금</h2>
      <p class="lt-muted">새 요금제를 쓰고 있어요. 요금은 [알림톡·충전] 화면에서 정해요.</p>
      <?php } else { ?>
      <h2 style="margin-top:20px">요금</h2>
      <div class="lt-grid c3">
        <div><label>베이직</label><input type="number" name="price_basic" value="<?php echo $S('price_basic', 9900); ?>"></div>
        <div><label>프로</label><input type="number" name="price_pro" value="<?php echo $S('price_pro', 19800); ?>"></div>
        <div><label>대행사</label><input type="number" name="price_agency" value="<?php echo $S('price_agency', 49500); ?>"></div>
      </div>
      <label>무료 체험 일수</label><input type="number" name="trial_days" value="<?php echo $S('trial_days', 14); ?>">
      <label>기간별 할인 <span class="hint">(개월:할인% · 예: {"1":0,"3":0,"6":10,"12":20})</span></label>
      <input type="text" name="month_discounts" value="<?php echo $S('month_discounts', '{"1":0,"3":0,"6":0,"12":0}'); ?>">
      <?php } ?>
      <div class="lt-row" style="gap:10px;justify-content:flex-start;margin-top:14px"><label class="lt-sw"><input type="checkbox" name="bank_show" value="1" <?php echo lt_setting('bank_show', '0') === '1' ? 'checked' : ''; ?>><i></i></label>
        <b>무통장 입금 신청 보이기</b> <span class="lt-muted">(끄면 회원 화면에 카드 정기결제만 보여요)</span></div>
      <label>입금 계좌 안내</label><textarea name="bank_info" rows="3" placeholder="○○은행 000-0000-0000 (주)금와"><?php echo $S('bank_info'); ?></textarea>
    </div>
    <div class="lt-card">
      <h2>사업자 정보 <span class="lt-muted">(화면 아래·개인정보처리방침에 표시)</span></h2>
      <label>서비스 이름</label><input type="text" name="site_name" value="<?php echo $S('site_name', '리드톡'); ?>">
      <div class="lt-grid c2">
        <div><label>상호</label><input type="text" name="company_name" value="<?php echo $S('company_name', '(주)금와'); ?>"></div>
        <div><label>대표자</label><input type="text" name="company_ceo" value="<?php echo $S('company_ceo'); ?>"></div>
        <div><label>사업자등록번호</label><input type="text" name="company_bizno" value="<?php echo $S('company_bizno'); ?>"></div>
        <div><label>고객센터 전화</label><input type="text" name="company_tel" value="<?php echo $S('company_tel'); ?>"></div>
        <div><label>이메일</label><input type="text" name="company_email" value="<?php echo $S('company_email'); ?>"></div>
        <div><label>개인정보 보호책임자</label><input type="text" name="privacy_officer" value="<?php echo $S('privacy_officer'); ?>"></div>
      </div>
      <label>주소</label><input type="text" name="company_addr" value="<?php echo $S('company_addr'); ?>">
      <label>통신판매업 신고번호</label><input type="text" name="company_mailorder" value="<?php echo $S('company_mailorder'); ?>">
      <label>방침 시행일</label><input type="text" name="privacy_date" value="<?php echo $S('privacy_date', date('Y-m-d')); ?>">
    </div>
    <div class="lt-card" id="mail" style="scroll-margin-top:80px">
      <h2>메일 (다이렉트센드)</h2>
      <?php $dc = lt_ds_conf(); ?>
      <p><?php echo $dc['from'] === 'lt' ? '✅ 아래에 넣은 다이렉트센드 계정으로 보내요.' : ($dc['from'] === 'codiya' ? '✅ <b>코디야 다이렉트센드 설정</b>을 그대로 써요. 따로 넣을 건 없어요.' : '⚠️ 다이렉트센드 설정을 찾지 못했어요. 아래 아이디·API 키를 넣어 주세요.'); ?></p>
      <label class="lt-toggle"><input type="checkbox" name="ds_tpl_mail" value="1" <?php echo lt_setting('ds_tpl_mail', '1') === '1' ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span><b>템플릿 검수 메일</b> · 검수 요청·승인·반려를 회원 가입 메일로 (공용 템플릿은 최고관리자 메일로)</span></label>
      <label class="lt-toggle"><input type="checkbox" name="ds_login_mail" value="1" <?php echo lt_setting('ds_login_mail', '1') === '1' ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span><b>새로운 환경 로그인 메일</b> · 처음 보는 기기로 로그인하면 시각·IP·기기를 메일로</span></label>
      <label class="lt-toggle"><input type="checkbox" name="cf_email_use" value="1" <?php echo !empty($config['cf_email_use']) ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span><b>사이트 메일 쓰기</b> · 비밀번호 찾기 등 그누보드 기본 메일</span></label>
      <label class="lt-toggle"><input type="checkbox" name="ds_mail_code" value="1" <?php echo lt_setting('ds_mail_code', '1') === '1' ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span><b>가입 메일 인증번호</b> · 가입할 때(회원정보에서 메일을 바꿀 때도) 메일로 받은 6자리 숫자를 넣어야 해요 · 메일 제목에 번호가 보여요</span></label>
      <div class="lt-grid c2" style="margin-top:10px">
        <div><label>보내는 메일</label><input type="text" name="ds_sender" value="<?php echo $S('ds_sender', 'noreply@leadtok.kr'); ?>"></div>
        <div><label>보내는 이름</label><input type="text" name="ds_name" value="<?php echo $S('ds_name', '리드톡'); ?>"></div>
      </div>
      <details style="margin-top:8px"><summary class="lt-muted">다른 다이렉트센드 계정 쓰기 (보통은 비워 두세요)</summary>
        <div class="lt-grid c2" style="margin-top:8px">
          <div><label>다이렉트센드 아이디</label><input type="text" name="ds_user" value="<?php echo $S('ds_user'); ?>" autocomplete="off" placeholder="비우면 코디야 설정 사용"></div>
          <div><label>API 키 <?php echo lt_setting('ds_key', '') !== '' ? '<span class="lt-badge green">저장됨</span>' : ''; ?></label><input type="password" name="ds_key" autocomplete="off" placeholder="<?php echo lt_setting('ds_key', '') !== '' ? '✔ 저장됨 · 바꿀 때만 새로 입력' : '비우면 코디야 설정 사용'; ?>"></div>
        </div>
        <?php if (lt_setting('ds_key', '') !== '') { ?><label class="lt-toggle"><input type="checkbox" name="ds_key_del" value="1"><span class="lt-toggle-ui"></span><span>저장한 키 지우기 (코디야 설정으로 돌아가기)</span></label><?php } ?>
      </details>
      <p class="lt-muted" style="margin-top:8px">보내는 메일이 다이렉트센드에 발신자로 등록 안 돼 있으면 코디야 발신 주소로 대신 보내요. 메일 아래에는 고객센터 채팅 버튼이 들어가요.</p>
    </div>
    <div class="lt-card">
      <h2>카드 정기결제 (KG이니시스)</h2>
      <?php $ic = lt_ini_conf(); $iw = lt_ini_ready(); ?>
      <p class="<?php echo $iw === '' ? '' : 'lt-muted'; ?>"><?php echo $iw === '' ? '✅ 결제 준비 완료 · 상점 아이디 <b>'.lt_h($ic['mid']).'</b>'.($ic['test'] ? ' (테스트)' : '') : '⚠️ '.lt_h($iw).' 아래 칸을 채워 주세요.'; ?></p>
      <div class="lt-row" style="gap:10px;justify-content:flex-start"><label class="lt-sw"><input type="checkbox" name="ini_test" value="1" <?php echo $ic['test'] ? 'checked' : ''; ?>><i></i></label>
        <b>테스트 결제</b> <span class="lt-muted">(켜면 결제 화면에 '테스트 결제' 문구가 보여요 · 상점 아이디가 비어 있으면 이니시스 테스트 상점으로 결제돼요)</span></div>
      <label>상점 아이디 (MID)</label><input type="text" name="ini_mid" value="<?php echo $S('ini_mid'); ?>" placeholder="이니시스에서 받은 빌링 전용 아이디">
      <p class="lt-muted">아래 키는 보안을 위해 저장 후 다시 보이지 않아요. 바꿀 때만 넣으세요. (이니시스 가맹점관리자 ▶ 상점정보 ▶ 계약정보 ▶ KEY 정보)</p>
      <div class="lt-grid c3">
        <div><label>signKey <?php echo lt_setting('ini_signkey', '') !== '' ? '<span class="lt-badge green">저장됨</span>' : ''; ?></label><input type="password" name="ini_signkey" autocomplete="off"></div>
        <div><label>INILite 키 <?php echo lt_setting('ini_litekey', '') !== '' ? '<span class="lt-badge green">저장됨</span>' : ''; ?></label><input type="password" name="ini_litekey" autocomplete="off"></div>
        <div><label>INIAPI 키 <?php echo lt_setting('ini_apikey', '') !== '' ? '<span class="lt-badge green">저장됨</span>' : ''; ?></label><input type="password" name="ini_apikey" autocomplete="off"></div>
      </div>
    </div>
  </div>
  <div class="lt-actions"><button class="lt-btn">설정 저장</button></div>
  </form>
  <form method="post" class="lt-card lt-form" style="margin-top:14px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="mail_test">
    <h2>📧 메일 시험 보내기</h2>
    <div class="lt-row" style="gap:8px;justify-content:flex-start"><input type="text" name="to" value="<?php echo lt_h($member['mb_email']); ?>" style="max-width:300px"><button class="lt-btn">시험 메일 보내기</button></div>
    <p class="lt-muted">설정을 바꿨다면 먼저 [설정 저장]을 눌러 주세요. 오류 101 아이디·키 불일치 · 103 보내는 메일 미등록 · 205 잔액 부족</p>
  </form>

<?php } elseif ($tab === 'bills') {
    $plan_names = array_map(function ($p) { return $p['name']; }, lt_plans());
    $st = sql_fetch("select count(*) c, sum(auto_renew=1) onn from lt_member where bill_key <> ''");
    $sum = sql_fetch("select sum(price) s, count(*) c from lt_bill where status='paid' and test=0 and paid_at >= '".date('Y-m-01')."'");
    $r = sql_query("select b.*, g.mb_name from lt_bill b left join {$g5['member_table']} g on g.mb_id=b.mb_id where b.status in ('paid','fail') order by b.id desc limit 300"); ?>
  <div class="lt-card"><b>정기결제 회원 <?php echo (int)$st['c']; ?>명</b> (켜짐 <?php echo (int)$st['onn']; ?>명) · 이번 달 결제 <?php echo (int)$sum['c']; ?>건 <?php echo number_format((int)$sum['s']); ?>원
    <p class="lt-muted" style="margin:6px 0 0">매월 결제일(이용 기간 마지막 날) 오전 10시 이후에 자동 결제돼요. 실패하면 3일까지 하루 한 번 다시 시도해요.</p></div>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>시간</th><th>회원</th><th>내용</th><th>금액</th><th>카드</th><th>상태</th><th>거래번호</th></tr>
    <?php $n = 0; while ($b = sql_fetch_array($r)) { $n++; ?>
      <tr><td><?php echo substr($b['paid_at'] ?: $b['created_at'], 2, 14); ?></td><td><?php echo lt_h($b['mb_id'].' '.$b['mb_name']); ?></td>
        <td><?php echo lt_h(($plan_names[$b['plan']] ?? $b['plan']).' · '.($b['kind'] === 'first' ? '첫 결제' : '자동 결제')); ?><?php echo $b['test'] ? ' <span class="lt-badge orange">테스트</span>' : ''; ?></td>
        <td><?php echo number_format($b['price']); ?>원</td><td><?php echo lt_h($b['card']); ?></td>
        <td><?php echo $b['status'] === 'paid' ? '<span class="lt-badge green">완료</span>' : '<span class="lt-badge orange">실패</span> '.lt_h($b['msg']); ?></td><td class="lt-muted"><?php echo lt_h($b['tid']); ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="7" class="lt-muted">결제 내역이 없어요.</td></tr>'; ?>
  </table></div></div>
<?php } elseif ($tab === 'errors') {
    $r = sql_query("select * from lt_error order by id desc limit 200"); ?>
  <div class="lt-card"><div class="lt-scroll"><table class="lt-table"><tr><th>시간</th><th>회원</th><th>종류</th><th>내용</th></tr>
    <?php $n = 0; while ($e = sql_fetch_array($r)) { $n++; ?>
      <tr><td><?php echo substr($e['created_at'], 5, 11); ?></td><td><?php echo lt_h($e['mb_id']); ?></td><td><?php echo lt_h($e['kind']); ?></td><td><?php echo lt_h($e['message']); ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="4" class="lt-muted">기록된 오류가 없어요.</td></tr>'; ?>
  </table></div></div>
<?php } ?>
</div>
<?php lt_tail();

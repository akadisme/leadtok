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
    if ($act === 'settings') {
        $keys = ['site_name', 'meta_app_id', 'meta_config_id', 'meta_scope', 'meta_graph_version', 'meta_verify_token', 'trial_days',
                 'price_basic', 'price_pro', 'price_agency', 'month_discounts', 'bank_info', 'company_name', 'company_ceo', 'company_bizno',
                 'company_addr', 'company_tel', 'company_email', 'privacy_officer', 'privacy_date'];
        foreach ($keys as $k) lt_setting_set($k, trim((string)lt_in($k)));
        if (trim(lt_in('meta_app_secret')) !== '') lt_setting_set('meta_app_secret', trim(lt_in('meta_app_secret')));
        $sa = trim(lt_in('google_sa_json'));
        if ($sa !== '') {
            $j = json_decode($sa, true);
            if (!$j || empty($j['client_email']) || empty($j['private_key'])) lt_go(LT_URL.'/adm/?tab=settings', '구글 서비스 계정 JSON 형식이 맞지 않아요. 다운로드한 파일 내용을 통째로 붙여넣어 주세요.', 'err');
            lt_setting_set('google_sa_json', $sa);
            lt_setting_set('google_token_cache', '');
        }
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
    <a href="?tab=orders" class="<?php echo $tab === 'orders' ? 'on' : ''; ?>">입금 신청 <?php echo $pending ? '<span class="lt-badge red">'.$pending.'</span>' : ''; ?></a>
    <?php $chat_need = cd_chat_need_count(); ?>
    <a href="<?php echo LT_URL; ?>/adm/chat.php">고객센터 채팅 <?php echo $chat_need ? '<span class="lt-badge red">'.$chat_need.'</span>' : ''; ?></a>
    <a href="<?php echo LT_URL; ?>/adm/push.php">앱·푸시</a>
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
        <div class="lt-muted">가입 <?php echo substr($m['created_at'], 0, 10); ?> · 알림톡 API <?php echo $m['solapi_key'] ? '연결' : '미연결'; ?> · 자동 연장 <?php echo !empty($m['auto_renew']) ? '켜짐' : '꺼짐'; ?></div></td>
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
      <label>앱 시크릿 <span class="hint"><?php echo lt_setting('meta_app_secret') ? '(저장됨 · 바꿀 때만 입력)' : ''; ?></span></label><input type="password" name="meta_app_secret" autocomplete="new-password">
      <label>웹훅 확인 토큰 <span class="hint">(메타 웹훅 설정의 '토큰 확인'에 똑같이 입력)</span></label><input type="text" name="meta_verify_token" value="<?php echo $S('meta_verify_token'); ?>">
      <label>비즈니스 로그인 구성 ID <span class="hint">(비즈니스 유형 앱이면 입력, 비우면 권한 목록 방식)</span></label><input type="text" name="meta_config_id" value="<?php echo $S('meta_config_id'); ?>">
      <label>요청 권한 <span class="hint">(구성 ID를 안 쓸 때)</span></label><input type="text" name="meta_scope" value="<?php echo $S('meta_scope', meta_default_scope()); ?>">
      <label>Graph API 버전</label><input type="text" name="meta_graph_version" value="<?php echo $S('meta_graph_version', 'v25.0'); ?>">
    </div>
    <div class="lt-card">
      <h2>구글 (당근 시트 읽기)</h2>
      <p class="lt-muted">구글 클라우드에서 만든 <b>서비스 계정 JSON 키</b> 내용을 통째로 붙여넣어 주세요.
        <?php echo gs_sa_email() ? '<br>현재: <b>'.lt_h(gs_sa_email()).'</b>' : ''; ?></p>
      <textarea name="google_sa_json" rows="5" placeholder="{ &quot;type&quot;: &quot;service_account&quot;, ... } (바꿀 때만 입력)"></textarea>

      <h2 style="margin-top:20px">요금</h2>
      <div class="lt-grid c3">
        <div><label>베이직</label><input type="number" name="price_basic" value="<?php echo $S('price_basic', 9900); ?>"></div>
        <div><label>프로</label><input type="number" name="price_pro" value="<?php echo $S('price_pro', 19800); ?>"></div>
        <div><label>대행사</label><input type="number" name="price_agency" value="<?php echo $S('price_agency', 49500); ?>"></div>
      </div>
      <label>무료 체험 일수</label><input type="number" name="trial_days" value="<?php echo $S('trial_days', 14); ?>">
      <label>기간별 할인 <span class="hint">(개월:할인% · 예: {"1":0,"3":0,"6":10,"12":20})</span></label>
      <input type="text" name="month_discounts" value="<?php echo $S('month_discounts', '{"1":0,"3":0,"6":0,"12":0}'); ?>">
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
      <label>방침 시행일</label><input type="text" name="privacy_date" value="<?php echo $S('privacy_date', date('Y-m-d')); ?>">
    </div>
  </div>
  <div class="lt-actions"><button class="lt-btn">설정 저장</button></div>
  </form>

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

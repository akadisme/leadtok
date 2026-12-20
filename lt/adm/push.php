<?php
// 📱 관리자 > 앱·푸시 : 푸시 키 · 앱 버전(강제 업데이트) · 푸시 항목(켜기/끄기·추가·보내기) · 설치된 기기
include_once(dirname(__DIR__).'/_common.php');
lt_require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');
    if ($act === 'sa') {
        $raw = trim((string)lt_in('fcm_sa'));
        if ($raw === '') { lt_setting_set('fcm_sa', ''); lt_setting_set('fcm_at', ''); lt_go(LT_URL.'/adm/push.php', '붙여 넣은 푸시 키를 지웠어요. (서버 파일이 있으면 그걸 써요)'); }
        if (!lt_fcm_parse_sa($raw)) lt_go(LT_URL.'/adm/push.php', 'Firebase 서비스 계정 JSON 형식이 맞지 않아요. 내려받은 파일 내용을 통째로 붙여 넣어 주세요.', 'err');
        lt_setting_set('fcm_sa', lt_enc($raw)); lt_setting_set('fcm_at', '');
        lt_go(LT_URL.'/adm/push.php', '푸시 키를 저장했어요. [나에게 테스트 푸시]로 확인해 보세요.');
    }
    if ($act === 'test') {
        $n = lt_push($member['mb_id'], 'adm_chat', '🔔 테스트 푸시', '리드톡 앱 푸시가 잘 와요! '.date('H:i:s'), 'app/inbox.php');
        lt_go(LT_URL.'/adm/push.php', $n ? "휴대폰 {$n}대로 보냈어요." : '보내지 못했어요. 이 계정으로 로그인한 앱이 있는지, 푸시 키가 연결됐는지, [새 고객센터 문의] 항목이 켜져 있는지 확인해 주세요.', $n ? 'ok' : 'err');
    }
    if ($act === 'ver') {
        foreach (['app_min', 'app_notes', 'app_store_url', 'app_external', 'app_download'] as $k) lt_setting_set($k, trim((string)lt_in($k)));
        lt_setting_set('app_force', lt_in('app_force') ? '1' : '0');
        lt_setting_set('app_latest_cache', '');
        lt_go(LT_URL.'/adm/push.php', '앱 버전 설정을 저장했어요.');
    }
    if ($act === 'types') {
        foreach ((array)lt_in('t') as $code => $v) {
            $code = preg_replace('/[^a-z0-9_]/', '', (string)$code);
            sql_query("update lt_push_type set title='".lt_esc(trim($v['title'] ?? ''))."', descr='".lt_esc(trim($v['descr'] ?? ''))."', grp='".lt_esc(trim($v['grp'] ?? ''))."',
                       admin_only='".(!empty($v['admin_only']) ? 1 : 0)."', active='".(!empty($v['active']) ? 1 : 0)."',
                       sort='".(int)($v['sort'] ?? 0)."' where code='".lt_esc($code)."'");
        }
        lt_go(LT_URL.'/adm/push.php#types', '푸시 항목을 저장했어요.');
    }
    if ($act === 'add') {
        $code = 'c'.date('ymdHis');
        $mx = (int)sql_fetch("select max(sort) m from lt_push_type")['m'];
        sql_query("insert into lt_push_type set code='{$code}', grp='여유', title='새 항목', descr='', default_on=1, admin_only=0, active=0, sort='".($mx + 10)."'");
        lt_go(LT_URL.'/adm/push.php#types', '새 항목을 만들었어요. 이름을 바꾸고 [사용]을 켠 뒤 저장해 주세요.');
    }
    if ($act === 'send') {
        $code = preg_replace('/[^a-z0-9_]/', '', (string)lt_in('code'));
        $title = trim((string)lt_in('title')); $body = trim((string)lt_in('body')); $link = trim((string)lt_in('link'));
        $t = lt_push_type($code);
        if (!$t || !$t['active']) lt_go(LT_URL.'/adm/push.php#send', '사용 중인 항목만 보낼 수 있어요. 먼저 [사용]을 켜 주세요.', 'err');
        if ($title === '') lt_go(LT_URL.'/adm/push.php#send', '제목을 적어 주세요.', 'err');
        $n = lt_push_broadcast($code, $title, $body, $link);
        lt_go(LT_URL.'/adm/push.php#send', "'".$t['title']."' 항목을 켠 회원 {$n}명에게 보냈어요.");
    }
}

$sa = lt_fcm_sa();
$latest = lt_app_latest();
$types = []; $r = sql_query("select * from lt_push_type order by sort, code"); while ($t = sql_fetch_array($r)) $types[] = $t;
$dev = sql_fetch("select count(*) c, count(distinct nullif(mb_id,'')) m from lt_app_device");
lt_head('앱·푸시', 'adm');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">리드톡 관리자</h1>
  <div class="lt-tabs">
    <a href="<?php echo LT_URL; ?>/adm/?tab=members">회원</a>
    <a href="<?php echo LT_URL; ?>/adm/?tab=orders">입금 신청</a>
    <a href="<?php echo LT_URL; ?>/adm/chat.php">고객센터 채팅</a>
    <a href="<?php echo LT_URL; ?>/adm/push.php" class="on">앱·푸시</a>
    <a href="<?php echo LT_URL; ?>/adm/?tab=settings">설정</a>
    <a href="<?php echo LT_URL; ?>/adm/?tab=errors">오류 기록</a>
  </div>

  <div class="lt-grid c2">
    <div class="lt-card">
      <h2>푸시 키 <?php echo $sa ? '<span class="lt-badge green">연결됨</span>' : '<span class="lt-badge red">없음</span>'; ?></h2>
      <?php if ($sa) { ?><p class="lt-muted">Firebase 프로젝트: <b><?php echo lt_h($sa['project_id']); ?></b> · <?php echo lt_setting('fcm_sa') ? '여기에 붙여 넣은 키' : '서버 파일(/etc/leadtok)'; ?></p><?php } ?>
      <p class="lt-muted">Firebase 콘솔 → ⚙️ 프로젝트 설정 → <b>서비스 계정</b> → [새 비공개 키 생성]으로 받은 파일을 메모장으로 열어 내용을 통째로 붙여 넣어 주세요. 코디야 앱과 같은 Firebase 프로젝트의 키를 쓰면 돼요.</p>
      <form method="post" class="lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="sa">
        <textarea name="fcm_sa" rows="3" placeholder='{"type": "service_account", "project_id": ... } (비워 두고 저장하면 붙여 넣은 키를 지워요)'></textarea>
        <div class="lt-actions"><button class="lt-btn sm">저장</button></div>
      </form>
      <form method="post" style="margin-top:8px"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="test"><button class="lt-btn sm line">🔔 나에게 테스트 푸시</button></form>
      <p class="lt-muted" style="margin-top:10px">설치된 기기 <b><?php echo (int)$dev['c']; ?></b>대 · 로그인한 회원 <b><?php echo (int)$dev['m']; ?></b>명</p>
    </div>

    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ver">
      <h2>앱 버전 · 강제 업데이트</h2>
      <p class="lt-muted">최신 버전: <b><?php echo $latest['version'] !== '' ? 'v'.lt_h($latest['version']) : '아직 없음'; ?></b><?php echo $latest['date'] ? ' · '.lt_h($latest['date']) : ''; ?> (GitHub 자동 빌드 기준)
        · <a href="<?php echo LT_URL; ?>/app/" target="_blank">앱 받기 화면</a></p>
      <label>최소 버전 <span class="hint">(이보다 낮은 앱은 업데이트 안내)</span></label>
      <input type="text" name="app_min" value="<?php echo lt_h(lt_setting('app_min')); ?>" placeholder="예: 1.0.0">
      <label class="lt-sw-row"><span class="lt-sw"><input type="checkbox" name="app_force" value="1" <?php echo lt_setting('app_force') === '1' ? 'checked' : ''; ?>><i></i></span> 강제 업데이트 <span class="hint" style="font-weight:400">(최소 버전보다 낮으면 업데이트해야 쓸 수 있어요)</span></label>
      <label>업데이트 안내 문구</label>
      <textarea name="app_notes" rows="2" placeholder="예: 알림이 더 빨라졌어요"><?php echo lt_h(lt_setting('app_notes')); ?></textarea>
      <label>구글 플레이 주소 <span class="hint">(올린 뒤에 넣기)</span></label>
      <input type="text" name="app_store_url" value="<?php echo lt_h(lt_setting('app_store_url')); ?>" placeholder="https://play.google.com/store/apps/details?id=kr.leadtok.app">
      <?php $rules = lt_app_rules(); ?>
      <label>바깥 인터넷(크롬)으로 열 주소 <span class="hint">(한 줄에 하나 · 이 글자가 들어간 주소)</span></label>
      <textarea name="app_external" rows="3"><?php echo lt_h(implode("\n", $rules['external'])); ?></textarea>
      <label>파일로 받을 주소 <span class="hint">(한 줄에 하나 · 앱에서 저장·공유 창이 떠요)</span></label>
      <textarea name="app_download" rows="3"><?php echo lt_h(implode("\n", $rules['download'])); ?></textarea>
      <div class="lt-actions"><button class="lt-btn sm">저장</button></div>
      <p class="lt-muted">평소에는 강제 업데이트를 꺼 두세요. 알림 항목·문구는 웹에서 바뀌어서 앱 업데이트가 필요 없어요.</p>
    </form>
  </div>

  <form method="post" class="lt-card" id="types"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="types">
    <h2>푸시 항목</h2>
    <p class="lt-muted"><b>사용</b>을 켠 항목은 회원의 [알림 설정]에 켜진 상태로 보이고, 회원이 직접 끌 수 있어요. <b>관리자만</b>을 켜면 최고관리자에게만 가요. 여유 항목은 이름을 바꾸고 사용을 켜서 공지용으로 써요.</p>
    <div class="lt-scroll"><table class="lt-table pt-tbl">
      <tr><th class="num">순서</th><th class="grp">묶음</th><th>이름</th><th>설명</th><th class="ck">사용</th><th class="ck">관리자만</th></tr>
      <?php foreach ($types as $t) { $c = lt_h($t['code']); ?>
      <tr>
        <td class="num"><input type="text" name="t[<?php echo $c; ?>][sort]" value="<?php echo (int)$t['sort']; ?>"></td>
        <td class="grp"><input type="text" name="t[<?php echo $c; ?>][grp]" value="<?php echo lt_h($t['grp']); ?>"></td>
        <td><input type="text" name="t[<?php echo $c; ?>][title]" value="<?php echo lt_h($t['title']); ?>" title="코드: <?php echo $c; ?>"></td>
        <td><input type="text" name="t[<?php echo $c; ?>][descr]" value="<?php echo lt_h($t['descr']); ?>"></td>
        <?php foreach (['active', 'admin_only'] as $f) { ?>
        <td class="ck"><label class="lt-sw"><input type="checkbox" name="t[<?php echo $c; ?>][<?php echo $f; ?>]" value="1" <?php echo $t[$f] ? 'checked' : ''; ?>><i></i></label></td>
        <?php } ?>
      </tr>
      <?php } ?>
    </table></div>
    <div class="lt-actions"><button class="lt-btn">저장</button>
      <button class="lt-btn line" name="act" value="add" formnovalidate>+ 항목 추가</button></div>
  </form>

  <form method="post" class="lt-card lt-form" id="send" data-confirm-submit="이 항목을 켠 회원 모두에게 보낼까요?"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="send">
    <h2>공지 푸시 보내기</h2>
    <p class="lt-muted">고른 항목을 켜 둔 회원(앱 로그인)에게 보내요. 받은 알림함에도 남아요.</p>
    <label>항목</label>
    <select name="code"><?php foreach ($types as $t) if ($t['active'] && !$t['admin_only']) echo '<option value="'.lt_h($t['code']).'">'.lt_h($t['grp'].' · '.$t['title']).'</option>'; ?></select>
    <label>제목</label><input type="text" name="title" maxlength="80" placeholder="예: 📢 리드톡 새 기능 안내">
    <label>내용</label><textarea name="body" rows="2" maxlength="300"></textarea>
    <label>누르면 열 주소 <span class="hint">(선택 · 예: plan.php 또는 https://…)</span></label><input type="text" name="link">
    <div class="lt-actions"><button class="lt-btn">보내기</button></div>
  </form>
</div>
<?php lt_tail();

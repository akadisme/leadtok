<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$tab = lt_in('tab', 'ch');
if (!in_array($tab, ['ch', 'tpl', 'log'], true)) $tab = 'ch';
$back = function ($t, $extra = '') { return LT_URL.'/kakao.php?tab='.$t.$extra; };
if (lt_use_wt($lm)) { include __DIR__.'/kakao_wt.php'; exit; } // 딜러사(엠앤와이즈) 발송

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');

    if ($act === 'ch_token') {
        $sid = trim(lt_in('searchId')); $ph = preg_replace('/[^0-9]/', '', lt_in('phone'));
        $r = sol_channel_token($lm, $sid, $ph);
        if (!$r['ok']) lt_go($back('ch'), '인증번호 요청 실패: '.$r['msg'], 'err');
        set_session('lt_ch_req', json_encode(['s' => $sid, 'p' => $ph]));
        lt_go($back('ch'), '카카오톡 채널 관리자 휴대폰으로 인증번호를 보냈어요. 아래에 입력해 주세요.');
    }
    if ($act === 'ch_create') {
        $req = json_decode((string)get_session('lt_ch_req'), true);
        if (!$req) lt_go($back('ch'), '인증번호부터 요청해 주세요.', 'err');
        $r = sol_channel_create($lm, $req['s'], $req['p'], trim(lt_in('categoryCode')), trim(lt_in('token')));
        if (!$r['ok']) lt_go($back('ch'), '채널 연결 실패: '.$r['msg'], 'err');
        set_session('lt_ch_req', '');
        lt_go($back('ch'), '카카오톡 채널을 연결했어요! 이제 템플릿을 만들어 보세요.');
    }
    if ($act === 'ch_del') {
        $r = sol_channel_remove($lm, lt_in('channelId'));
        lt_go($back('ch'), $r['ok'] ? '채널 연결을 해제했어요.' : '실패: '.$r['msg'], $r['ok'] ? 'ok' : 'err');
    }
    if ($act === 'tpl_save') {
        $btns = [];
        $bt = (array)lt_in('btn_type', []); $bn = (array)lt_in('btn_name', []); $bm = (array)lt_in('btn_mo', []); $bp = (array)lt_in('btn_pc', []);
        foreach ($bt as $i => $t) {
            $name = trim($bn[$i] ?? ''); if (!$t || $name === '') continue;
            $b = ['buttonType' => $t, 'buttonName' => $name];
            if ($t === 'WL') { $b['linkMo'] = trim($bm[$i] ?? ''); if (trim($bp[$i] ?? '') !== '') $b['linkPc'] = trim($bp[$i]); }
            $btns[] = $b;
        }
        $emph = lt_in('emph') === 'TEXT' ? 'TEXT' : 'NONE';
        $data = [
            'name' => trim(lt_in('name')),
            'content' => str_replace("\r\n", "\n", lt_in('content')),
            'categoryCode' => trim(lt_in('categoryCode')),
            'messageType' => trim(lt_in('extra')) !== '' ? 'EX' : 'BA',
            'emphasizeType' => $emph,
            'securityFlag' => false,
            'buttons' => $btns,
        ];
        if ($emph === 'TEXT') { $data['emphasizeTitle'] = trim(lt_in('emTitle')); $data['emphasizeSubtitle'] = trim(lt_in('emSub')); }
        if (trim(lt_in('extra')) !== '') $data['extra'] = str_replace("\r\n", "\n", trim(lt_in('extra')));
        $tid = trim(lt_in('templateId'));
        if ($tid) $r = sol_template_update($lm, $tid, $data);
        else { $data['channelId'] = trim(lt_in('channelId')); $r = sol_template_create($lm, $data); $tid = $r['json']['templateId'] ?? ''; }
        if (!$r['ok']) lt_go($back('tpl', '&mode=edit&id='.urlencode((string)lt_in('templateId'))), '템플릿 저장 실패: '.$r['msg'], 'err');
        if (lt_in('inspect') && $tid) {
            $r2 = sol_template_inspect($lm, $tid);
            lt_go($back('tpl'), $r2['ok'] ? '저장하고 검수를 신청했어요. 보통 1~2 영업일 안에 결과가 나와요.' : '저장했지만 검수 신청 실패: '.$r2['msg'], $r2['ok'] ? 'ok' : 'err');
        }
        lt_go($back('tpl'), '템플릿을 저장했어요. 내용을 확인하고 [검수 신청]을 눌러 주세요.');
    }
    $tid = trim(lt_in('templateId'));
    if ($act === 'tpl_inspect') { $r = sol_template_inspect($lm, $tid); lt_go($back('tpl'), $r['ok'] ? '검수를 신청했어요.' : '실패: '.$r['msg'], $r['ok'] ? 'ok' : 'err'); }
    if ($act === 'tpl_cancel')  { $r = sol_template_inspect_cancel($lm, $tid); lt_go($back('tpl'), $r['ok'] ? '검수를 취소했어요. 이제 수정할 수 있어요.' : '실패: '.$r['msg'], $r['ok'] ? 'ok' : 'err'); }
    if ($act === 'tpl_hide' || $act === 'tpl_show') {
        $hid = array_values(array_filter((array)json_decode((string)($lm['hidden_tpls'] ?? ''), true)));
        $hid = array_values(array_diff($hid, [$tid]));
        if ($act === 'tpl_hide') $hid[] = $tid;
        sql_query("update lt_member set hidden_tpls='".lt_esc(json_encode($hid))."' where mb_id='{$mb}'");
        lt_go($back('tpl', $act === 'tpl_show' ? '&st=HIDDEN' : ''), $act === 'tpl_hide' ? '템플릿을 숨겼어요. [숨김] 탭에서 다시 꺼낼 수 있어요.' : '템플릿을 다시 보이게 했어요.');
    }
    if ($act === 'tpl_del')     { $r = sol_template_delete($lm, $tid); lt_go($back('tpl'), $r['ok'] ? '템플릿을 지웠어요.' : '실패: '.$r['msg'], $r['ok'] ? 'ok' : 'err'); }
}

$has_key = !empty($lm['solapi_key']) && !empty($lm['solapi_secret']);
lt_head('알림톡', 'kakao');
?>
<div class="lt-wrap">
  <h1 class="lt-h1">알림톡</h1>
  <p class="lt-desc">카카오톡 채널 연결과 템플릿 등록·검수, 발송 내역까지 여기서 한 번에 해요.</p>
  <div class="lt-tabs">
    <a href="?tab=ch" class="<?php echo $tab === 'ch' ? 'on' : ''; ?>">① 카카오 채널</a>
    <a href="?tab=tpl" class="<?php echo $tab === 'tpl' ? 'on' : ''; ?>">② 템플릿</a>
    <a href="?tab=log" class="<?php echo $tab === 'log' ? 'on' : ''; ?>">발송 내역</a>
  </div>

<?php if (!$has_key) { ?>
  <div class="lt-alert warn"><?php if (lt_show_key($lm)) { ?>먼저 <a href="<?php echo LT_URL; ?>/my.php">내 정보</a>에서 알림톡 API 키를 넣어 주세요.<?php } else echo lt_h(lt_key_hidden_msg()); ?></div>

<?php } elseif ($tab === 'ch') {
    $chs = sol_channels($lm);
    $cats = sol_channel_categories($lm);
    $req = json_decode((string)get_session('lt_ch_req'), true); ?>
  <div class="lt-card">
    <h2>연결된 카카오톡 채널</h2>
    <div class="lt-scroll"><table class="lt-table"><tr><th>검색용 아이디</th><th>채널 ID (pfId)</th><th>연결일</th><th></th></tr>
      <?php foreach ($chs as $c) { ?><tr><td><b><?php echo lt_h($c['searchId']); ?></b></td><td class="lt-muted"><?php echo lt_h($c['channelId']); ?></td>
        <td class="lt-muted"><?php echo lt_h(substr((string)($c['dateCreated'] ?? ''), 0, 10)); ?></td>
        <td><form method="post" data-confirm-submit="이 채널 연결을 해제할까요? 이 채널의 템플릿으로는 보낼 수 없게 돼요."><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_del">
          <input type="hidden" name="channelId" value="<?php echo lt_h($c['channelId']); ?>"><button class="lt-btn xs red">연결 해제</button></form></td></tr>
      <?php } if (!$chs) echo '<tr><td colspan="4" class="lt-muted">연결된 채널이 없어요.</td></tr>'; ?>
    </table></div>
  </div>
  <?php if ($chs) { ?>
  <div class="lt-alert info">카카오 채널이 연결되어 있어요. 이 채널로 알림톡을 보낼 수 있어요.
    다음은 <b>② 템플릿</b>에서 승인된 템플릿을 확인하고, <b>폼·발송 설정</b>에서 폼마다 템플릿과 받을 번호를 정하면 돼요.
    <a class="lt-btn xs" href="?tab=tpl">② 템플릿 보기 →</a> <a class="lt-btn xs line" href="<?php echo LT_URL; ?>/forms.php">폼·발송 설정 →</a></div>
  <details class="lt-card" <?php echo $req ? 'open' : ''; ?>>
    <summary style="cursor:pointer;font-weight:700">+ 다른 카카오 채널 추가하기 <span class="lt-muted">(채널이 하나 더 필요할 때만)</span></summary>
    <div style="margin-top:14px">
  <div class="lt-grid c2">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_token">
      <h2>새 채널 연결 · 1단계</h2>
      <label>채널 검색용 아이디 <span class="hint">(카카오톡 채널 관리자센터에 보이는 @아이디)</span></label>
      <input type="text" name="searchId" placeholder="@내채널" value="<?php echo lt_h($req['s'] ?? ''); ?>" required>
      <label>채널 관리자 휴대폰 번호</label>
      <input type="text" name="phone" placeholder="010-0000-0000" value="<?php echo lt_h($req['p'] ?? ''); ?>" required>
      <div class="lt-actions"><button class="lt-btn">인증번호 받기</button></div>
    </form>
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_create">
      <h2>2단계 · 인증하고 연결</h2>
      <label>카카오톡으로 받은 인증번호</label><input type="text" name="token" required <?php echo $req ? '' : 'disabled'; ?>>
      <label>업종(카테고리)</label>
      <select name="categoryCode" required <?php echo $req ? '' : 'disabled'; ?>><option value="">선택해 주세요</option>
        <?php foreach ($cats as $c) echo '<option value="'.lt_h($c['code']).'">'.lt_h($c['name']).'</option>'; ?></select>
      <div class="lt-actions"><button class="lt-btn" <?php echo $req ? '' : 'disabled'; ?>>채널 연결하기</button></div>
      <?php if (!$req) echo '<p class="lt-muted">1단계에서 인증번호를 먼저 받아 주세요.</p>'; ?>
    </form>
  </div>

    </div>
  </details>
  <?php } else { ?>
  <p class="lt-muted">아직 연결된 채널이 없어요. 아래 두 단계로 내 카카오톡 채널을 연결해 주세요.</p>
  <div class="lt-grid c2">
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_token">
      <h2>새 채널 연결 · 1단계</h2>
      <label>채널 검색용 아이디 <span class="hint">(카카오톡 채널 관리자센터에 보이는 @아이디)</span></label>
      <input type="text" name="searchId" placeholder="@내채널" value="<?php echo lt_h($req['s'] ?? ''); ?>" required>
      <label>채널 관리자 휴대폰 번호</label>
      <input type="text" name="phone" placeholder="010-0000-0000" value="<?php echo lt_h($req['p'] ?? ''); ?>" required>
      <div class="lt-actions"><button class="lt-btn">인증번호 받기</button></div>
    </form>
    <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="ch_create">
      <h2>2단계 · 인증하고 연결</h2>
      <label>카카오톡으로 받은 인증번호</label><input type="text" name="token" required <?php echo $req ? '' : 'disabled'; ?>>
      <label>업종(카테고리)</label>
      <select name="categoryCode" required <?php echo $req ? '' : 'disabled'; ?>><option value="">선택해 주세요</option>
        <?php foreach ($cats as $c) echo '<option value="'.lt_h($c['code']).'">'.lt_h($c['name']).'</option>'; ?></select>
      <div class="lt-actions"><button class="lt-btn" <?php echo $req ? '' : 'disabled'; ?>>채널 연결하기</button></div>
      <?php if (!$req) echo '<p class="lt-muted">1단계에서 인증번호를 먼저 받아 주세요.</p>'; ?>
    </form>
  </div>

  <?php } ?>

<?php } elseif ($tab === 'tpl') {
    $mode = lt_in('mode');
    if ($mode === 'new' || $mode === 'edit') {
        $t = $mode === 'edit' ? sol_template($lm, lt_in('id')) : null;
        $is_new = !$t;
        $copy_ch = '';
        if ($mode === 'new' && lt_in('copy')) { // 사본 만들기
            $src_t = sol_template($lm, lt_in('copy'));
            if ($src_t) {
                $copy_ch = $src_t['channelId'] ?? '';
                $t = $src_t; unset($t['templateId']); $t['name'] = ($src_t['name'] ?? '').' (사본)';
            }
        }
        $chs = sol_channels($lm);
        $cats = sol_template_categories($lm);
        $btns = $t['buttons'] ?? [];
        while (count($btns) < 5) $btns[] = ['buttonType' => '', 'buttonName' => '', 'linkMo' => '', 'linkPc' => '']; ?>
  <form method="post" class="lt-form"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="tpl_save">
    <input type="hidden" name="templateId" value="<?php echo lt_h($t['templateId'] ?? ''); ?>">
    <div class="lt-grid c2">
      <div class="lt-card">
        <h2><?php echo !$is_new ? '템플릿 수정' : ($copy_ch ? '사본으로 새 템플릿 만들기' : '새 템플릿 만들기'); ?></h2>
        <?php if ($copy_ch) echo '<p class="lt-alert info">기존 템플릿 내용을 그대로 가져왔어요. 고칠 부분만 바꾸고 저장하면 새 템플릿으로 검수를 신청해요.</p>'; ?>
        <?php if ($is_new) { ?>
        <label>보낼 카카오톡 채널</label>
        <select name="channelId" required><?php foreach ($chs as $c) echo '<option value="'.lt_h($c['channelId']).'" '.($copy_ch === $c['channelId'] ? 'selected' : '').'>'.lt_h($c['searchId']).'</option>'; ?></select>
        <?php if (!$chs) echo '<p class="lt-alert warn">먼저 <a href="?tab=ch">① 카카오 채널</a>을 연결해 주세요.</p>'; ?>
        <?php } ?>
        <label>템플릿 이름 <span class="hint">(나만 보는 이름)</span></label>
        <input type="text" name="name" required value="<?php echo lt_h($t['name'] ?? ''); ?>" placeholder="예: 상담 문의 알림">
        <label>카테고리</label>
        <select name="categoryCode" required><option value="">선택해 주세요</option>
          <?php foreach ($cats as $c) echo '<option value="'.lt_h($c['code']).'" '.(($t['categoryCode'] ?? '') === $c['code'] ? 'selected' : '').'>'.lt_h($c['name']).'</option>'; ?></select>
        <label>강조 제목</label>
        <select name="emph" id="emph" onchange="document.getElementById('emBox').style.display=this.value==='TEXT'?'':'none';pv()">
          <option value="NONE">사용 안 함</option><option value="TEXT" <?php echo ($t['emphasizeType'] ?? '') === 'TEXT' ? 'selected' : ''; ?>>강조 제목 사용</option></select>
        <div id="emBox" style="<?php echo ($t['emphasizeType'] ?? '') === 'TEXT' ? '' : 'display:none'; ?>">
          <label>보조 문구 <span class="hint">(제목 위 작은 글씨)</span></label><input type="text" name="emSub" id="emSub" oninput="pv()" value="<?php echo lt_h($t['emphasizeSubtitle'] ?? ''); ?>">
          <label>강조 제목</label><input type="text" name="emTitle" id="emTitle" oninput="pv()" value="<?php echo lt_h($t['emphasizeTitle'] ?? ''); ?>">
        </div>
        <label>본문 <span class="hint">· 바뀌는 곳은 #{이름}처럼 써요 (최대 1,000자)</span></label>
        <textarea name="content" id="tc" rows="12" required oninput="pv()" maxlength="1000"><?php echo lt_h($t['content'] ?? "📩 새 상담 문의가 도착했어요\n\n폼: #{폼이름}\n고객명: #{고객명}\n연락처: #{연락처}\n접수일시: #{접수일시}\n\n#{문의내용}"); ?></textarea>
        <p class="lt-muted">변수 이름은 자유롭게 정할 수 있어요. 폼 설정에서 각 변수에 어떤 값을 넣을지 고르게 돼요.</p>
        <label>부가 정보 <span class="hint">(선택 · 본문 아래 회색 글씨로 나와요. 예: 문의 전화번호, 안내 문구)</span></label>
        <textarea name="extra" id="tx" rows="3" oninput="pv()" maxlength="500"><?php echo lt_h($t['extra'] ?? ''); ?></textarea>

        <h3>버튼 <span class="lt-muted">(최대 5개)</span></h3>
        <?php foreach ($btns as $b) { ?>
        <div class="lt-row" style="margin-bottom:8px">
          <select name="btn_type[]" class="auto" style="width:130px" onchange="pv()">
            <option value="">없음</option>
            <?php foreach (['WL' => '웹링크', 'AC' => '채널 추가', 'BK' => '봇키워드', 'MD' => '메시지전달', 'DS' => '배송조회'] as $k => $v)
              echo '<option value="'.$k.'" '.(($b['buttonType'] ?? '') === $k ? 'selected' : '').'>'.$v.'</option>'; ?></select>
          <input type="text" name="btn_name[]" placeholder="버튼 이름" value="<?php echo lt_h($b['buttonName'] ?? ''); ?>" oninput="pv()">
          <input type="text" name="btn_mo[]" placeholder="모바일 링크 (웹링크만)" value="<?php echo lt_h($b['linkMo'] ?? ''); ?>">
          <input type="text" name="btn_pc[]" placeholder="PC 링크 (선택)" value="<?php echo lt_h($b['linkPc'] ?? ''); ?>">
        </div>
        <?php } ?>
        <label class="lt-toggle" style="margin-top:14px"><input type="checkbox" name="inspect" value="1" checked><span class="lt-toggle-ui"></span><span>저장하면서 바로 검수 신청하기</span></label>
        <div class="lt-actions"><button class="lt-btn">저장</button><a class="lt-btn gray" href="?tab=tpl">목록으로</a></div>
      </div>
      <div>
        <div class="lt-card"><h2>미리보기</h2>
          <div id="pvKK"></div></div>
        <div class="lt-card"><h2>검수 잘 받는 팁</h2>
          <ul class="lt-qa">
            <li>• 알림톡은 <b>정보성 메시지</b>만 가능해요. 할인·이벤트 같은 광고 문구는 반려돼요.</li>
            <li>• 문의를 남긴 고객 정보를 <b>담당자에게 알리는 용도</b>라고 분명히 써 주세요.</li>
            <li>• 변수만 있는 줄보다 "고객명: #{고객명}"처럼 설명을 붙이면 잘 통과돼요.</li>
            <li>• 반려되면 사유를 확인해 고친 뒤 다시 검수 신청하면 돼요.</li>
          </ul></div>
      </div>
    </div>
  </form>
  <script>
  function e(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
  var CHN = <?php $m = []; foreach ($chs as $c) $m[$c['channelId']] = $c['searchId']; echo json_encode((object)$m, JSON_UNESCAPED_UNICODE); ?>;
  var CUR_CH = <?php echo json_encode($t['channelId'] ?? '', JSON_UNESCAPED_UNICODE); ?>;
  function pv(){
    var chSel = document.querySelector('[name=channelId]'), ch = chSel ? chSel.value : CUR_CH;
    var btns = []; document.querySelectorAll('[name="btn_type[]"]').forEach(function(s,i){ var n=document.querySelectorAll('[name="btn_name[]"]')[i].value; if(s.value&&n) btns.push(n); });
    ltKakaoRender(document.getElementById('pvKK'), { ch: CHN[ch] || '채널명', emph: document.getElementById('emph').value==='TEXT',
      sub: document.getElementById('emSub').value, title: document.getElementById('emTitle').value,
      content: document.getElementById('tc').value, extra: document.getElementById('tx').value, buttons: btns });
  }
  var cs = document.querySelector('[name=channelId]'); if (cs) cs.addEventListener('change', pv);
  pv();
  </script>
<?php } else {
        $list = sol_templates($lm);
        $chname = [];
        foreach (sol_channels($lm) as $c) $chname[$c['channelId']] = $c['searchId'];
        $filter = lt_in('st');
        $hidden = array_filter((array)json_decode((string)($lm['hidden_tpls'] ?? ''), true)); ?>
  <div class="tl-wrap">
    <div class="lt-card tl-left">
      <div class="lt-row" style="justify-content:space-between;margin-bottom:12px">
        <h2 class="auto" style="margin:0">알림톡 템플릿</h2>
        <a class="lt-btn sm auto" href="?tab=tpl&mode=new">+ 템플릿 등록</a>
      </div>
      <input type="text" class="lt-input" id="tlSearch" placeholder="🔍 템플릿 이름 검색" style="margin-bottom:10px">
      <div class="lt-tabs" style="margin-bottom:10px">
        <?php foreach (['' => '전체', 'APPROVED' => '승인', 'INSPECTING' => '검수 중', 'PENDING' => '등록됨', 'REJECTED' => '반려', 'HIDDEN' => '숨김'] as $k => $v) { ?>
          <a href="?tab=tpl&st=<?php echo $k; ?>" class="<?php echo $filter === $k ? 'on' : ''; ?>"><?php echo $v; ?></a>
        <?php } ?>
      </div>
      <div class="tl-list" id="tlList">
      <?php $n = 0; $acts = ''; $kks = [];
      foreach ($list as $t) {
        $s = $t['status'] ?? '';
        $is_hidden = in_array($t['templateId'], $hidden, true);
        if ($filter === 'HIDDEN') { if (!$is_hidden) continue; }
        else { if ($is_hidden) continue; if ($filter && $s !== $filter) continue; }
        $col = ['APPROVED' => 'green', 'REJECTED' => 'red', 'INSPECTING' => 'blue'][$s] ?? 'gray';
        $last = ''; foreach (($t['comments'] ?? []) as $c) if (!empty($c['isAdmin']) && !empty($c['content'])) $last = $c['content'];
        $kks[] = ['ch' => $chname[$t['channelId'] ?? ''] ?? '채널명', 'emph' => ($t['emphasizeType'] ?? '') === 'TEXT',
                  'sub' => $t['emphasizeSubtitle'] ?? '', 'title' => $t['emphasizeTitle'] ?? '', 'content' => $t['content'] ?? '',
                  'extra' => $t['extra'] ?? '',
                  'buttons' => array_map(function ($b) { return $b['buttonName'] ?? ''; }, $t['buttons'] ?? [])];
        $date = str_replace('-', '.', substr((string)($t['dateCreated'] ?? ''), 0, 10)); ?>
        <div class="tl-item" data-i="<?php echo $n; ?>" data-name="<?php echo lt_h(mb_strtolower($t['name'])); ?>">
          <span class="tl-ic">📄</span>
          <span class="tl-body"><b><?php echo lt_h($t['name']); ?></b>
            <span class="lt-muted"><?php echo lt_h($date); ?> <span class="lt-badge <?php echo $col; ?>"><?php echo lt_h(sol_status_label($s)); ?></span></span></span>
          <span class="tl-ch"><?php echo lt_h($chname[$t['channelId'] ?? ''] ?? ''); ?></span>
          <span class="tl-more" title="더보기">⋮
            <span class="tl-menu">
              <a href="?tab=tpl&mode=new&copy=<?php echo urlencode($t['templateId']); ?>">📄 사본 만들기</a>
              <button type="button" data-copy="<?php echo lt_h($t['templateId']); ?>">🆔 템플릿 ID 복사</button>
              <button type="button" data-copy="<?php echo lt_h($t['channelId'] ?? ''); ?>">🆔 채널 ID 복사</button>
              <button type="button" data-post="<?php echo $is_hidden ? 'tpl_show' : 'tpl_hide'; ?>" data-id="<?php echo lt_h($t['templateId']); ?>"><?php echo $is_hidden ? '👁 다시 보이기' : '🙈 템플릿 숨기기'; ?></button>
            </span>
          </span>
        </div>
        <?php
        ob_start(); ?>
        <div class="tl-act" id="tlAct<?php echo $n; ?>" style="display:none">
          <div class="lt-muted" style="margin-bottom:8px">템플릿 ID <?php echo lt_h($t['templateId']); ?> · 변수: <?php echo lt_h(implode(', ', sol_template_all_vars($t)) ?: '없음'); ?></div>
          <?php if ($s === 'REJECTED' && $last) echo '<div class="lt-alert err">반려 사유: '.lt_h($last).'</div>'; ?>
          <div class="lt-row" style="gap:6px;justify-content:center">
            <?php if (in_array($s, ['PENDING', 'REJECTED'], true)) { ?>
              <a class="lt-btn xs line auto" href="?tab=tpl&mode=edit&id=<?php echo urlencode($t['templateId']); ?>">수정</a>
              <form method="post" class="auto"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="tpl_inspect"><input type="hidden" name="templateId" value="<?php echo lt_h($t['templateId']); ?>"><button class="lt-btn xs">검수 신청</button></form>
            <?php } elseif ($s === 'INSPECTING') { ?>
              <form method="post" class="auto"><?php echo lt_token_field(); ?><input type="hidden" name="act" value="tpl_cancel"><input type="hidden" name="templateId" value="<?php echo lt_h($t['templateId']); ?>"><button class="lt-btn xs gray">검수 취소</button></form>
            <?php } ?>
            <form method="post" class="auto" data-confirm-submit="템플릿을 지울까요? 이 템플릿을 쓰는 폼은 발송이 멈춰요."><?php echo lt_token_field(); ?><input type="hidden" name="act" value="tpl_del"><input type="hidden" name="templateId" value="<?php echo lt_h($t['templateId']); ?>"><button class="lt-btn xs red">삭제</button></form>
          </div>
        </div>
        <?php $acts .= ob_get_clean(); $n++;
      } ?>
      <form method="post" id="tlPost" style="display:none"><?php echo lt_token_field(); ?><input type="hidden" name="act"><input type="hidden" name="templateId"></form>
      <?php if (!$n) echo '<p class="lt-muted">'.($filter === 'HIDDEN' ? '숨긴 템플릿이 없어요.' : ($filter ? '이 상태의 템플릿이 없어요.' : '아직 템플릿이 없어요. [+ 템플릿 등록]으로 만들어 보세요.')).'</p>'; ?>
      </div>
    </div>
    <div class="tl-right">
      <div class="lt-card" style="position:sticky;top:80px">
        <h2>템플릿 미리보기</h2>
        <div id="tlPv" style="display:flex;justify-content:center"><p class="lt-muted">왼쪽에서 템플릿을 골라 주세요.</p></div>
        <div style="margin-top:14px"><?php echo $acts; ?></div>
      </div>
    </div>
  </div>
  <script>
  var TLKK = <?php echo json_encode($kks, JSON_UNESCAPED_UNICODE); ?>;
  function tlPick(i){
    document.querySelectorAll('.tl-item').forEach(function(x){ x.classList.toggle('on', +x.dataset.i===i); });
    document.querySelectorAll('.tl-act').forEach(function(x){ x.style.display = x.id==='tlAct'+i ? '' : 'none'; });
    if (TLKK[i]) ltKakaoRender(document.getElementById('tlPv'), TLKK[i]);
  }
  document.querySelectorAll('.tl-item').forEach(function(x){ x.addEventListener('click', function(e){
    if (e.target.closest('.tl-menu a')) return;           // 사본 만들기 링크는 그대로 이동
    e.preventDefault();
    var more = e.target.closest('.tl-more'), btn = e.target.closest('.tl-menu button');
    if (btn) {
      if (btn.dataset.copy) { navigator.clipboard.writeText(btn.dataset.copy); btn.textContent = '✅ 복사했어요'; }
      if (btn.dataset.post) { var f = document.getElementById('tlPost'); f.act.value = btn.dataset.post; f.templateId.value = btn.dataset.id; f.submit(); }
      return;
    }
    if (more) { var open = more.classList.contains('open'); document.querySelectorAll('.tl-more.open').forEach(function(m){ m.classList.remove('open'); }); if (!open) more.classList.add('open'); return; }
    tlPick(+x.dataset.i);
  }); });
  document.addEventListener('click', function(e){ if (!e.target.closest('.tl-more')) document.querySelectorAll('.tl-more.open').forEach(function(m){ m.classList.remove('open'); }); });
  document.getElementById('tlSearch').addEventListener('input', function(){
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('.tl-item').forEach(function(x){ x.style.display = !q || x.dataset.name.indexOf(q) !== -1 ? '' : 'none'; });
  });
  if (TLKK.length) tlPick(0);
  </script>
<?php }
} elseif ($tab === 'log') {
    $r = sql_query("select g.*, l.name lname from lt_send_log g left join lt_lead l on l.id=g.lead_id where g.mb_id='{$mb}' order by g.id desc limit 200"); ?>
  <div class="lt-card"><h2>최근 발송 내역 <span class="lt-muted">(200건)</span></h2>
    <p class="lt-muted">여기서 '접수'는 발송 서비스가 알림톡을 받았다는 뜻이에요. 최종 도착 결과는 사용 중인 발송 서비스의 메시지 기록에서 볼 수 있어요.</p>
    <div class="lt-scroll"><table class="lt-table"><tr><th>시간</th><th>고객</th><th>받는 사람</th><th>결과</th></tr>
    <?php $n = 0; while ($g = sql_fetch_array($r)) { $n++; ?>
      <tr><td><?php echo substr($g['created_at'], 5, 11); ?></td><td><?php echo lt_h($g['lname']); ?></td>
        <td><?php echo lt_h($g['who']); ?> <span class="lt-muted"><?php echo lt_phone_fmt($g['to_phone']); ?></span></td>
        <td><?php echo $g['ok'] ? '<span class="lt-badge green">접수</span>' : '<span class="lt-badge red">실패</span> <span class="lt-muted">'.lt_h($g['message']).'</span>'; ?></td></tr>
    <?php } if (!$n) echo '<tr><td colspan="4" class="lt-muted">발송 내역이 없어요.</td></tr>'; ?>
    </table></div></div>
<?php } ?>
</div>
<?php lt_tail();

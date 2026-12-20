<?php
/** 리드톡 채팅 고객센터 - 상담원 화면 (코디야 상담원 화면을 그대로 옮김 · PC·휴대폰 공용) */
include_once(dirname(__DIR__).'/_common.php');
if (!$is_member) goto_url(G5_BBS_URL.'/login.php?url='.urlencode('/lt/adm/chat.php'));
function cd_in($k) { $v = isset($_POST[$k]) ? $_POST[$k] : (isset($_GET[$k]) ? $_GET[$k] : ''); return is_array($v) ? '' : trim(stripslashes((string)$v)); }
function cd_h($s) { return lt_h($s); }
function cd_esc($s) { return lt_esc($s); }
function cd_tip($html, $pos = '') { return '<span class="cha-tip'.($pos === 'r' ? ' r' : '').'" tabindex="0">?<span>'.$html.'</span></span>'; }
cd_chat_db();
if (!cd_chat_is_agent($member['mb_id'])) alert('상담원만 볼 수 있어요.', LT_URL.'/');
$is_super = ($is_admin === 'super');
$w = cd_in('w');
$F = $g5['cd_chat_faq_table']; $A = $g5['cd_chat_agent_table'];

/* ---------- 저장 (자주 묻는 질문 · 상담원 · 시간) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && cd_in('act') === 'faq_img') { // [v263] 답변에 넣을 사진 올리기 (화면 열 때 받은 열쇠로 확인 · 저장 토큰은 그대로 둬요)
    header('Content-Type: application/json; charset=utf-8');
    $k = (string)get_session('ss_faq_up');
    if ($k === '' || (string)($_POST['k'] ?? '') !== $k) { echo json_encode(array('ok' => 0, 'msg' => '화면을 새로고침한 뒤 다시 올려 주세요.')); exit; }
    $f = isset($_FILES['img']) ? $_FILES['img'] : null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { echo json_encode(array('ok' => 0, 'msg' => '사진을 올리지 못했어요.')); exit; }
    if ($f['size'] > 15 * 1024 * 1024) { echo json_encode(array('ok' => 0, 'msg' => '15MB 이하 사진만 올릴 수 있어요.')); exit; }
    $info = @getimagesize($f['tmp_name']); $exts = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp');
    if (!$info || !isset($exts[$info[2]])) { echo json_encode(array('ok' => 0, 'msg' => '사진 파일(jpg · png · gif · webp)만 올릴 수 있어요.')); exit; }
    $dir = G5_DATA_PATH.'/chat_faq'; if (!is_dir($dir)) @mkdir($dir, 0755, true); if (!is_file($dir.'/index.php')) @file_put_contents($dir.'/index.php', '');
    $base = date('Ymd').'_'.bin2hex(random_bytes(6)); $ext = $exts[$info[2]]; $ok = false;
    if ($info[2] !== IMAGETYPE_GIF && $info[0] > 1200 && function_exists('imagecreatetruecolor')) { // 큰 사진은 가로 1200px 로 줄여요 (빨리 떠요)
        $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
        if ($im) {
            $W = 1200; $H = (int)round($info[1] * $W / $info[0]); $o = imagecreatetruecolor($W, $H);
            if ($ext === 'png') { imagealphablending($o, false); imagesavealpha($o, true); } else imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255));
            imagecopyresampled($o, $im, 0, 0, 0, 0, $W, $H, $info[0], $info[1]);
            if ($ext === 'png') $ok = imagepng($o, $dir.'/'.$base.'.png', 7); else { $ext = 'jpg'; $ok = imagejpeg($o, $dir.'/'.$base.'.jpg', 86); }
            imagedestroy($o); imagedestroy($im);
        }
    }
    if (!$ok) $ok = move_uploaded_file($f['tmp_name'], $dir.'/'.$base.'.'.$ext);
    if (!$ok) { echo json_encode(array('ok' => 0, 'msg' => '저장하지 못했어요.')); exit; }
    @chmod($dir.'/'.$base.'.'.$ext, 0644);
    echo json_encode(array('ok' => 1, 'url' => G5_DATA_URL.'/chat_faq/'.$base.'.'.$ext), JSON_UNESCAPED_SLASHES); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $act = cd_in('act');
    if ($act === 'faq_save') {
        $id = (int)cd_in('fq_id'); $q = cd_clean(cd_in('fq_q'), 100); $a = cd_clean(isset($_POST['fq_a']) ? (string)$_POST['fq_a'] : '', 3000);
        if ($q === '' || $a === '') alert('질문과 답변을 적어주세요.');
        $set = " fq_q = '".cd_esc($q)."', fq_a = '".cd_esc($a)."', fq_use = '".(cd_in('fq_use') === '1' ? 1 : 0)."' ";
        if ($id) sql_query(" update $F set $set where fq_id = '$id' ");
        else { $o = sql_fetch(" select ifnull(max(fq_order),0)+1 o from $F "); sql_query(" insert into $F set $set, fq_order = '".(int)$o['o']."' "); }
        goto_url('?w=faq&saved=1');
    }
    if ($act === 'faq_del') { sql_query(" delete from $F where fq_id = '".(int)cd_in('fq_id')."' "); goto_url('?w=faq'); }
    if ($act === 'faq_up' || $act === 'faq_down') {
        $ids = array(); $res = sql_query(" select fq_id from $F order by fq_order, fq_id "); while ($r = sql_fetch_array($res)) $ids[] = (int)$r['fq_id'];
        $i = array_search((int)cd_in('fq_id'), $ids, true);
        $j = $act === 'faq_up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) { $t = $ids[$i]; $ids[$i] = $ids[$j]; $ids[$j] = $t; }
        foreach ($ids as $k => $id) sql_query(" update $F set fq_order = '".($k + 1)."' where fq_id = '$id' ");
        goto_url('?w=faq');
    }
    if (!$is_super) alert('최고관리자만 바꿀 수 있어요.');
    if ($act === 'agent_add') {
        $id = cd_in('mb'); $m = get_member($id, 'mb_id');
        if (empty($m['mb_id'])) alert('그 아이디의 회원이 없어요. 상담원도 리드톡에 먼저 가입해야 해요.');
        sql_query(" insert ignore into $A set mb_id = '".cd_esc($m['mb_id'])."', ag_created = '".G5_TIME_YMDHIS."' ");
        goto_url('?w=agent&saved=1');
    }
    if ($act === 'agent_del') {
        if (cd_in('mb') === $config['cf_admin']) alert('최고관리자는 뺄 수 없어요.');
        sql_query(" delete from $A where mb_id = '".cd_esc(cd_in('mb'))."' ");
        goto_url('?w=agent');
    }
    if ($act === 'set_save') {
        $days = isset($_POST['days']) && is_array($_POST['days']) ? array_values(array_intersect(array_map('strval', $_POST['days']), array('1','2','3','4','5','6','7'))) : array();
        $from = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', cd_in('from')) ? cd_in('from') : '10:00';
        $to = preg_match('/^([01]\d|2[0-4]):[0-5]\d$/', cd_in('to')) ? cd_in('to') : '18:00';
        if ($to <= $from) alert('끝나는 시간이 시작 시간보다 늦어야 해요.');
        cd_chat_cfg_set('chat_on', cd_in('on') === '1' ? '1' : '0');
        cd_chat_cfg_set('chat_name', cd_clean(cd_in('name'), 30) ?: '리드톡 고객센터');
        cd_chat_cfg_set('chat_days', implode(',', $days));
        cd_chat_cfg_set('chat_from', $from); cd_chat_cfg_set('chat_to', $to);
        cd_chat_cfg_set('chat_welcome', cd_clean(isset($_POST['welcome']) ? (string)$_POST['welcome'] : '', 500));
        cd_chat_cfg_set('chat_off', cd_clean(isset($_POST['off']) ? (string)$_POST['off'] : '', 500));
        goto_url('?w=set&saved=1');
    }
}
$token = get_token();
if (!get_session('ss_faq_up')) set_session('ss_faq_up', md5(uniqid('', true).mt_rand())); // [v263] 사진 올리기 열쇠

lt_head('고객센터 채팅', 'adm');
echo '<link rel="stylesheet" href="'.LT_URL.'/adm/chat_admin.css?v='.@filemtime(__DIR__.'/chat_admin.css').'">';
echo '<div class="lt-wrap">';
if ($is_super) echo '<div class="lt-tabs" style="margin-bottom:14px"><a href="'.LT_URL.'/adm/?tab=members">회원</a><a href="'.LT_URL.'/adm/?tab=orders">입금 신청</a><a href="'.LT_URL.'/adm/chat.php" class="on">고객센터 채팅</a><a href="'.LT_URL.'/adm/push.php">앱·푸시</a><a href="'.LT_URL.'/adm/?tab=settings">설정</a><a href="'.LT_URL.'/adm/?tab=errors">오류 기록</a></div>';
$tabs = array('' => '상담', 'faq' => '자주 묻는 질문', 'agent' => '상담원', 'set' => '상담 시간 · 문구');
?>
<div class="ca-head">
    <div><h2 class="ca-h2">고객센터 채팅</h2>
    <p class="ca-sub">답변은 <b><?php echo cd_h(cd_chat_cfg('chat_name')) ?></b> 이름으로 나가요 · 상담 시간 <?php echo cd_h(cd_chat_hours_text()) ?>
        <?php echo cd_chat_is_open() ? '<span class="cha-on">지금 상담 중</span>' : '<span class="cha-off">지금은 상담 시간 아님</span>' ?></p></div>
</div>
<div class="cha-tabs">
    <?php foreach ($tabs as $k => $t) { if (($k === 'agent' || $k === 'set') && !$is_super) continue; ?>
    <a href="?w=<?php echo $k ?>" class="<?php echo $w === $k ? 'on' : '' ?>"><?php echo $t ?><?php if ($k === '') { $n = cd_chat_need_count(); echo $n ? ' <b class="cha-n" id="chaNeedTab">'.$n.'</b>' : ' <b class="cha-n" id="chaNeedTab" hidden></b>'; } ?></a>
    <?php } ?>
</div>
<?php if (cd_in('saved') === '1') { ?><div class="lt-alert ok">✅ 저장했어요.</div><?php } ?>

<?php /* ================= 상담 ================= */ if ($w === '') { ?>
<div class="cha" id="cha">
    <div class="cha-list">
        <div class="cha-filter">
            <button type="button" data-f="need" class="on">답변 필요</button><button type="button" data-f="all">전체</button>
            <input type="search" id="chaQ" placeholder="이름·번호·내용">
        </div>
        <div class="cha-rooms" id="chaRooms"><p class="cha-none">불러오는 중…</p></div>
        <div class="cha-alarm">
            <button type="button" id="chaNoti" class="cd-btn cd-btn-soft">🔔 이 PC에서 알림 받기</button>
            <?php echo cd_tip('이 화면을 열어 두면 새 문의가 올 때 <b>소리</b>와 <b>알림</b>이 떠요.<br>리드톡 앱이 나오면 관리자·상담원 휴대폰으로 <b>앱 푸시</b>가 바로 가요. (상담 시간이 아니어도 알림은 가요)', 'r') ?>
        </div>
    </div>
    <div class="cha-room" id="chaRoom">
        <div class="cha-empty"><i>💬</i><p>왼쪽에서 대화를 고르세요.</p></div>
    </div>
</div>
<script>
(function () {
    var API = <?php echo json_encode(LT_URL.'/adm/chat_api.php') ?>, FAQ = <?php
        $fa = array(); $res = sql_query(" select fq_q, fq_a from $F where fq_use = 1 order by fq_order, fq_id "); while ($r = sql_fetch_array($res)) $fa[] = array('q' => $r['fq_q'], 'a' => $r['fq_a']);
        echo json_encode($fa, JSON_UNESCAPED_UNICODE) ?>;
    var S = { f: 'need', q: '', rm: <?php echo (int)cd_in('rm') ?>, last: 0, maxUser: -1, timer: null, busy: false };
    var roomsEl = document.getElementById('chaRooms'), roomEl = document.getElementById('chaRoom'), wrap = document.getElementById('cha');
    function post(d) { var fd = new FormData(); for (var k in d) fd.append(k, d[k]); return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fmt(s) { return esc(s).replace(/(https?:\/\/[^\s<]+)/g, function (u) { return /\/data\/chat_faq\/[\w.-]+\.(jpe?g|png|gif|webp)$/i.test(u) ? '<a href="' + u + '" target="_blank" rel="noopener"><img src="' + u + '" alt="" loading="lazy" style="display:block;max-width:100%;max-height:360px;border-radius:10px;margin:6px 0"></a>' : '<a href="' + u + '" target="_blank" rel="noopener">' + u + '</a>'; }).replace(/\n/g, '<br>'); } // [v263] 사진
    function beep() { try { var a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain(); o.connect(g); g.connect(a.destination); o.frequency.value = 880; g.gain.value = .08; o.start(); setTimeout(function () { o.frequency.value = 1175; }, 140); setTimeout(function () { o.stop(); a.close(); }, 320); } catch (e) {} }
    function notify(t) { beep(); try { if (window.Notification && Notification.permission === 'granted') new Notification('💬 새 문의가 왔어요', { body: t || '고객센터 채팅을 확인하세요.' }); } catch (e) {} }
    var nb = document.getElementById('chaNoti');
    if (window.Notification && Notification.permission === 'granted') nb.textContent = '🔔 이 PC 알림 켜짐';
    nb.onclick = function () { beep(); if (!window.Notification) { alert('이 브라우저는 알림을 지원하지 않아요. 화면을 열어 두면 소리로 알려드려요.'); return; } Notification.requestPermission().then(function (p) { nb.textContent = p === 'granted' ? '🔔 이 PC 알림 켜짐' : '🔕 알림이 막혀 있어요 (주소창 자물쇠에서 허용)'; }); };

    function list() {
        return post({ act: 'list', f: S.f, q: S.q }).then(function (j) {
            if (!j.ok) return;
            var tab = document.getElementById('chaNeedTab'); if (tab) { tab.hidden = !j.need; tab.textContent = j.need; }
            if (S.maxUser >= 0 && j.max > S.maxUser) { var top = j.rooms[0]; notify(top ? top.name + ': ' + top.last : ''); }
            S.maxUser = j.max;
            if (!j.rooms.length) { roomsEl.innerHTML = '<p class="cha-none">' + (S.f === 'need' ? '답변할 문의가 없어요 👍' : '아직 문의가 없어요.') + '</p>'; return; }
            roomsEl.innerHTML = j.rooms.map(function (r) {
                return '<a href="#" data-rm="' + r.id + '" class="cha-r' + (r.id === S.rm ? ' on' : '') + (r.need ? ' need' : '') + '"><b>' + esc(r.name) + (r.guest ? ' <small>비회원</small>' : '') + '</b><span>' + esc(r.last) + '</span><em>' + esc(r.at) + '</em></a>';
            }).join('');
        });
    }
    roomsEl.addEventListener('click', function (e) { var a = e.target.closest('[data-rm]'); if (!a) return; e.preventDefault(); openRoom(+a.dataset.rm); });
    document.querySelectorAll('.cha-filter button').forEach(function (b) { b.onclick = function () { document.querySelectorAll('.cha-filter button').forEach(function (x) { x.classList.remove('on'); }); b.classList.add('on'); S.f = b.dataset.f; list(); }; });
    var qt; document.getElementById('chaQ').addEventListener('input', function (e) { clearTimeout(qt); qt = setTimeout(function () { S.q = e.target.value; list(); }, 300); });

    function bubble(m) {
        if (roomEl.querySelector('[data-id="' + m.id + '"]')) return;
        var cls = m.from === 'admin' ? 'ag' : (m.from === 'bot' ? 'bot' : (m.from === 'faq' ? 'faq' : 'us'));
        var who = m.from === 'admin' ? '상담 · ' + m.by : (m.from === 'bot' ? '자동 안내' : (m.from === 'faq' ? '자주 묻는 질문 누름' : ''));
        var d = document.createElement('div'); d.className = 'cha-m ' + cls; d.dataset.id = m.id;
        d.innerHTML = (who ? '<span class="cha-who">' + esc(who) + '</span>' : '') + '<div class="cha-b">' + fmt(m.text) + '</div><span class="cha-at">' + esc(m.at) + '</span>';
        roomEl.querySelector('.cha-msgs').appendChild(d);
        if (m.id > S.last) S.last = m.id;
    }
    function scroll() { var b = roomEl.querySelector('.cha-msgs'); if (b) b.scrollTop = b.scrollHeight; }
    function openRoom(id) {
        S.rm = id; S.last = 0; wrap.classList.add('show-room');
        roomsEl.querySelectorAll('.cha-r').forEach(function (a) { a.classList.toggle('on', +a.dataset.rm === id); });
        roomEl.innerHTML = '<div class="cha-empty"><p>불러오는 중…</p></div>';
        post({ act: 'room', rm: id }).then(function (j) {
            if (!j.ok) { roomEl.innerHTML = '<div class="cha-empty"><p>' + esc(j.msg) + '</p></div>'; return; }
            var r = j.room;
            roomEl.innerHTML =
                '<div class="cha-rh"><button type="button" class="cha-back" aria-label="목록">‹</button><div><b>' + esc(r.name) + '</b>' + (r.guest ? ' <small>비회원</small>' : '') + '</div>' +
                (j.hp ? '<a class="cd-btn cd-btn-line" href="tel:' + esc(j.hp) + '">📞 전화</a>' : '') +
                '<button type="button" class="cd-btn cd-btn-line cha-done">처리 완료</button><button type="button" class="cd-btn cd-btn-line cha-info-btn">정보</button><button type="button" class="cd-btn cd-btn-line ca-danger cha-del" title="상담 지우기">🗑</button></div>' +
                '<div class="cha-body"><div class="cha-msgs"></div><aside class="cha-info"><h4>고객 정보</h4><table>' + j.info.map(function (x) { return '<tr><th>' + esc(x[0]) + '</th><td>' + esc(x[1]) + '</td></tr>'; }).join('') + '</table></aside></div>' +
                '<div class="cha-quick"><select><option value="">⚡ 자주 쓰는 답변 넣기</option>' + FAQ.map(function (f, i) { return '<option value="' + i + '">' + esc(f.q) + '</option>'; }).join('') + '</select></div>' +
                '<form class="cha-send"><textarea rows="2" placeholder="' + esc(<?php echo json_encode(cd_chat_cfg('chat_name'), JSON_UNESCAPED_UNICODE) ?>) + ' 이름으로 답변해요 (Enter 보내기 · Shift+Enter 줄바꿈)"></textarea><button type="submit" class="cd-btn cd-btn-main">보내기</button></form>';
            j.msgs.forEach(bubble); scroll();
            var ta = roomEl.querySelector('textarea');
            roomEl.querySelector('.cha-back').onclick = function () { wrap.classList.remove('show-room'); };
            roomEl.querySelector('.cha-info-btn').onclick = function () { roomEl.querySelector('.cha-info').classList.toggle('open'); };
            roomEl.querySelector('.cha-del').onclick = function () { if (!confirm('이 상담을 지울까요?\n대화 내용이 모두 지워지고 되돌릴 수 없어요.')) return; post({ act: 'del', rm: id }).then(function () { S.rm = 0; wrap.classList.remove('show-room'); roomEl.innerHTML = '<div class="cha-empty"><p>상담을 지웠어요.</p></div>'; list(); }); };
            roomEl.querySelector('.cha-done').onclick = function () { post({ act: 'done', rm: id }).then(function () { list(); }); };
            roomEl.querySelector('.cha-quick select').onchange = function () { var f = FAQ[this.value]; if (f) { ta.value = (ta.value ? ta.value + '\n' : '') + f.a; ta.focus(); } this.value = ''; };
            ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.innerWidth > 700) { e.preventDefault(); send(); } });
            roomEl.querySelector('.cha-send').addEventListener('submit', function (e) { e.preventDefault(); send(); });
            function send() {
                var t = ta.value.trim(); if (!t || S.busy) return; S.busy = true;
                post({ act: 'send', rm: id, text: t, after: S.last }).then(function (k) { S.busy = false; if (!k.ok) { alert(k.msg || '보내지 못했어요.'); return; } ta.value = ''; k.msgs.forEach(bubble); scroll(); list(); }, function () { S.busy = false; alert('보내지 못했어요.'); });
            }
            if (window.innerWidth > 700) ta.focus();
        });
    }
    function tick() {
        list();
        if (S.rm && roomEl.querySelector('.cha-msgs')) post({ act: 'poll', rm: S.rm, after: S.last }).then(function (j) { if (j.ok && j.msgs.length) { j.msgs.forEach(bubble); scroll(); } });
    }
    list().then(function () { if (S.rm) openRoom(S.rm); });
    setInterval(tick, 5000);
})();
</script>

<?php /* ================= 자주 묻는 질문 ================= */ } else if ($w === 'faq') {
    $edit = (int)cd_in('fq_id') ? sql_fetch(" select * from $F where fq_id = '".(int)cd_in('fq_id')."' ") : array();
    $rows = array(); $res = sql_query(" select * from $F order by fq_order, fq_id "); while ($r = sql_fetch_array($res)) $rows[] = $r;
?>
<div class="cd-card" id="faqAdd">
    <h3 class="ca-h3"><?php echo $edit ? '질문 고치기' : '질문 추가' ?> <?php echo cd_tip('고객이 💬 상담 창을 열면 이 질문들이 버튼으로 떠요. 누르면 적어 둔 답변이 <b>바로</b> 나와서, 상담원 없이도 해결돼요.<br><br>상담 화면의 <b>[⚡ 자주 쓰는 답변 넣기]</b>에서도 이 답변을 골라 바로 보낼 수 있어요.') ?></h3>
    <form method="post" class="cha-faq-form">
        <input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="faq_save"><input type="hidden" name="fq_id" value="<?php echo $edit ? (int)$edit['fq_id'] : 0 ?>">
        <input class="ca-input" name="fq_q" maxlength="100" placeholder="질문 (예: 요금제를 바꾸고 싶어요)" value="<?php echo $edit ? cd_h($edit['fq_q']) : '' ?>" required>
        <textarea class="ca-input" name="fq_a" id="fqA" rows="6" placeholder="답변 (줄바꿈 그대로 보여요. 주소를 넣으면 눌러서 열 수 있어요 · [🖼 사진 넣기]로 사진도 넣을 수 있어요)" required><?php echo $edit ? cd_h($edit['fq_a']) : '' ?></textarea>
        <div class="fq-img-bar"><button type="button" class="cd-btn cd-btn-line" id="fqImgBtn">🖼 사진 넣기</button><input type="file" id="fqImgF" accept="image/*" multiple hidden><small>사진은 답변 속 사진 주소 줄 자리에 보여요 · 지우려면 아래 사진의 ✕</small></div>
        <div class="fq-img-pv" id="fqImgPv"></div>
        <label class="wk-inline"><input type="checkbox" name="fq_use" value="1" <?php echo (!$edit || $edit['fq_use']) ? 'checked' : '' ?>> 고객에게 보이기</label>
        <div><button class="cd-btn cd-btn-main">저장</button><?php if ($edit) { ?> <a class="cd-btn cd-btn-line" href="?w=faq">새로 추가하기</a><?php } ?></div>
    </form>
</div>
<div class="cd-card">
    <h3 class="ca-h3" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">질문 목록 <small>(위에 있을수록 먼저 보여요 · 많이 눌린 순서 참고)</small><a class="cd-btn cd-btn-main" href="?w=faq#faqAdd" style="margin-left:auto">➕ 질문 추가하기</a></h3>
    <?php foreach ($rows as $r) { ?>
    <div class="cha-fq<?php echo $r['fq_use'] ? '' : ' off' ?>">
        <div class="cha-fq-t"><b><?php echo cd_h($r['fq_q']) ?></b><?php echo $r['fq_use'] ? '' : ' <small>숨김</small>' ?><span><?php echo cd_h(mb_substr(preg_replace('/\s+/u', ' ', preg_replace('#https?://\S+/data/chat_faq/\S+#', '🖼', $r['fq_a'])), 0, 90, 'UTF-8')) ?>…</span><em>👆 <?php echo number_format($r['fq_hits']) ?>번 눌림</em></div>
        <div class="cha-fq-b">
            <form method="post"><input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="faq_up"><input type="hidden" name="fq_id" value="<?php echo (int)$r['fq_id'] ?>"><button class="cd-btn cd-btn-line" title="위로">▲</button></form>
            <form method="post"><input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="faq_down"><input type="hidden" name="fq_id" value="<?php echo (int)$r['fq_id'] ?>"><button class="cd-btn cd-btn-line" title="아래로">▼</button></form>
            <a class="cd-btn cd-btn-soft" href="?w=faq&amp;fq_id=<?php echo (int)$r['fq_id'] ?>">고치기</a>
            <form method="post" onsubmit="return confirm('이 질문을 지울까요?')"><input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="faq_del"><input type="hidden" name="fq_id" value="<?php echo (int)$r['fq_id'] ?>"><button class="cd-btn cd-btn-line ca-danger">삭제</button></form>
        </div>
    </div>
    <?php } ?>
</div>

<style>.fq-img-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:6px 0}.fq-img-bar small{color:#7A8A92}.fq-img-pv{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 10px}.fq-img-pv div{position:relative}.fq-img-pv img{width:110px;height:110px;object-fit:cover;border-radius:10px;border:1px solid #E2E8EB}.fq-img-pv button{position:absolute;top:-6px;right:-6px;width:24px;height:24px;border-radius:50%;border:0;background:#0F181D;color:#fff;cursor:pointer;font-size:13px;line-height:24px;padding:0}</style>
<script>
(function () { // [v263] 답변에 사진 넣기 · 질문 추가하기
    var ta = document.getElementById('fqA'), btn = document.getElementById('fqImgBtn'), fi = document.getElementById('fqImgF'), pv = document.getElementById('fqImgPv'), K = <?php echo json_encode((string)get_session('ss_faq_up')) ?>;
    if (!ta) return;
    var RE = /https?:\/\/\S+\/data\/chat_faq\/[\w.-]+\.(?:jpe?g|png|gif|webp)/gi;
    function draw() {
        var urls = ta.value.match(RE) || []; pv.innerHTML = '';
        urls.forEach(function (u) {
            var d = document.createElement('div'), im = document.createElement('img'), x = document.createElement('button');
            im.src = u; x.type = 'button'; x.textContent = '✕'; x.title = '이 사진 빼기';
            x.onclick = function () { ta.value = ta.value.split('\n').filter(function (l) { return l.trim() !== u; }).join('\n').replace(u, ''); draw(); };
            d.appendChild(im); d.appendChild(x); pv.appendChild(d);
        });
    }
    function put(u) {
        var p = ta.selectionStart != null ? ta.selectionStart : ta.value.length, v = ta.value;
        var before = v.slice(0, p), after = v.slice(p);
        var ins = (before && !/\n$/.test(before) ? '\n' : '') + u + '\n';
        ta.value = before + ins + after; ta.selectionStart = ta.selectionEnd = (before + ins).length; draw();
    }
    btn.onclick = function () { fi.click(); };
    fi.onchange = function () {
        var files = Array.prototype.slice.call(fi.files || []); if (!files.length) return;
        btn.disabled = true; btn.textContent = '⏳ 올리는 중…';
        (function next() {
            var f = files.shift();
            if (!f) { btn.disabled = false; btn.textContent = '🖼 사진 넣기'; fi.value = ''; return; }
            var fd = new FormData(); fd.append('act', 'faq_img'); fd.append('k', K); fd.append('img', f);
            fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
                .then(function (j) { if (j.ok) put(j.url); else alert(j.msg || '올리지 못했어요.'); next(); })
                .catch(function () { alert('올리지 못했어요. 잠시 뒤 다시 해 주세요.'); next(); });
        })();
    };
    ta.addEventListener('input', draw); draw();
    if (location.hash === '#faqAdd') { var q = document.querySelector('#faqAdd input[name=fq_q]'); if (q) setTimeout(function () { q.focus(); }, 80); }
})();
</script>
<?php /* ================= 상담원 ================= */ } else if ($w === 'agent' && $is_super) { $ags = cd_chat_agents(); ?>
<div class="cd-card">
    <h3 class="ca-h3">상담원 <?php echo count($ags) ?>명 <?php echo cd_tip('상담원은 이 화면에서 고객 문의에 답변할 수 있어요. 이 화면을 열어 두면 새 문의가 올 때 소리와 알림이 떠요.<br>답변은 상담원 이름이 아니라 <b>'.cd_h(cd_chat_cfg('chat_name')).'</b> 이름으로 나가요.') ?></h3>
    <?php foreach ($ags as $a) { ?>
    <div class="wk-row">
        <div class="wk-row-t"><b><?php echo cd_h($a['mb_name'] ?: $a['mb_nick'] ?: $a['mb_id']) ?></b><span><?php echo cd_h($a['mb_id']) ?><?php echo $a['mb_id'] === $config['cf_admin'] ? ' · 최고관리자' : '' ?></span></div>
        <?php if ($a['mb_id'] !== $config['cf_admin']) { ?>
        <form method="post" onsubmit="return confirm('상담원에서 뺄까요?')"><input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="agent_del"><input type="hidden" name="mb" value="<?php echo cd_h($a['mb_id']) ?>"><button class="cd-btn cd-btn-line">빼기</button></form>
        <?php } ?>
    </div>
    <?php } ?>
    <form method="post" class="wk-inline-form" style="margin-top:14px">
        <input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="agent_add">
        <input class="ca-input" name="mb" maxlength="20" placeholder="상담원의 리드톡 아이디" required>
        <button class="cd-btn cd-btn-main">➕ 상담원 추가</button>
    </form>
    <p class="ca-help">상담원도 리드톡에 먼저 가입해야 해요. 가입한 아이디를 넣고 [상담원 추가]를 누르세요.</p>
</div>

<?php /* ================= 상담 시간 · 문구 ================= */ } else if ($w === 'set' && $is_super) { $days = explode(',', cd_chat_cfg('chat_days')); ?>
<form method="post" class="cd-card cha-set">
    <input type="hidden" name="token" value="<?php echo $token ?>"><input type="hidden" name="act" value="set_save">
    <label class="wk-inline"><input type="checkbox" name="on" value="1" <?php echo cd_chat_cfg('chat_on') === '1' ? 'checked' : '' ?>> 화면 아래 <b>💬 상담</b> 버튼 보이기</label>
    <label>답변 이름 <?php echo cd_tip('고객에게 답변이 이 이름으로 보여요.') ?><input class="ca-input" name="name" maxlength="30" value="<?php echo cd_h(cd_chat_cfg('chat_name')) ?>"></label>
    <div><span class="cha-lb">상담 요일</span>
        <?php foreach (array(1 => '월', 2 => '화', 3 => '수', 4 => '목', 5 => '금', 6 => '토', 7 => '일') as $k => $v) { ?>
        <label class="cha-day"><input type="checkbox" name="days[]" value="<?php echo $k ?>" <?php echo in_array((string)$k, $days, true) ? 'checked' : '' ?>> <?php echo $v ?></label>
        <?php } ?></div>
    <div class="cha-time"><label>시작<input type="time" class="ca-input" name="from" value="<?php echo cd_h(cd_chat_cfg('chat_from')) ?>"></label><label>끝<input type="time" class="ca-input" name="to" value="<?php echo cd_h(cd_chat_cfg('chat_to')) ?>"></label>
        <?php echo cd_tip('상담 시간이 아니어도 고객은 문의를 남길 수 있고, 관리자·상담원에게 <b>알림은 항상</b> 가요.<br>고객에게는 아래 "상담 시간 아닐 때 안내"가 자동으로 나가요.', 'r') ?></div>
    <label>처음 인사 <textarea class="ca-input" name="welcome" rows="3"><?php echo cd_h(cd_chat_cfg('chat_welcome')) ?></textarea></label>
    <label>상담 시간 아닐 때 안내 <textarea class="ca-input" name="off" rows="3"><?php echo cd_h(cd_chat_cfg('chat_off')) ?></textarea></label>
    <button class="cd-btn cd-btn-main cd-btn-lg">저장</button>
</form>
<?php }
echo '</div>';
lt_tail();

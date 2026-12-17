<?php
/*
 * QR 승인 로그인 - PC 화면 (QR 코드 + 숫자 4자리 표시)
 * 주소: https://사이트주소/qrlogin/
 */
include_once('./_common.php');

if (!$qrl_cfg['enabled']) {
    qrl_page_head('QR 로그인');
    echo '<div class="qrl-card"><h1>QR 로그인이 꺼져 있습니다</h1><p><a class="qrl-btn" href="'.G5_BBS_URL.'/login.php">아이디로 로그인</a></p></div>';
    qrl_page_tail();
    exit;
}

$return_url = isset($_GET['url']) ? $_GET['url'] : '';

// 이미 로그인된 브라우저
if ($is_member) {
    qrl_page_head('QR 로그인');
    echo '<div class="qrl-card"><h1>이미 로그인되어 있습니다</h1>';
    echo '<p class="qrl-muted">'.qrl_h($member['mb_nick']).'님으로 로그인 중입니다.</p>';
    echo '<p><a class="qrl-btn" href="'.G5_URL.'">사이트로 이동</a> <a class="qrl-btn qrl-btn-line" href="'.G5_BBS_URL.'/logout.php">로그아웃</a></p></div>';
    qrl_page_tail();
    exit;
}

$ip = qrl_ip();

// 요청 횟수 제한 (같은 IP, 10분)
$since = date('Y-m-d H:i:s', G5_SERVER_TIME - 600);
$row = sql_fetch(" select count(*) as cnt from `".QRL_TABLE."` where ql_pc_ip = '".qrl_esc($ip)."' and ql_created >= '{$since}' ");
if ((int)$row['cnt'] >= (int)$qrl_cfg['max_create_10min']) {
    qrl_log(0, 'create_limit', '', '요청 횟수 초과');
    qrl_page_head('QR 로그인');
    echo '<div class="qrl-card"><h1>잠시 후 다시 시도해 주세요</h1><p class="qrl-muted">짧은 시간에 QR 요청이 너무 많았습니다. 10분 뒤 다시 시도해 주세요.</p></div>';
    qrl_page_tail();
    exit;
}

// 이 브라우저(세션)의 이전 대기 요청은 폐기
$old_id = (int)get_session('qrl_id');
if ($old_id) {
    sql_query(" update `".QRL_TABLE."` set ql_status = 'canceled' where ql_id = '{$old_id}' and ql_status = 'pending' ", false);
}

// 새 요청 생성
$token  = qrl_random_hex(20);           // QR 에 들어가는 1회용 토큰 (160비트 랜덤) (DB 에는 해시만 저장)
$pc_key = qrl_random_hex(32);           // 이 브라우저 세션에만 저장되는 비밀키 (QR 에 없음)
$code   = sprintf('%04d', random_int(0, 9999));
$expires = G5_SERVER_TIME + (int)$qrl_cfg['ttl'];

sql_query(" insert into `".QRL_TABLE."`
            set ql_token_hash = '".qrl_hash($token)."',
                ql_pc_hash = '".qrl_hash($pc_key)."',
                ql_code = '{$code}',
                ql_status = 'pending',
                ql_pc_ip = '".qrl_esc($ip)."',
                ql_pc_ua = '".qrl_esc(qrl_ua())."',
                ql_created = '".G5_TIME_YMDHIS."',
                ql_expires = '{$expires}' ");
$ql_id = (int)sql_insert_id();

set_session('qrl_id', $ql_id);
set_session('qrl_pc_key', $pc_key);
set_session('qrl_return', $return_url);

qrl_log($ql_id, 'create');

$approve_url = G5_URL.'/qrlogin/approve.php?t='.$token;

qrl_page_head('QR 로그인');
?>
<div class="qrl-card qrl-pc">
    <h1>QR 승인 로그인</h1>
    <p class="qrl-muted">비밀번호를 입력하지 않고, 로그인된 내 휴대폰으로 승인해 로그인합니다.</p>

    <div id="qrl-qr" class="qrl-qr" aria-label="로그인 QR 코드"></div>

    <div class="qrl-code-box">
        <span class="qrl-code-label">확인 숫자</span>
        <strong class="qrl-code" id="qrl-code"><?php echo qrl_h($code); ?></strong>
    </div>

    <p class="qrl-timer" id="qrl-timer">남은 시간 <b id="qrl-left"><?php echo (int)$qrl_cfg['ttl']; ?></b>초</p>
    <p class="qrl-status" id="qrl-status">휴대폰 승인을 기다리는 중…</p>

    <ol class="qrl-steps">
        <li>리드톡에 <b>로그인되어 있는 휴대폰</b>의 카메라로 QR 코드를 찍습니다.</li>
        <li>휴대폰 화면에 위의 <b>숫자 4자리</b>를 입력하고 승인합니다.</li>
        <li>이 화면이 자동으로 로그인됩니다.</li>
    </ol>

    <p class="qrl-actions">
        <a class="qrl-btn qrl-btn-line" href="./index.php<?php echo $return_url !== '' ? '?url='.urlencode($return_url) : ''; ?>">새 QR 받기</a>
        <a class="qrl-btn qrl-btn-line" href="<?php echo G5_BBS_URL; ?>/login.php">아이디로 로그인</a>
    </p>
    <p class="qrl-warn">공용 PC 에서는 사용 후 반드시 <b>로그아웃</b>하고 브라우저를 닫아 주세요.</p>
</div>

<script src="./js/qrcode.js?v=1"></script>
<script>
(function () {
    var approveUrl = <?php echo json_encode($approve_url); ?>;
    var left = <?php echo (int)$qrl_cfg['ttl']; ?>;
    var done = false;

    // QR 이미지는 이 서버의 js/qrcode.js 로 브라우저 안에서 만듭니다 (외부 전송 없음)
    try {
        var qr = qrcode(0, 'M');
        qr.addData(approveUrl);
        qr.make();
        document.getElementById('qrl-qr').innerHTML = qr.createSvgTag({ cellSize: 6, margin: 4, scalable: true });
    } catch (e) {
        document.getElementById('qrl-qr').innerHTML = '<p>QR 코드를 만들지 못했습니다. 새로고침해 주세요.</p>';
    }

    var statusEl = document.getElementById('qrl-status');
    var leftEl = document.getElementById('qrl-left');

    function expire(msg) {
        done = true;
        document.getElementById('qrl-qr').className = 'qrl-qr qrl-dim';
        document.getElementById('qrl-timer').style.display = 'none';
        statusEl.className = 'qrl-status qrl-bad';
        statusEl.innerHTML = msg + ' <a href="./index.php">새 QR 받기</a>';
    }

    var tick = setInterval(function () {
        if (done) { clearInterval(tick); return; }
        left--;
        if (left <= 0) { leftEl.innerHTML = '0'; expire('QR 유효시간(2분)이 지났습니다.'); clearInterval(tick); return; }
        leftEl.innerHTML = left;
    }, 1000);

    function poll() {
        if (done) return;
        var xhr = new XMLHttpRequest();
        xhr.open('POST', './status.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            var res = null;
            try { res = JSON.parse(xhr.responseText); } catch (e) {}
            if (res && res.result === 'ok') {
                done = true;
                statusEl.className = 'qrl-status qrl-good';
                statusEl.innerHTML = '승인되었습니다. 로그인 중…';
                location.replace(res.url);
                return;
            }
            if (res && res.result === 'approved_wait') {
                statusEl.innerHTML = '승인 확인 중…';
            } else if (res && (res.result === 'expired' || res.result === 'denied' || res.result === 'invalid')) {
                expire(res.message || '요청이 종료되었습니다.');
                return;
            }
            setTimeout(poll, 2000);
        };
        xhr.send('ajax=1');
    }
    setTimeout(poll, 2000);
})();
</script>
<?php
qrl_page_tail();

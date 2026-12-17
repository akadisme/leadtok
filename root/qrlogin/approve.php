<?php
/*
 * QR 승인 로그인 - 휴대폰 승인 화면
 * 휴대폰에서 로그인된 회원만 승인할 수 있고, PC 에 뜬 숫자 4자리를 입력해야 승인됩니다.
 * 승인하면 PC 는 "휴대폰에 로그인된 그 계정"으로 로그인됩니다.
 */
include_once('./_common.php');

$token = isset($_REQUEST['t']) ? (string)$_REQUEST['t'] : '';
if (!preg_match('/^[a-f0-9]{40}$/', $token)) $token = '';

function qrl_approve_msg($title, $msg, $class = '', $ok_btn = false)
{
    qrl_page_head('QR 로그인 승인');
    echo '<div class="qrl-card '.$class.'"><h1>'.qrl_h($title).'</h1><p>'.$msg.'</p>';
    if ($ok_btn) {
        // [확인] : 이 탭을 닫아보고, 닫히지 않으면 구글 첫 화면으로 이동
        echo '<button type="button" class="qrl-btn qrl-btn-full" onclick="qrlDone()">확인</button>';
        echo '<script>function qrlDone(){try{window.open("","_self");window.close();}catch(e){}'
           . 'setTimeout(function(){location.replace("https://www.google.com/");},300);}</script>';
    }
    echo '</div>';
    qrl_page_tail();
    exit;
}

if (!$qrl_cfg['enabled']) qrl_approve_msg('QR 로그인이 꺼져 있습니다', '관리자에게 문의해 주세요.');
if ($token === '') qrl_approve_msg('잘못된 QR 입니다', 'PC 화면의 QR 코드를 다시 찍어 주세요.');

// 휴대폰이 로그인 안 된 상태 → 로그인 후 이 화면으로 돌아오기
if (!$is_member) {
    $back = '/qrlogin/approve.php?t='.$token;
    $pu = @parse_url(G5_URL);
    if (!empty($pu['path'])) $back = rtrim($pu['path'], '/').$back;
    $login_url = G5_BBS_URL.'/login.php?url='.urlencode($back);
    qrl_page_head('QR 로그인 승인');
    echo '<div class="qrl-card"><h1>휴대폰에서 먼저 로그인해 주세요</h1>';
    echo '<p class="qrl-muted">QR 승인은 이 휴대폰에 <b>로그인된 계정</b>으로 이루어집니다. 로그인하면 이 화면으로 돌아옵니다.</p>';
    echo '<p class="qrl-muted">로그인할 때 <b>로그인 유지</b>를 켜 두면 다음부터는 바로 승인할 수 있습니다. (내 휴대폰에서만 켜 두세요)</p>';
    echo '<p><a class="qrl-btn" href="'.qrl_h($login_url).'">로그인하기</a></p>';

    // 안드로이드: 이미 로그인해 둔 다른 브라우저(크롬/웨일)로 이 화면을 바로 열기
    $ua = qrl_ua();
    if (preg_match('/Android/i', $ua)) {
        $pu2  = @parse_url(G5_URL);
        $host = $pu2['host'].(isset($pu2['port']) ? ':'.$pu2['port'] : '');
        $path = $back; // /qrlogin/approve.php?t=...
        $apps = array();
        $is_whale   = (stripos($ua, 'Whale') !== false);
        $is_samsung = (stripos($ua, 'SamsungBrowser') !== false);
        $is_chrome  = (!$is_whale && !$is_samsung && preg_match('/Chrome\//', $ua) && !preg_match('/(NAVER|KAKAOTALK|; wv\))/i', $ua));
        if (!$is_chrome) $apps[] = array('크롬에서 열기', 'com.android.chrome');
        if (!$is_whale)  $apps[] = array('웨일에서 열기', 'com.naver.whale');
        if ($apps) {
            echo '<div class="qrl-warn" style="margin-top:18px">이미 <b>다른 브라우저</b>에서 로그인해 두셨다면, 그 브라우저로 이 화면을 여세요.</div>';
            echo '<p class="qrl-actions">';
            foreach ($apps as $ap) {
                $fallback = 'https://play.google.com/store/apps/details?id='.$ap[1];
                $intent = 'intent://'.$host.$path.'#Intent;scheme=https;package='.$ap[1].';S.browser_fallback_url='.rawurlencode($fallback).';end';
                echo '<a class="qrl-btn qrl-btn-line" href="'.qrl_h($intent).'">'.qrl_h($ap[0]).'</a> ';
            }
            echo '</p>';
        }
    }
    echo '</div>';
    qrl_page_tail();
    exit;
}

$allow_err = qrl_member_allowed($member);
if ($allow_err) qrl_approve_msg('승인할 수 없습니다', qrl_h($allow_err));

$req = sql_fetch(" select * from `".QRL_TABLE."` where ql_token_hash = '".qrl_hash($token)."' ");
if (!$req || !$req['ql_id']) qrl_approve_msg('잘못된 QR 입니다', 'PC 화면의 QR 코드를 다시 찍어 주세요.');
$ql_id = (int)$req['ql_id'];

if ($req['ql_status'] !== 'pending' || (int)$req['ql_expires'] < G5_SERVER_TIME) {
    qrl_approve_msg('만료되었거나 이미 사용된 QR 입니다', 'PC 화면에서 <b>새 QR 받기</b>를 누른 뒤 다시 찍어 주세요.');
}

// 회원별 승인 시도 횟수 제한 (10분)
$since = date('Y-m-d H:i:s', G5_SERVER_TIME - 600);
$row = sql_fetch(" select count(*) as cnt from `".QRL_LOG_TABLE."`
                   where mb_id = '".qrl_esc($member['mb_id'])."' and lg_event in ('approve','code_fail','deny') and lg_datetime >= '{$since}' ");
$too_many = ((int)$row['cnt'] >= (int)$qrl_cfg['max_approve_10min']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    $sess_csrf = (string)get_session('qrl_csrf');
    if ($sess_csrf === '' || !hash_equals($sess_csrf, $csrf)) {
        $error = '화면이 오래되었습니다. 다시 시도해 주세요.';
    } else if ($too_many) {
        qrl_log($ql_id, 'approve_limit', $member['mb_id'], '승인 시도 횟수 초과');
        qrl_approve_msg('잠시 후 다시 시도해 주세요', '짧은 시간에 승인 시도가 너무 많았습니다. 10분 뒤 다시 시도해 주세요.');
    } else {
        $act = isset($_POST['act']) ? $_POST['act'] : '';

        if ($act === 'deny') {
            sql_query(" update `".QRL_TABLE."` set ql_status = 'denied' where ql_id = '{$ql_id}' and ql_status = 'pending' ", false);
            qrl_log($ql_id, 'deny', $member['mb_id']);
            set_session('qrl_csrf', '');
            qrl_approve_msg('거절했습니다', 'PC 는 로그인되지 않습니다. 내가 띄운 QR 이 아니었다면 비밀번호 변경을 권합니다.', 'qrl-done', true);
        }

        if ($act === 'approve') {
            $code = isset($_POST['code']) ? preg_replace('/[^0-9]/', '', (string)$_POST['code']) : '';

            if (strlen($code) !== 4 || !hash_equals((string)$req['ql_code'], $code)) {
                sql_query(" update `".QRL_TABLE."` set ql_fail = ql_fail + 1 where ql_id = '{$ql_id}' ", false);
                qrl_log($ql_id, 'code_fail', $member['mb_id'], '숫자 불일치');
                $fail = (int)$req['ql_fail'] + 1;
                if ($fail >= (int)$qrl_cfg['max_code_fail']) {
                    sql_query(" update `".QRL_TABLE."` set ql_status = 'denied' where ql_id = '{$ql_id}' and ql_status = 'pending' ", false);
                    qrl_approve_msg('숫자를 여러 번 틀렸습니다', '안전을 위해 이 QR 은 폐기했습니다. PC 에서 새 QR 을 받아 주세요.');
                }
                $req['ql_fail'] = $fail;
                $error = 'PC 화면의 숫자와 다릅니다. (남은 기회 '.((int)$qrl_cfg['max_code_fail'] - $fail).'번)';
            } else {
                sql_query(" update `".QRL_TABLE."`
                            set ql_status = 'approved',
                                ql_mb_id = '".qrl_esc($member['mb_id'])."',
                                ql_ap_ip = '".qrl_esc(qrl_ip())."',
                                ql_ap_ua = '".qrl_esc(qrl_ua())."',
                                ql_ap_time = '".G5_TIME_YMDHIS."'
                            where ql_id = '{$ql_id}' and ql_status = 'pending' and ql_expires >= '".G5_SERVER_TIME."' ");
                if (qrl_affected_rows() < 1) {
                    qrl_approve_msg('만료되었거나 이미 사용된 QR 입니다', 'PC 화면에서 <b>새 QR 받기</b>를 누른 뒤 다시 찍어 주세요.');
                }
                qrl_log($ql_id, 'approve', $member['mb_id']);
                set_session('qrl_csrf', '');
                qrl_approve_msg('승인했습니다', 'PC 화면이 곧 <b>'.qrl_h($member['mb_nick']).'</b> 계정으로 로그인됩니다.<br>사용 후에는 PC 에서 꼭 로그아웃해 주세요.', 'qrl-done', true);
            }
        }
    }
}

if ($too_many) qrl_approve_msg('잠시 후 다시 시도해 주세요', '짧은 시간에 승인 시도가 너무 많았습니다. 10분 뒤 다시 시도해 주세요.');

if (!get_session('qrl_csrf')) set_session('qrl_csrf', qrl_random_hex(16));
if ($_SERVER['REQUEST_METHOD'] !== 'POST') qrl_log($ql_id, 'view', $member['mb_id']);

$my_ip   = qrl_ip();
$same_ip = ($my_ip === $req['ql_pc_ip']);
$left    = max(0, (int)$req['ql_expires'] - G5_SERVER_TIME);
$is_super = ($config['cf_admin'] == $member['mb_id']);

qrl_page_head('QR 로그인 승인');
?>
<div class="qrl-card">
    <h1>이 PC 의 로그인을 승인할까요?</h1>
    <p class="qrl-muted">승인하면 그 PC 가 <b><?php echo qrl_h($member['mb_nick']); ?></b>(<?php echo qrl_h($member['mb_id']); ?>)<?php echo $is_super ? ' <span class="qrl-tag">최고관리자</span>' : ''; ?> 계정으로 로그인됩니다.</p>

    <table class="qrl-info">
        <tr><th>요청 IP</th><td><?php echo qrl_h($req['ql_pc_ip']); ?><?php echo $same_ip ? ' <span class="qrl-tag qrl-tag-ok">지금 휴대폰과 같은 인터넷</span>' : ''; ?></td></tr>
        <tr><th>브라우저</th><td><?php echo qrl_h(qrl_browser_name($req['ql_pc_ua'])); ?></td></tr>
        <tr><th>요청 시간</th><td><?php echo qrl_h($req['ql_created']); ?></td></tr>
        <tr><th>남은 시간</th><td><span id="qrl-left"><?php echo $left; ?></span>초</td></tr>
    </table>

    <div class="qrl-warn">
        <b>지금 내 눈앞의 PC 에서 내가 직접 띄운 QR 인가요?</b><br>
        다른 사람이 보여주거나 보내준 QR 이면 절대 승인하지 말고 <b>거절</b>을 누르세요.
    </div>

    <?php if ($error) { ?><p class="qrl-status qrl-bad"><?php echo qrl_h($error); ?></p><?php } ?>

    <form method="post" action="./approve.php" autocomplete="off">
        <input type="hidden" name="t" value="<?php echo qrl_h($token); ?>">
        <input type="hidden" name="csrf" value="<?php echo qrl_h(get_session('qrl_csrf')); ?>">
        <label class="qrl-label" for="qrl-code-input">PC 화면에 보이는 <b>숫자 4자리</b>를 입력하세요</label>
        <input id="qrl-code-input" class="qrl-input" type="tel" name="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="0000" required>
        <button type="submit" name="act" value="approve" class="qrl-btn qrl-btn-full">승인</button>
    </form>
    <form method="post" action="./approve.php">
        <input type="hidden" name="t" value="<?php echo qrl_h($token); ?>">
        <input type="hidden" name="csrf" value="<?php echo qrl_h(get_session('qrl_csrf')); ?>">
        <button type="submit" name="act" value="deny" class="qrl-btn qrl-btn-line qrl-btn-full">거절</button>
    </form>
</div>
<script>
(function () {
    var el = document.getElementById('qrl-left'), left = <?php echo $left; ?>;
    var t = setInterval(function () { left--; if (left <= 0) { left = 0; clearInterval(t); } el.innerHTML = left; }, 1000);
})();
</script>
<?php
qrl_page_tail();

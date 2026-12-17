<?php
/*
 * QR 승인 로그인 - 기록 보기 (최고관리자 전용)
 * 주소: https://사이트주소/qrlogin/log.php
 */
include_once('./_common.php');

if ($is_admin !== 'super') {
    qrl_page_head('QR 로그인 기록');
    echo '<div class="qrl-card"><h1>최고관리자만 볼 수 있습니다</h1></div>';
    qrl_page_tail();
    exit;
}

$names = array(
    'create'        => 'QR 생성 (PC)',
    'create_limit'  => 'QR 생성 차단 (횟수 초과)',
    'view'          => '휴대폰에서 QR 확인',
    'code_fail'     => '숫자 틀림',
    'approve'       => '승인',
    'deny'          => '거절',
    'approve_limit' => '승인 차단 (횟수 초과)',
    'login'         => 'PC 로그인 완료',
    'login_fail'    => 'PC 로그인 실패',
);

$sfl = isset($_GET['mb']) ? preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['mb']) : '';
$where = $sfl !== '' ? " where l.mb_id = '".qrl_esc($sfl)."' " : '';

$res = sql_query(" select l.*, q.ql_pc_ip, q.ql_status from `".QRL_LOG_TABLE."` l
                   left join `".QRL_TABLE."` q on q.ql_id = l.ql_id
                   {$where}
                   order by l.lg_id desc limit 300 ");

qrl_page_head('QR 로그인 기록');
?>
<div class="qrl-card qrl-wide">
    <h1>QR 로그인 기록 <small class="qrl-muted">(최근 300건)</small></h1>
    <form method="get" class="qrl-search">
        <input class="qrl-input qrl-input-sm" type="text" name="mb" value="<?php echo qrl_h($sfl); ?>" placeholder="회원아이디로 찾기">
        <button class="qrl-btn" type="submit">찾기</button>
        <a class="qrl-btn qrl-btn-line" href="./log.php">전체</a>
    </form>
    <div class="qrl-table-wrap">
    <table class="qrl-log">
        <thead><tr><th>시간</th><th>내용</th><th>회원</th><th>이 기록의 IP</th><th>PC IP</th><th>기기</th><th>메모</th></tr></thead>
        <tbody>
        <?php
        $n = 0;
        while ($row = sql_fetch_array($res)) {
            $n++;
            $ev = isset($names[$row['lg_event']]) ? $names[$row['lg_event']] : $row['lg_event'];
            $cls = in_array($row['lg_event'], array('code_fail','deny','create_limit','approve_limit','login_fail')) ? ' class="qrl-row-bad"' : ($row['lg_event'] === 'login' ? ' class="qrl-row-good"' : '');
            echo '<tr'.$cls.'>';
            echo '<td>'.qrl_h($row['lg_datetime']).'</td>';
            echo '<td>'.qrl_h($ev).'</td>';
            echo '<td>'.qrl_h($row['mb_id']).'</td>';
            echo '<td>'.qrl_h($row['lg_ip']).'</td>';
            echo '<td>'.qrl_h($row['ql_pc_ip']).'</td>';
            echo '<td>'.qrl_h(qrl_browser_name($row['lg_ua'])).'</td>';
            echo '<td>'.qrl_h($row['lg_memo']).'</td>';
            echo '</tr>';
        }
        if (!$n) echo '<tr><td colspan="7">기록이 없습니다.</td></tr>';
        ?>
        </tbody>
    </table>
    </div>
    <p><a class="qrl-btn qrl-btn-line" href="<?php echo G5_ADMIN_URL; ?>">관리자 화면으로</a></p>
</div>
<?php
qrl_page_tail();

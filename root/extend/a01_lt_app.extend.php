<?php
/**
 * 📱 리드톡 앱 ↔ 로그인한 회원 연결
 *  · 앱이 웹 화면에 lt_device 쿠키(푸시 토큰)를 넣어 줘요
 *  · 로그인한 상태로 페이지를 열면 그 기기를 이 회원과 연결 (세션마다 한 번)
 *  · 직접 로그아웃하면 연결을 풀어서 다른 사람 알림이 오지 않게
 * 위치: /var/www/leadtok/extend/a01_lt_app.extend.php
 */
if (!defined('_GNUBOARD_')) exit;

$lt_dev = isset($_COOKIE['lt_device']) ? substr(preg_replace('/[^A-Za-z0-9:_\-]/', '', (string)$_COOKIE['lt_device']), 0, 255) : '';
if ($lt_dev !== '') {
    $lt_dev_esc = sql_real_escape_string($lt_dev);
    if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'logout.php') {
        sql_query(" update lt_app_device set mb_id = '' where token = '{$lt_dev_esc}' ", false);
    } elseif (!empty($member['mb_id']) && get_session('lt_dev_bound') !== $member['mb_id'].'|'.$lt_dev) {
        $lt_ver = preg_match('/LeadtokApp\/([0-9.]+)/', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $lt_m) ? $lt_m[1] : '';
        $lt_os = stripos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'iphone') !== false ? 'ios' : 'android';
        sql_query(" insert into lt_app_device set token = '{$lt_dev_esc}', mb_id = '".sql_real_escape_string($member['mb_id'])."', platform = '{$lt_os}',
                    app_version = '".sql_real_escape_string($lt_ver)."', created_at = '".G5_TIME_YMDHIS."', seen_at = '".G5_TIME_YMDHIS."'
                    on duplicate key update mb_id = values(mb_id), app_version = if(values(app_version) = '', app_version, values(app_version)), seen_at = values(seen_at) ", false);
        set_session('lt_dev_bound', $member['mb_id'].'|'.$lt_dev);
    }
    unset($lt_dev_esc, $lt_ver, $lt_os, $lt_m);
}
unset($lt_dev);

// 새 회원 가입 → 최고관리자 앱 푸시
function lt_app_on_register($mb_id, $w = '')
{
    if ($w !== '' || !is_file(G5_PATH.'/lt/lib/push.lib.php')) return;
    if (!defined('LT_PATH')) {
        define('LT_PATH', G5_PATH.'/lt');
        define('LT_URL', G5_URL.'/lt');
        if (is_file(LT_PATH.'/config.php')) include_once(LT_PATH.'/config.php');
        if (!defined('LT_ENC_KEY')) define('LT_ENC_KEY', 'leadtok-change-this-key');
    }
    global $g5;
    if (function_exists('sql_set_charset') && !empty($g5['connect_db'])) sql_set_charset('utf8mb4', $g5['connect_db']);
    include_once(LT_PATH.'/lib/lt.lib.php');
    include_once(LT_PATH.'/lib/push.lib.php');
    $mb = get_member($mb_id);
    @lt_push_admin('adm_signup', '🙋 새 회원이 가입했어요', $mb_id.' · '.($mb['mb_name'] ?? '').' · '.($mb['mb_hp'] ?? ''), 'adm/?tab=members&q='.urlencode($mb_id));
}
add_event('register_form_update_after', 'lt_app_on_register', G5_HOOK_DEFAULT_PRIORITY, 2);

// 그누보드 관리 > 회원 목록: 아이디 옆에 [알림톡 키] 보임/안보임 스위치 (리드톡 회원이 자기 알림톡 API 키를 넣는 화면)
function lt_app_member_list_key_toggle()
{
    global $is_admin;
    if ($is_admin !== 'super' || basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'member_list.php' || strpos((string)$_SERVER['SCRIPT_NAME'], '/'.G5_ADMIN_DIR.'/') === false) return;
    $on = array();
    $r = sql_query(" select mb_id from lt_member where show_key = 1 ", false);
    if ($r) while ($row = sql_fetch_array($r)) $on[] = $row['mb_id'];
    $tok = get_session('lt_csrf');
    if (!$tok) { $tok = bin2hex(random_bytes(16)); set_session('lt_csrf', $tok); }
    ?>
<style>
.ltk{display:inline-flex;align-items:center;gap:5px;margin-left:8px;font-size:11px;color:#666;cursor:pointer;vertical-align:middle;white-space:nowrap}
.ltk i{position:relative;width:30px;height:17px;background:#ccc;border-radius:9px;transition:.2s}
.ltk i:before{content:"";position:absolute;left:2px;top:2px;width:13px;height:13px;background:#fff;border-radius:50%;transition:.2s}
.ltk.on i{background:#0aa394}.ltk.on i:before{transform:translateX(13px)}
</style>
<script>
(function(){
  var on = <?php echo json_encode($on); ?>, tok = <?php echo json_encode($tok); ?>, admin = <?php echo json_encode((string)($GLOBALS['config']['cf_admin'] ?? '')); ?>;
  document.querySelectorAll('input[name^="mb_id["]').forEach(function(inp){
    var id = inp.value, tr = inp.closest('tr'), td = tr && tr.querySelector('td[headers="mb_list_id"]');
    if (!td) return;
    var sw = document.createElement('span');
    var isOn = on.indexOf(id) >= 0 || id === admin;
    sw.className = 'ltk' + (isOn ? ' on' : '');
    sw.title = '리드톡 [내 정보]에 알림톡 API 키 화면을 보여 줄지';
    sw.innerHTML = '<i></i><b>알림톡 키 ' + (isOn ? '보임' : '안보임') + '</b>';
    if (id === admin) { sw.style.opacity = .6; sw.title = '최고관리자는 항상 보여요'; td.appendChild(sw); return; }
    sw.addEventListener('click', function(){
      var next = !sw.classList.contains('on'), f = new FormData();
      f.append('mb_id', id); f.append('on', next ? 1 : 0); f.append('lt_token', tok);
      fetch(<?php echo json_encode(G5_URL.'/lt/adm/key_toggle.php'); ?>, {method:'POST', body:f, credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){
        if (!j.ok) { alert(j.msg || '바꾸지 못했어요'); return; }
        sw.classList.toggle('on', !!j.on); sw.querySelector('b').textContent = '알림톡 키 ' + (j.on ? '보임' : '안보임');
      }).catch(function(){ alert('바꾸지 못했어요. 다시 눌러 주세요.'); });
    });
    td.appendChild(sw);
  });
})();
</script>
<?php
}
add_event('tail_sub', 'lt_app_member_list_key_toggle');

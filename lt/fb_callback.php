<?php
include_once(__DIR__.'/_common.php');

/* 앱에서 연 페이스북 연결: 바깥 인터넷(크롬)으로 돌아옴 → 페이지 목록을 잠깐 맡겨 두고 앱으로 돌려보내요 (여기는 로그인 없이 와요) */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && lt_in('state') !== '' && ($tk = lt_app_ticket(lt_in('state'), 'fb')) && (string)$tk['data'] === '') {
    $sid = $tk['id'];
    if (lt_in('error')) { lt_app_ticket_del($sid); lt_app_back_page(LT_URL.'/connect.php', '페이스북 연결이 취소되었어요. 앱으로 돌아가 다시 시도해 주세요.', false); }
    $x = meta_exchange_code(lt_in('code'));
    if (!$x['ok']) { lt_app_ticket_del($sid); lt_app_back_page(LT_URL.'/connect.php', '페이스북 로그인 처리 실패: '.$x['msg'], false); }
    $pg = meta_user_pages($x['token']);
    if (!$pg['ok']) { lt_app_ticket_del($sid); lt_app_back_page(LT_URL.'/connect.php', '페이지 목록을 불러오지 못했어요: '.$pg['msg'], false); }
    $keep = array_map(function ($p) { return ['id' => $p['id'], 'name' => $p['name'], 'access_token' => $p['access_token']]; }, $pg['pages']);
    lt_app_ticket_set($sid, lt_enc(json_encode($keep, JSON_UNESCAPED_UNICODE)));
    lt_app_back_page(LT_URL.'/fb_callback.php?app_state='.$sid);
}

$lm = lt_require_member();
$mb_id = $member['mb_id'];
$mb = lt_esc($mb_id);

/* 2단계: 고른 페이지 저장 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $pages = json_decode(lt_dec(get_session('lt_fb_pages')), true) ?: [];
    $pick = (array)lt_in('pages', []);
    if (!$pick) lt_go(LT_URL.'/connect.php', '페이지를 하나 이상 골라 주세요.', 'err');

    $plan = lt_member_plan($lm) ?: lt_plan_info('basic');
    $limit = (int)$plan['pages'];
    if ($limit > 0) {
        $have = sql_fetch("select count(*) c from lt_fb_page where mb_id='{$mb}' and active=1")['c'];
        $new = 0;
        foreach ($pick as $pid) if (!sql_fetch("select id from lt_fb_page where mb_id='{$mb}' and page_id='".lt_esc($pid)."' and active=1")) $new++;
        if ($have + $new > $limit) lt_go(LT_URL.'/connect.php', '지금 요금제는 페이지를 '.$limit.'개까지 연결할 수 있어요. 여러 페이지는 대행사 요금제에서 쓸 수 있어요.', 'err');
    }

    $msgs = [];
    foreach ($pages as $p) {
        if (!in_array($p['id'], $pick, true)) continue;
        $pid = lt_esc($p['id']);
        $tok = lt_esc(lt_enc($p['access_token']));
        $name = lt_esc($p['name']);
        sql_query("insert into lt_fb_page (mb_id, page_id, page_name, page_token, active, created_at)
                   values ('{$mb}', '{$pid}', '{$name}', '{$tok}', 1, '".lt_now()."')
                   on duplicate key update page_name = values(page_name), page_token = values(page_token), active = 1");
        $sub = meta_subscribe_page($p['id'], $p['access_token']);
        sql_query("update lt_fb_page set broken_at = NULL, broken_msg = '', broken_sms_at = NULL, subscribed = '".($sub['ok'] ? 1 : 0)."', last_error = '".lt_esc($sub['ok'] ? '' : '리드 알림 연결 실패: '.$sub['msg'])."'
                   where mb_id='{$mb}' and page_id='{$pid}'");
        $f = meta_page_forms($p['id'], $p['access_token']);
        $cnt = 0;
        foreach ($f['forms'] as $form) {
            lt_source_add_meta($mb_id, $p['id'], $p['name'], $form['id'], $form['name'] ?? $form['id'], meta_questions_normalize($form['questions'] ?? []), $form['status'] ?? '', $form['created_time'] ?? '');
            $cnt++;
        }
        $msgs[] = $p['name'].': 리드폼 '.$cnt.'개'.($sub['ok'] ? '' : ' (리드 알림 연결 실패 - '.$sub['msg'].')').(!$f['ok'] ? ' (폼 불러오기 실패 - '.$f['msg'].')' : '');
    }
    set_session('lt_fb_pages', '');
    lt_go(LT_URL.'/forms.php', "연결했어요!\n".implode("\n", $msgs)."\n이제 폼마다 템플릿과 받을 번호를 넣고 알림톡을 켜 주세요.");
}

/* 1단계(앱): 바깥 인터넷에서 확인을 마치고 앱으로 돌아옴 */
if (lt_in('app_state') !== '') {
    $tk = lt_app_ticket(lt_in('app_state'), 'fb');
    if (!$tk || $tk['mb_id'] !== $mb_id || (string)$tk['data'] === '') lt_go(LT_URL.'/connect.php', '연결 정보가 맞지 않거나 시간이 지났어요. 다시 시도해 주세요.', 'err');
    lt_app_ticket_del($tk['id']);
    $keep = json_decode(lt_dec($tk['data']), true) ?: [];
    if (!$keep) lt_go(LT_URL.'/connect.php', '관리 권한이 있는 페이지가 없어요. 연결할 때 페이지를 선택했는지 확인해 주세요.', 'err');
    set_session('lt_fb_pages', $tk['data']);
} else {
    /* 1단계: 페이스북에서 돌아옴 */
    if (lt_in('error')) lt_go(LT_URL.'/connect.php', '페이스북 연결이 취소되었어요.', 'err');
    $state = lt_in('state');
    if (!$state || !hash_equals((string)get_session('lt_fb_state'), (string)$state)) lt_go(LT_URL.'/connect.php', '연결 정보가 맞지 않아요. 다시 시도해 주세요.', 'err');
    set_session('lt_fb_state', '');

    $x = meta_exchange_code(lt_in('code'));
    if (!$x['ok']) lt_go(LT_URL.'/connect.php', '페이스북 로그인 처리 실패: '.$x['msg'], 'err');
    $pg = meta_user_pages($x['token']);
    if (!$pg['ok']) lt_go(LT_URL.'/connect.php', '페이지 목록을 불러오지 못했어요: '.$pg['msg'], 'err');
    if (!$pg['pages']) lt_go(LT_URL.'/connect.php', '관리 권한이 있는 페이지가 없어요. 연결할 때 페이지를 선택했는지 확인해 주세요.', 'err');

    $keep = array_map(function ($p) { return ['id' => $p['id'], 'name' => $p['name'], 'access_token' => $p['access_token']]; }, $pg['pages']);
    set_session('lt_fb_pages', lt_enc(json_encode($keep, JSON_UNESCAPED_UNICODE)));
}

lt_head('페이지 고르기', 'meta');
?>
<div class="lt-wrap" style="max-width:720px">
  <h1 class="lt-h1">리드를 받을 페이지를 골라 주세요</h1>
  <p class="lt-desc">고른 페이지의 리드폼이 모두 불러와지고, 앞으로 새 리드가 생기면 바로 받아요.</p>
  <form method="post" class="lt-card lt-form"><?php echo lt_token_field(); ?>
    <?php foreach ($keep as $p) {
      $on = sql_fetch("select id from lt_fb_page where mb_id='{$mb}' and page_id='".lt_esc($p['id'])."' and active=1"); ?>
      <label class="lt-pg-pick"><input type="checkbox" name="pages[]" value="<?php echo lt_h($p['id']); ?>" <?php echo $on ? 'checked' : ''; ?>>
        <?php echo meta_page_avatar($p['id'], 44); ?>
        <span><b><?php echo lt_h($p['name']); ?></b><br><span class="lt-muted">페이지 ID <?php echo lt_h($p['id']); ?></span></span></label>
    <?php } ?>
    <div class="lt-actions"><button class="lt-btn">선택한 페이지 연결하기</button>
      <a class="lt-btn gray" href="<?php echo LT_URL; ?>/connect.php">취소</a></div>
  </form>
</div>
<?php lt_tail();

<?php
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$plan = lt_member_plan($lm) ?: lt_plan_info('basic');
$id = (int)lt_in('id');
$src = sql_fetch("select * from lt_source where id='{$id}' and mb_id='{$mb}'");
if (!$src) lt_go(LT_URL.'/forms.php', '폼을 찾을 수 없어요.', 'err');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lt_check_token();
    $act = lt_in('act');

    // 저장
    $tpl_id = trim(lt_in('template_id'));
    $pf_id = ''; $tpl_name = '';
    $wt = lt_use_wt($lm);
    if ($tpl_id && $wt) { // 딜러사: 템플릿 + 보낼 채널
        $t = lt_tpl_row((int)preg_replace('/^wt:/', '', $tpl_id));
        $chs = lt_channels_for($member['mb_id']);
        $pf_id = (string)lt_in('channel_sk');
        if (!$t || !isset($chs[$pf_id])) lt_go(LT_URL.'/form_edit.php?id='.$id, '템플릿과 보낼 채널을 다시 골라 주세요.', 'err');
        if (!lt_tpl_usable($t, $chs[$pf_id], $member['mb_id'])) lt_go(LT_URL.'/form_edit.php?id='.$id, '이 템플릿은 고른 채널에서 쓸 수 없어요. (내 채널 템플릿은 그 채널로만 보낼 수 있어요)', 'err');
        $tpl_name = $t['name'];
    } elseif ($tpl_id) {
        $t = sol_template($lm, $tpl_id);
        if (!$t) lt_go(LT_URL.'/form_edit.php?id='.$id, '템플릿을 불러오지 못했어요. [내 정보]의 알림톡 API 연결을 확인해 주세요.', 'err');
        $pf_id = $t['channelId'] ?? '';
        $tpl_name = $t['name'] ?? '';
    }
    $map = [];
    $names = (array)lt_in('var_name', []); $types = (array)lt_in('var_type', []); $fixed = (array)lt_in('var_fixed', []);
    foreach ($names as $i => $v) {
        $v = trim($v); if ($v === '') continue;
        $map[$v] = ['type' => $types[$i] ?? 'form', 'value' => $fixed[$i] ?? ''];
    }
    $admins = lt_contacts_from_text(lt_in('admins'));
    $staff = lt_contacts_from_text(lt_in('staff'));
    $name = trim(lt_in('name')) ?: $src['name'];
    sql_query("update lt_source set name='".lt_esc($name)."', template_id='".lt_esc($tpl_id)."', template_name='".lt_esc($tpl_name)."',
               pf_id='".lt_esc($pf_id)."', var_map='".lt_esc(json_encode($map, JSON_UNESCAPED_UNICODE))."',
               admins='".lt_esc(json_encode($admins, JSON_UNESCAPED_UNICODE))."', staff='".lt_esc(json_encode($staff, JSON_UNESCAPED_UNICODE))."'
               where id='{$id}'");
    if (lt_in('reset_rr')) sql_query("update lt_source set rr_last=-1 where id='{$id}'");
    // 상담 결과 받기 (최고관리자만 먼저 써요)
    if (lt_is_super($mb)) {
        $fbt = trim(str_replace("\r", '', (string)lt_in('fb_text')));
        $fbp = trim(str_replace("\r", '', (string)lt_in('fb_page')));
        sql_query("update lt_source set fb_on='".(lt_in('fb_on') ? 1 : 0)."', fb_text='".lt_esc($fbt)."', fb_page='".lt_esc($fbp)."' where id='{$id}'");
    }
    if ($tpl_id) { // 최근 사용한 템플릿 기록 (목록 맨 위로)
        $recent = (array)json_decode((string)($lm['tpl_recent'] ?? ''), true);
        $recent[$tpl_id] = time();
        arsort($recent);
        $recent = array_slice($recent, 0, 30, true);
        sql_query("update lt_member set tpl_recent='".lt_esc(json_encode($recent))."' where mb_id='{$mb}'");
    }
    $src = sql_fetch("select * from lt_source where id='{$id}'");

    if ($act === 'test') {
        $to = $admins[0]['phone'] ?? ($staff[0]['phone'] ?? '');
        if (!$to || !$tpl_id) lt_go(LT_URL.'/form_edit.php?id='.$id, '템플릿과 받을 번호를 먼저 넣어 주세요.', 'err');
        $answers = [];
        foreach ((array)json_decode($src['questions'], true) as $q) {
            $val = '예시 답변';
            if (lt_is_name_field($q['key'], $q['label'], $q['type'])) $val = '홍길동';
            elseif (lt_is_phone_field($q['key'], $q['label'], $q['type'])) $val = '010-1234-5678';
            elseif (!empty($q['options'])) $val = reset($q['options']);
            $answers[] = ['key' => $q['key'], 'label' => $q['label'], 'value' => $val, 'type' => $q['type']];
        }
        $fake = ['name' => '홍길동', 'phone' => '01012345678', 'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE), 'lead_time' => lt_now(), 'received_at' => lt_now(), 'campaign_name' => '예시 캠페인', 'adset_name' => '예시 광고 세트', 'platform' => 'ig'];
        $vars = lt_build_vars($src, $fake, $staff[0]['name'] ?? '담당자');
        $src2 = $src; $src2['var_map'] = json_encode($map, JSON_UNESCAPED_UNICODE);
        // 실제와 똑같이: 관리자용(유입 경로·담당자·접수 수) / 담당자용(상담 결과 링크)
        $cnt = sql_fetch("select count(*) total, sum(received_at >= '".date('Y-m-d')." 00:00:00') today from lt_lead where source_id='{$id}'");
        $bul = lt_bullet($src);
        $ex = "\n".$bul."유입 경로 : ".meta_platform_label('ig');
        if (!empty($staff[0])) $ex .= "\n".$bul."담당자 : ".($staff[0]['name'] ? $staff[0]['name'].' ('.lt_phone_fmt($staff[0]['phone']).')' : lt_phone_fmt($staff[0]['phone']));
        $ex .= "\n".$bul."이 양식 접수 : 오늘 ".number_format((int)$cnt['today'])."건 · 누적 ".number_format((int)$cnt['total'])."건";
        $is_admin_to = !empty($admins[0]['phone']);
        $vv = lt_vars_append($src2, $vars, $is_admin_to ? $ex : '');
        if (lt_is_super($mb) && lt_in('fb_on')) {
            $fbt = trim(str_replace("\r", '', (string)lt_in('fb_text'))) ?: lt_fb_default_text();
            $link = 'https://leadtok.kr/lt/r.php?k=TESTLINK00';
            $vv = lt_fb_put($src2, $vv, strpos($fbt, '{링크}') !== false ? str_replace('{링크}', $link, $fbt) : $fbt."\n".$link);
        }
        if ($wt) { $gid = ''; $fake['id'] = 0; $r = lt_wt_send_lead($lm, array_merge($src, ['template_id' => $tpl_id, 'pf_id' => $pf_id, 'name' => $name]), $fake, lt_phone($to), '테스트 발송', $vv, $gid); }
        else $r = sol_send_alimtalk($lm, $to, $pf_id, $tpl_id, $vv);
        $msg = $r['ok'] ? lt_phone_fmt($to).' 로 테스트 알림톡을 보냈어요'.($is_admin_to ? '(관리자용)' : '').'.' : '테스트 발송 실패: '.$r['msg'];
        lt_go(LT_URL.'/form_edit.php?id='.$id, $msg.($r['ok'] ? ' 카톡을 확인해 주세요!' : ''), $r['ok'] ? 'ok' : 'err');
    }
    if ($act === 'save_on') {
        $lim = (int)$plan['forms'];
        if ($lim > 0 && !$src['active']) {
            $c = sql_fetch("select count(*) c from lt_source where mb_id='{$mb}' and active=1")['c'];
            if ($c >= $lim) lt_go(LT_URL.'/form_edit.php?id='.$id, '저장했어요. 다만 지금 요금제는 알림톡을 폼 '.$lim.'개까지 켤 수 있어요.', 'err');
        }
        if (!$tpl_id || (!$admins && !$staff)) lt_go(LT_URL.'/form_edit.php?id='.$id, '저장했어요. 알림톡을 켜려면 템플릿과 받을 번호가 필요해요.', 'err');
        sql_query("update lt_source set active=1 where id='{$id}'");
        lt_go(LT_URL.'/forms.php', '저장하고 알림톡을 켰어요. 이제 새 리드가 들어오면 바로 알려 드려요!');
    }
    lt_go(LT_URL.'/form_edit.php?id='.$id, '저장했어요.');
}

// 화면
$wt = lt_use_wt($lm);
$chname = []; $wt_chs = [];
if ($wt) { // 딜러사: 리드톡 공용 템플릿 + 내 템플릿 · 채널은 따로 골라요
    $has_key = true;
    $wt_chs = lt_channels_for($member['mb_id']);
    $templates = array_map('lt_tpl_as_sol', array_filter(lt_tpls_for($member['mb_id'], true), function ($t) { return !$t['hidden']; }));
    foreach ($wt_chs as $c) $chname[$c['sender_key']] = $c['yellow_id'] ?: ($c['name'] ?: '리드톡');
} else {
    $has_key = !empty($lm['solapi_key']);
    $templates = $has_key ? sol_templates($lm, 'APPROVED') : [];
    if ($has_key) foreach (sol_channels($lm) as $c) $chname[$c['channelId']] = $c['searchId'];
}
$tpl_js = [];
$hidden_t = array_filter((array)json_decode((string)($lm['hidden_tpls'] ?? ''), true));
foreach ($templates as $t) {
    if (in_array($t['templateId'], $hidden_t, true) && $t['templateId'] !== $src['template_id']) continue; // 숨긴 템플릿은 빼기
    $tpl_js[$t['templateId']] = ['name' => $t['name'], 'content' => $t['content'] ?? '', 'vars' => sol_template_all_vars($t),
        'title' => $t['emphasizeTitle'] ?? '', 'sub' => $t['emphasizeSubtitle'] ?? '', 'emph' => ($t['emphasizeType'] ?? '') === 'TEXT',
        'ch' => $chname[$t['channelId'] ?? ''] ?? '채널명', 'extra' => $t['extra'] ?? '', 'buttons' => array_map(function ($b) { return $b['buttonName'] ?? ''; }, $t['buttons'] ?? []), 'shared' => !empty($t['shared'])];
}
// 최근 사용한 템플릿을 맨 위로
$recent = (array)json_decode((string)($lm['tpl_recent'] ?? ''), true);
$inuse = [];
$ru = sql_query("select template_id from lt_source where mb_id='{$mb}' and template_id <> ''");
while ($row = sql_fetch_array($ru)) $inuse[$row['template_id']] = 1;
$tpl_recent = []; $tpl_other = [];
foreach ($tpl_js as $tid => $t) {
    if (isset($recent[$tid]) || isset($inuse[$tid])) $tpl_recent[$tid] = $t; else $tpl_other[$tid] = $t;
}
uksort($tpl_recent, function ($a, $b) use ($recent) { return ($recent[$b] ?? 0) <=> ($recent[$a] ?? 0); });
$opts = lt_var_options($src);
$map = (array)json_decode($src['var_map'], true);
$guess = [];
foreach ($tpl_js as $tid => $t) foreach ($t['vars'] as $v) $guess[$v] = lt_guess_var($v, $src);
$qs = (array)json_decode($src['questions'], true);
$txt = function ($list) { return implode("\n", array_map(function ($c) { return trim($c['name'].' '.lt_phone_fmt($c['phone'])); }, (array)$list)); };

lt_head('발송 설정', 'forms');
?>
<div class="lt-wrap">
  <p><a href="<?php echo LT_URL; ?>/forms.php">← 폼 목록</a></p>
  <h1 class="lt-h1"><?php echo lt_h($src['name']); ?></h1>
  <p class="lt-desc"><?php echo $src['type'] === 'meta' ? '메타 · '.lt_h($src['page_name']) : '당근 · 시트 탭 '.lt_h($src['sheet_tab']); ?>
    · 알림톡 <?php echo $src['active'] ? '<span class="lt-badge green">켜짐</span>' : '<span class="lt-badge gray">꺼짐</span>'; ?></p>

  <?php if (!$has_key) { ?><div class="lt-alert warn"><?php if (lt_show_key($lm)) { ?>먼저 <a href="<?php echo LT_URL; ?>/my.php">내 정보</a>에서 알림톡 API 키를 넣어 주세요.<?php } else echo lt_h(lt_key_hidden_msg()); ?></div><?php } ?>

  <form method="post" class="lt-form" id="fForm"><?php echo lt_token_field(); ?>
    <input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="act" id="fAct" value="save">
    <div class="lt-grid c2">
      <div>
        <div class="lt-card">
          <h2>① 알림톡 템플릿</h2>
          <label>이름 <span class="hint">(알림톡의 '폼 이름' 항목에 들어가요)</span></label>
          <input type="text" name="name" value="<?php echo lt_h($src['name']); ?>">
          <label>사용할 템플릿 <span class="hint">(승인된 템플릿만 보여요)</span></label>
          <select name="template_id" id="tplSel">
            <option value="">선택해 주세요</option>
            <?php foreach (['최근 사용한 템플릿' => $tpl_recent, ($tpl_recent ? '다른 템플릿' : '템플릿') => $tpl_other] as $glabel => $glist) {
              if (!$glist) continue; ?>
              <optgroup label="<?php echo lt_h($glabel); ?>">
              <?php foreach ($glist as $tid => $t) { ?>
                <option value="<?php echo lt_h($tid); ?>" <?php echo $src['template_id'] === $tid ? 'selected' : ''; ?>><?php echo lt_h($t['name']).(!empty($t['shared']) ? ' (리드톡 공용)' : ''); ?></option>
              <?php } ?>
              </optgroup>
            <?php } ?>
          </select>
          <?php if ($wt) { $cur_sk = $src['pf_id'] && isset($wt_chs[$src['pf_id']]) ? $src['pf_id'] : array_key_first($wt_chs); ?>
          <label>보낼 카카오 채널 <span class="hint">(고객 카톡에 보이는 이름)</span></label>
          <select name="channel_sk" id="chSel"><?php foreach ($wt_chs as $sk => $c) echo '<option value="'.lt_h($sk).'" '.($sk === $cur_sk ? 'selected' : '').'>'.lt_h(lt_channel_label($c)).'</option>'; ?></select>
          <?php if (!$wt_chs) echo '<p class="lt-alert warn">보낼 채널이 아직 없어요. <a href="'.LT_URL.'/kakao.php?tab=ch">채널 연결하기 →</a></p>'; ?>
          <p class="lt-muted" style="margin-top:4px">💡 내 채널 템플릿은 그 채널로만 보낼 수 있고, <b>리드톡 공용</b> 템플릿은 모든 채널에서 쓸 수 있어요. 1통 <?php echo number_format(lt_msg_price()); ?>원 · <a href="<?php echo LT_URL; ?>/wallet.php">충전금 <?php echo number_format(lt_wallet_balance($member['mb_id'])); ?>원</a></p>
          <?php } ?>
          <?php if ($has_key && !$tpl_js) { ?><p class="lt-muted">승인된 템플릿이 없어요. <a href="<?php echo LT_URL; ?>/kakao.php?tab=tpl">템플릿 만들기 →</a></p><?php } ?>

          <h3>템플릿 칸에 넣을 내용</h3>
          <p class="lt-muted">템플릿의 #{변수}마다 리드폼의 어떤 값을 넣을지 골라 주세요.</p>
          <div id="varBox"></div>
        </div>

        <div class="lt-card">
          <h2>② 받을 사람</h2>
          <style>.lt-info{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;border:0;background:#e0b400;color:#fff;font-weight:800;font-size:13px;line-height:1;cursor:pointer;vertical-align:middle;padding:0;margin:0 2px}
          .lt-info-box{display:none;background:#fff7d6;border:1px solid #e0b400;border-radius:8px;padding:9px 12px;margin:6px 0 4px;font-size:14px;color:#000}.lt-info-box.on{display:block}</style>
          <label>관리자 <button type="button" class="lt-info" title="관리자에 전화번호를 등록하면 리드가 접수될 때 알림톡을 같이 받아볼 수 있어요" onclick="document.getElementById('adminInfo').classList.toggle('on')">!</button> <span class="hint">· 모든 리드를 항상 함께 받아요. 한 줄에 한 명 (예: 김본부장 010-1234-5678)</span></label>
          <div class="lt-info-box" id="adminInfo">💡 관리자에 전화번호를 등록하면 리드가 접수될 때 알림톡을 같이 받아볼 수 있어요. 비워 두면 담당자에게만 가요.</div>
          <textarea name="admins" placeholder="김본부장 010-1234-5678"><?php echo lt_h($txt(json_decode($src['admins'], true))); ?></textarea>
          <label>담당자 <span class="hint">· 리드 1건마다 위에서부터 한 명씩 차례로 받아요</span></label>
          <textarea name="staff" rows="6" placeholder="박팀장 010-1111-2222&#10;이실장 010-3333-4444"><?php echo lt_h($txt(json_decode($src['staff'], true))); ?></textarea>
          <?php if (!$plan['rr']) { ?><p class="lt-alert warn" style="margin-top:8px">지금 요금제는 맨 위 담당자 1명에게만 보내요. 순서대로 나눠 받기는 프로 요금제부터 돼요.</p><?php } ?>
          <label class="lt-toggle" style="margin-top:12px"><input type="checkbox" name="reset_rr" value="1"><span class="lt-toggle-ui"></span><span>순번을 처음(맨 위 담당자)부터 다시 시작해야 할 때 눌러 주세요</span></label>
          <div class="lt-muted" style="margin-top:8px;line-height:1.7">
            리드가 들어올 때마다 담당자1 → 2 → 3 → 다시 1 순서로 넘어갑니다.<br>
            이 스위치는 저장할 때 딱 한 번 순서를 맨 위로 되돌리는 버튼이에요. 예를 들어 지금 3번 차례인데 담당자를 새로 바꿔서 1번부터 다시 시작하고 싶을 때만 켜고 저장하면 돼요. 저장한 뒤에는 저절로 꺼진 상태로 돌아와요.<br>
            그래서 담당자가 1명이면 신경 쓰지 않아도 되고, 기본값도 꺼짐이 맞아요. 기본값을 켜 두면 설정을 저장할 때마다 순서가 처음으로 돌아가서 오히려 한 사람에게 몰릴 수 있어요.
          </div>
        </div>

        <?php if (lt_is_super($mb)) { $fb_text = (string)($src['fb_text'] ?? '') !== '' ? $src['fb_text'] : lt_fb_default_text(); ?>
        <div class="lt-card">
          <h2>③ 상담 결과 받기 <span class="lt-badge orange">최고관리자 전용</span></h2>
          <div class="lt-row" style="gap:10px;justify-content:flex-start"><label class="lt-sw"><input type="checkbox" name="fb_on" value="1" <?php echo !empty($src['fb_on']) ? 'checked' : ''; ?>><i></i></label>
            <b>알림톡 맨 아래에 상담 결과 남기기 링크 붙이기</b></div>
          <p class="lt-muted" style="margin:8px 0">담당자와 관리자 알림톡에 같은 링크가 붙어요. 담당자가 안 남기면 관리자가 눌러서 남길 수 있어요. 누가 누르든 마지막에 고른 결과가 리드 목록에 표시돼요.<br>문구 안의 <b>{링크}</b> 자리에 리드마다 다른 주소가 들어가요.<br>
            템플릿 맨 아래(🔥 문구 다음)에 나오게 하려면, 템플릿 맨 아래에 <b>#{상담결과}</b> 같은 변수를 넣어 승인받고 위 ① 변수 칸에서 <b>상담 결과 남기기 문구</b>를 고르세요. 변수가 없으면 문의내용 끝에 붙어요.</p>
          <label>알림톡에 붙는 문구</label>
          <textarea name="fb_text" rows="11"><?php echo lt_h($fb_text); ?></textarea>
          <label>링크를 열면 맨 위에 보이는 안내 문구</label>
          <textarea name="fb_page" rows="3"><?php echo lt_h((string)($src['fb_page'] ?? '') !== '' ? $src['fb_page'] : lt_fb_page_default()); ?></textarea>
        </div>
        <?php } ?>

        <div class="lt-actions">
          <button class="lt-btn" onclick="document.getElementById('fAct').value='save_on'">저장하고 알림톡 켜기</button>
          <button class="lt-btn line" onclick="document.getElementById('fAct').value='save'">저장만</button>
          <button class="lt-btn gray" onclick="document.getElementById('fAct').value='test'">테스트 발송</button>
        </div>
        <p class="lt-muted">테스트 발송은 맨 위 관리자(없으면 맨 위 담당자)에게 예시 내용으로 보내요. 관리자용에는 유입 경로·담당자·접수 수 줄이 붙어요.<?php echo lt_is_super($mb) ? ' 상담 결과 받기를 켜 두면 링크도 같이 붙어요.' : ''; ?></p>
      </div>

      <div>
        <div class="lt-card">
          <h2>미리보기</h2>
          <div id="pvKK"><p class="lt-muted">템플릿을 골라 주세요.</p></div>
        </div>
        <div class="lt-card">
          <h2><?php echo $src['type'] === 'meta' ? '메타 리드폼에 들어 있는 질문 목록이에요' : '당근 리드 시트에 들어 있는 질문 목록이에요'; ?></h2>
          <?php if ($qs) { ?><ul class="lt-qa">
            <?php foreach ($qs as $q) { ?><li><b><?php echo lt_h($q['label']); ?></b>
              <?php if (!empty($q['options'])) echo '<span class="lt-muted">('.lt_h(implode(' / ', $q['options'])).')</span>'; ?></li><?php } ?>
          </ul><?php } else { ?><p class="lt-muted">질문 정보가 아직 없어요. 첫 리드가 들어오면 채워져요.</p><?php } ?>
        </div>
      </div>
    </div>
  </form>
</div>
<script>
var TPL = <?php echo json_encode($tpl_js, JSON_UNESCAPED_UNICODE); ?>;
var OPTS = <?php echo json_encode($opts, JSON_UNESCAPED_UNICODE); ?>;
var MAP = <?php echo json_encode((object)$map, JSON_UNESCAPED_UNICODE); ?>;
var GUESS = <?php echo json_encode((object)$guess, JSON_UNESCAPED_UNICODE); ?>;
var SAMPLE = {name:'홍길동', phone:'010-1234-5678', time:'<?php echo date('Y-m-d H:i'); ?>', form:<?php echo json_encode($src['name'], JSON_UNESCAPED_UNICODE); ?>, all:'✅ 질문1: 답변\n✅ 질문2: 답변', assignee:'담당자', campaign:'예시 캠페인', adset:'예시 광고 세트'};
function guess(v){
  var s = String(v).toLowerCase();
  if (/(상품|현장|업체|브랜드)/.test(s)) return 'fixed';
  if (/(폼|양식|form)/.test(s)) return 'form';
  if (/(담당)/.test(s)) return 'assignee';
  if (/(고객명|이름|성명|성함|name)/.test(s)) return 'name';
  if (/(연락처|전화|휴대폰|핸드폰|phone)/.test(s)) return 'phone';
  if (/(일시|시간|날짜|접수)/.test(s)) return 'time';
  if (/(담당)/.test(s)) return 'assignee';
  if ('adset' in OPTS && /(세트|adset)/.test(s)) return 'adset';
  if ('campaign' in OPTS && /(캠페인|campaign)/.test(s)) return 'campaign';
  if (/(문의|내용|답변|질문|요청)/.test(s)) return 'all';
  for (var k in OPTS) if (k.indexOf('q:')===0 && OPTS[k].toLowerCase().indexOf(s) !== -1) return k;
  return 'form';
}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function render(){
  var id = document.getElementById('tplSel').value, box = document.getElementById('varBox');
  box.innerHTML = '';
  if(!id || !TPL[id]){ document.getElementById('pvKK').innerHTML='<p class="lt-muted">템플릿을 골라 주세요.</p>'; return; }
  var t = TPL[id];
  if(!t.vars.length) box.innerHTML = '<p class="lt-muted">이 템플릿에는 #{변수}가 없어요. 적힌 문구 그대로 보내요.</p>';
  t.vars.forEach(function(v){
    var cur = MAP[v] ? MAP[v].type : (GUESS[v] || guess(v)), fx = MAP[v] ? (MAP[v].value||'') : '';
    if (!(cur in OPTS) && cur !== 'fixed') cur = 'form';
    var sel = '<select name="var_type[]" onchange="render2()">';
    for(var k in OPTS) sel += '<option value="'+esc(k)+'"'+(k===cur?' selected':'')+'>'+esc(OPTS[k])+'</option>';
    sel += '<option value="fixed"'+(cur==='fixed'?' selected':'')+'>직접 입력한 문구</option></select>';
    var row = document.createElement('div'); row.className='lt-row'; row.style.margin='8px 0';
    row.innerHTML = '<input type="hidden" name="var_name[]" value="'+esc(v)+'"><b class="auto" style="min-width:110px">#{'+esc(v)+'}</b>'+sel+
      '<input type="text" name="var_fixed[]" placeholder="'+(/(상품|현장|업체|브랜드)/.test(v)?'예: 그린파크 시티 (비우면 폼 이름)':'직접 입력')+'" value="'+esc(fx)+'" oninput="render2()" style="'+(cur==='fixed'?'':'display:none')+'">';
    box.appendChild(row);
  });
  render2();
}
function render2(){
  var id = document.getElementById('tplSel').value; if(!TPL[id]) return;
  var t = TPL[id], vals = {};
  document.querySelectorAll('#varBox .lt-row').forEach(function(r){
    var n = r.querySelector('[name="var_name[]"]').value, s = r.querySelector('select').value, f = r.querySelector('[name="var_fixed[]"]');
    f.style.display = s==='fixed' ? '' : 'none';
    vals[n] = s==='fixed' ? (f.value||(/(상품|현장|업체|브랜드)/.test(n)&&SAMPLE.form!==undefined?SAMPLE.form:'-')) : (SAMPLE[s] !== undefined ? SAMPLE[s] : (s.indexOf('q:')===0 ? '['+OPTS[s].replace('답변: ','')+' 답변]' : '-'));
  });
  var sub = function(x){ return String(x||'').replace(/#\{([^}]+)\}/g,function(m,n){return vals[n]!==undefined?vals[n]:m;}); };
  ltKakaoRender(document.getElementById('pvKK'), { ch: t.ch, emph: t.emph, sub: sub(t.sub), title: sub(t.title),
    content: sub(t.content), extra: sub(t.extra), buttons: t.buttons.map(sub) });
}
document.getElementById('tplSel').addEventListener('change', render);
render();
</script>
<?php lt_tail();

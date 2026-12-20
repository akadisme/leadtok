<?php
// 메타 인스턴트 양식 문구 미리보기 (메타에서 받아온 글자로 폰 화면처럼 그려 줌)
include_once(__DIR__.'/_common.php');
$lm = lt_require_member();
$mb = lt_esc($member['mb_id']);
$id = (int)lt_in('id');
$src = sql_fetch("select * from lt_source where id='{$id}' and mb_id='{$mb}' and type='meta'");
if (!$src) lt_go(LT_URL.'/forms.php', '양식을 찾을 수 없어요.', 'err');

$f = []; $err = '';
$pg = sql_fetch("select * from lt_fb_page where mb_id='{$mb}' and page_id='".lt_esc($src['page_id'])."' and active=1");
if (!$pg) $err = '페이지 연결이 끊겨 있어서 메타에서 문구를 가져오지 못했어요. 저장된 질문만 보여 드려요.';
else {
    $r = meta_form_detail($src['form_id'], lt_dec($pg['page_token']));
    lt_fb_page_track($pg, $r);
    if ($r['ok']) $f = $r['json'];
    else $err = '메타에서 문구를 가져오지 못했어요: '.$r['msg'].' (저장된 질문만 보여 드려요)';
}
$qs = !empty($f['questions']) ? meta_questions_normalize($f['questions']) : (array)json_decode($src['questions'], true);
$cc = $f['context_card'] ?? [];
$ty = $f['thank_you_page'] ?? [];
$privacy = $f['legal_content']['privacy_policy']['url'] ?? ($f['privacy_policy_url'] ?? '');
$disclaimer = $f['legal_content']['custom_disclaimer'] ?? [];

function fp_lines($v) { // 문자열 또는 문자열 배열 → 줄 목록
    if (is_array($v)) return array_values(array_filter(array_map('strval', $v), 'strlen'));
    $v = trim((string)$v);
    return $v === '' ? [] : preg_split('/\r?\n/', $v);
}
function fp_text($v) { return nl2br(lt_h(implode("\n", fp_lines($v)))); }

$qtype = isset($f['is_optimized_for_quality']) ? ($f['is_optimized_for_quality'] ? '구매 의향 높음 (제출 전 확인 화면 있음)' : '볼륨 우선') : '';
lt_head('양식 미리보기', 'forms');
?>
<style>
.fp-wrap{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:18px;align-items:start}
.fp-phone{background:#fff;border:1px solid var(--line);border-radius:22px;padding:18px 16px 20px;box-shadow:0 4px 14px rgba(0,0,0,.05)}
.fp-step{font-size:12.5px;color:var(--pri);font-weight:700;margin:0 0 10px}
.fp-page{font-size:13px;color:#888;text-align:center;margin-bottom:4px}
.fp-title{font-size:17px;font-weight:800;text-align:center;margin:0 0 10px;line-height:1.45}
.fp-body{font-size:14px;line-height:1.7;color:#333;text-align:center}
.fp-body ul{text-align:left;margin:6px 0 0;padding-left:20px}
.fp-q{margin:0 0 14px}
.fp-q b{display:block;font-size:14px;margin-bottom:6px}
.fp-in{border:1px solid #d5dbe1;border-radius:8px;padding:9px 11px;font-size:13.5px;color:#999;background:#fafbfc}
.fp-opt{border:1px solid #d5dbe1;border-radius:20px;padding:7px 12px;font-size:13.5px;margin:0 0 6px}
.fp-btn{margin-top:14px;background:#1877f2;color:#fff;border-radius:8px;text-align:center;padding:10px;font-weight:700;font-size:14px}
.fp-small{font-size:12px;color:#888;margin-top:10px;line-height:1.6;word-break:break-all}
</style>
<div class="lt-wrap">
  <h1 class="lt-h1">양식 미리보기</h1>
  <p class="lt-desc"><b><?php echo lt_h($src['name']); ?></b> · <?php echo lt_h($src['page_name']); ?> · 양식 ID <?php echo lt_h($src['form_id']); ?>
    <?php if ($qtype) echo '<br>양식 유형: <b>'.$qtype.'</b>'; ?></p>
  <p class="lt-muted" style="margin:-4px 0 14px">메타에서 받아온 글자로 그린 화면이에요. 배경 이미지와 글꼴은 실제와 조금 달라요.</p>
  <?php if ($err) echo '<div class="lt-alert warn">'.lt_h($err).'</div>'; ?>

  <div class="fp-wrap">
    <?php if ($cc) { ?>
    <div class="fp-phone">
      <p class="fp-step">① 소개</p>
      <div class="fp-page"><?php echo lt_h($src['page_name']); ?></div>
      <p class="fp-title"><?php echo lt_h($cc['title'] ?? ''); ?></p>
      <?php $lines = fp_lines($cc['content'] ?? '');
      if (($cc['style'] ?? '') === 'LIST_STYLE' && count($lines) > 1) { echo '<div class="fp-body"><ul>'; foreach ($lines as $l) echo '<li>'.lt_h($l).'</li>'; echo '</ul></div>'; }
      else echo '<div class="fp-body">'.fp_text($lines).'</div>'; ?>
      <div class="fp-btn"><?php echo lt_h($cc['button_text'] ?? '계속'); ?></div>
    </div>
    <?php } ?>

    <div class="fp-phone">
      <p class="fp-step"><?php echo $cc ? '②' : '①'; ?> 질문</p>
      <?php if (!empty($f['question_page_custom_headline'])) echo '<p class="fp-title">'.lt_h($f['question_page_custom_headline']).'</p>'; ?>
      <?php foreach ($qs as $q) { ?>
        <div class="fp-q"><b><?php echo lt_h($q['label']); ?></b>
          <?php if (!empty($q['options'])) { foreach ($q['options'] as $o) echo '<div class="fp-opt">○ '.lt_h($o).'</div>'; }
          else echo '<div class="fp-in">'.(lt_is_phone_field($q['key'], $q['label'], $q['type'] ?? '') ? '010-0000-0000 (자동 입력)' : (lt_is_name_field($q['key'], $q['label'], $q['type'] ?? '') ? '홍길동 (자동 입력)' : '답변 입력')).'</div>'; ?>
        </div>
      <?php } if (!$qs) echo '<p class="lt-muted">질문이 없어요.</p>'; ?>
      <?php foreach ((array)$disclaimer as $d) { if (!is_array($d)) continue; ?>
        <div class="fp-small"><?php if (!empty($d['title'])) echo '<b>'.lt_h($d['title']).'</b><br>'; echo fp_text($d['body']['text'] ?? ($d['body'] ?? '')); ?></div>
      <?php } ?>
      <?php if ($privacy) echo '<div class="fp-small">개인정보처리방침: '.lt_h($privacy).'</div>'; ?>
      <div class="fp-btn"><?php echo !empty($f['is_optimized_for_quality']) ? '검토 →' : '제출'; ?></div>
    </div>

    <?php if (!empty($f['is_optimized_for_quality'])) { ?>
    <div class="fp-phone">
      <p class="fp-step">③ 확인 (구매 의향 높음)</p>
      <p class="fp-title">정보를 확인해 주세요</p>
      <div class="fp-body">고객이 입력한 이름·전화번호를 한 번 더 보여 주고, 맞으면 제출을 누르게 하는 화면이에요.</div>
      <div class="fp-btn">제출</div>
    </div>
    <?php } ?>

    <?php if ($ty) { ?>
    <div class="fp-phone">
      <p class="fp-step">완료 화면</p>
      <p class="fp-title"><?php echo lt_h($ty['title'] ?? ''); ?></p>
      <div class="fp-body"><?php echo fp_text($ty['body'] ?? ''); ?></div>
      <?php if (!empty($ty['button_text'])) echo '<div class="fp-btn">'.lt_h($ty['button_text']).'</div>'; ?>
      <?php if (!empty($ty['website_url'])) echo '<div class="fp-small">연결 주소: '.lt_h($ty['website_url']).'</div>'; ?>
    </div>
    <?php } ?>
  </div>
  <p style="margin-top:18px"><a class="lt-btn line" href="<?php echo LT_URL; ?>/forms.php">← 폼·발송 설정으로</a>
    <a class="lt-btn line" href="<?php echo LT_URL; ?>/form_edit.php?id=<?php echo $id; ?>">이 양식 설정</a></p>
</div>
<?php lt_tail();

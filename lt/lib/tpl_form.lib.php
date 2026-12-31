<?php
/* =====================================================================
   알림톡 템플릿 만들기·고치기 (딜러사) — 4가지 모양
   기본형(NONE) · 강조표기형(TEXT) · 이미지첨부형(IMAGE) · 리스트형(ITEM_LIST)
   화면: lt_tpl_form_html()  저장: lt_tpl_save()  (회원 kakao_wt.php · 관리자 adm/msg.php 공용)
   ===================================================================== */
if (!defined('_GNUBOARD_')) exit;

define('LT_TPL_IMG_DIR', G5_DATA_PATH.'/lt_tpl');

/** 화면 값 → 딜러사 템플릿 값 */
function lt_tpl_post_fields()
{
    $btns = []; $ord = 1;
    $bt = (array)lt_in('btn_type', []); $bn = (array)lt_in('btn_name', []); $bm = (array)lt_in('btn_mo', []); $bp = (array)lt_in('btn_pc', []);
    foreach ($bt as $i => $t) {
        $t = preg_replace('/[^A-Z0-9]/', '', (string)$t); $name = trim((string)($bn[$i] ?? ''));
        if ($t === '' || ($name === '' && $t !== 'AC')) continue;
        $b = ['ordering' => $ord++, 'linkType' => $t, 'name' => $t === 'AC' ? '채널 추가' : mb_substr($name, 0, 14)];
        if ($t === 'WL') { $b['linkMo'] = trim((string)($bm[$i] ?? '')); if (trim((string)($bp[$i] ?? '')) !== '') $b['linkPc'] = trim((string)$bp[$i]); }
        $btns[] = $b;
    }
    // 채널 추가 버튼은 맨 위에 있어야 해요
    usort($btns, function ($a, $b) { return ($b['linkType'] === 'AC') <=> ($a['linkType'] === 'AC'); });
    foreach ($btns as $i => &$b) $b['ordering'] = $i + 1; unset($b);
    $emph = in_array(lt_in('emph'), ['TEXT', 'IMAGE', 'ITEM_LIST'], true) ? lt_in('emph') : 'NONE';
    $extra = trim(str_replace("\r\n", "\n", (string)lt_in('extra')));
    $hasAC = false; foreach ($btns as $b) if ($b['linkType'] === 'AC') $hasAC = true;
    $mtype = $extra !== '' ? ($hasAC ? 'MI' : 'EX') : ($hasAC ? 'AD' : 'BA');
    $d = ['templateName' => mb_substr(trim((string)lt_in('name')), 0, 200), 'templateMessageType' => $mtype, 'templateEmphasizeType' => $emph,
          'templateContent' => str_replace("\r\n", "\n", (string)lt_in('content')), 'categoryCode' => trim((string)lt_in('categoryCode')) ?: '999999',
          'securityFlag' => lt_in('security') ? true : false, 'buttons' => $btns];
    if ($emph === 'TEXT') { $d['templateTitle'] = mb_substr(trim((string)lt_in('emTitle')), 0, 50); $d['templateSubtitle'] = mb_substr(trim((string)lt_in('emSub')), 0, 50); }
    if ($emph === 'ITEM_LIST') {
        if (lt_in('lh_on') && trim((string)lt_in('lh_text')) !== '') $d['templateHeader'] = mb_substr(trim((string)lt_in('lh_text')), 0, 16);
        if (lt_in('hl_on') && trim((string)lt_in('hl_title')) !== '')
            $d['templateItemHighlight'] = ['title' => mb_substr(trim((string)lt_in('hl_title')), 0, 30), 'description' => mb_substr(trim((string)lt_in('hl_desc')), 0, 19)];
        if (lt_in('it_on')) {
            $list = []; $tt = (array)lt_in('it_title', []); $dd = (array)lt_in('it_desc', []);
            foreach ($tt as $i => $x) { $x = trim((string)$x); if ($x === '') continue; $list[] = ['title' => mb_substr($x, 0, 6), 'description' => mb_substr(trim((string)($dd[$i] ?? '')), 0, 23)]; }
            if ($list) {
                $d['templateItem'] = ['list' => array_slice($list, 0, 10)];
                if (trim((string)lt_in('sum_title')) !== '') $d['templateItem']['summary'] = ['title' => mb_substr(trim((string)lt_in('sum_title')), 0, 6), 'description' => mb_substr(trim((string)lt_in('sum_desc')), 0, 14)];
            }
        }
    }
    if ($extra !== '') $d['templateExtra'] = $extra;
    return $d;
}

/** 올린 이미지 확인: main(가로 500px 이상, 2:1) · thumb(가로 108px 이상, 1:1) · jpg/png · 500KB */
function lt_tpl_img_check($f, $kind)
{
    if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) return '이미지 파일을 올려 주세요.';
    if ($f['size'] > 500 * 1024) return '이미지는 500KB까지 올릴 수 있어요. (지금 '.round($f['size'] / 1024).'KB)';
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) return 'JPG 또는 PNG 이미지만 올릴 수 있어요.';
    [$w, $h] = $info;
    if ($kind === 'thumb') {
        if ($w < 108) return '썸네일은 가로 108px 이상이어야 해요.';
        if (abs($w - $h) > max(2, $w * 0.01)) return '썸네일은 가로:세로가 1:1(정사각형)이어야 해요. (지금 '.$w.'×'.$h.')';
    } else {
        if ($w < 500) return '이미지는 가로 500px 이상이어야 해요. (권장 800×400)';
        if (abs($w - $h * 2) > max(4, $w * 0.01)) return '이미지는 가로:세로가 2:1이어야 해요. (권장 800×400 · 지금 '.$w.'×'.$h.')';
    }
    return '';
}
function lt_tpl_img_local($code) { $g = glob(LT_TPL_IMG_DIR.'/'.preg_replace('/[^A-Za-z0-9_]/', '', $code).'.*'); return $g ? $g[0] : ''; }
function lt_tpl_img_keep($code, $f)
{
    if (!is_dir(LT_TPL_IMG_DIR)) { @mkdir(LT_TPL_IMG_DIR, 0755, true); @file_put_contents(LT_TPL_IMG_DIR.'/index.php', ''); }
    foreach (glob(LT_TPL_IMG_DIR.'/'.$code.'.*') ?: [] as $o) @unlink($o);
    $ext = (@getimagesize($f['tmp_name'])[2] ?? 0) === IMAGETYPE_PNG ? 'png' : 'jpg';
    $to = LT_TPL_IMG_DIR.'/'.$code.'.'.$ext;
    return @move_uploaded_file($f['tmp_name'], $to) ? $to : '';
}

/** 새로 만들기 또는 고치기 → ['ok','msg','id'] */
function lt_tpl_save($mb_id, $sk, $type, $edit_id = 0, $inspect = false)
{
    $d = lt_tpl_post_fields();
    $emph = $d['templateEmphasizeType'];
    $err = function ($m) use ($edit_id) { return ['ok' => false, 'msg' => $m, 'id' => $edit_id]; };
    if ($d['templateName'] === '' || trim($d['templateContent']) === '') return $err('템플릿 이름과 내용을 넣어 주세요.');
    $max = $emph === 'ITEM_LIST' ? 1000 : 1300;
    if (mb_strlen($d['templateContent']) + mb_strlen($d['templateExtra'] ?? '') > $max) return $err('내용과 부가정보를 합쳐 '.number_format($max).'자까지 쓸 수 있어요.');
    if ($emph === 'ITEM_LIST' && mb_strlen($d['templateExtra'] ?? '') > 200) return $err('리스트형은 부가정보를 200자까지 쓸 수 있어요.');
    if ($emph === 'TEXT' && ($d['templateTitle'] === '' || $d['templateSubtitle'] === '')) return $err('강조표기형은 강조 제목과 보조 문구를 모두 넣어 주세요.');
    if (strpos($d['templateExtra'] ?? '', '#{') !== false) return $err('부가정보에는 #{변수}를 쓸 수 없어요. 바뀌는 값은 내용에 넣어 주세요.');
    if ($emph === 'TEXT' && strpos($d['templateSubtitle'], '#{') !== false) return $err('강조 보조 문구에는 #{변수}를 쓸 수 없어요. 보낼 때 바뀌지 않고 그대로 나가요. 바뀌는 값은 강조 제목이나 내용에 넣어 주세요.');
    if ($type === 'G' && in_array($d['templateMessageType'], ['AD', 'MI'], true)) return $err('공용(그룹) 템플릿에는 [채널 추가] 버튼을 넣을 수 없어요. 버튼을 빼고 저장해 주세요.');
    if (count($d['buttons']) > 5) return $err('버튼은 5개까지 넣을 수 있어요.');
    foreach ($d['buttons'] as $b) if ($b['linkType'] === 'WL' && !preg_match('#^https?://#', $b['linkMo'] ?? '')) return $err("'".$b['name']."' 버튼의 모바일 주소를 https:// 로 시작하게 넣어 주세요.");
    $old = $edit_id ? lt_tpl_row($edit_id) : null;
    if ($old && ($old['mb_id'] !== $mb_id)) return $err('고칠 수 없는 템플릿이에요.');
    $code = $old ? $old['code'] : 'LT'.date('ymdHis').strtoupper(bin2hex(random_bytes(3)));
    if ($old) { $sk = $old['sender_key']; $type = $old['key_type']; }
    $img = $_FILES['tpl_image'] ?? null; $hasImg = !empty($img['tmp_name']);
    $imgPath = ''; $imgName = '';

    if ($emph === 'IMAGE') { // 이미지 파일을 템플릿과 같이 보내요 (고칠 때도 다시 보내야 해서 서버에 보관)
        if ($hasImg) { if ($e = lt_tpl_img_check($img, 'main')) return $err($e); $imgName = basename($img['name']); $imgPath = lt_tpl_img_keep($code, $img); if ($imgPath === '') return $err('이미지를 저장하지 못했어요. 다시 올려 주세요.'); }
        elseif ($old && ($p = lt_tpl_img_local($code))) { $imgPath = $p; $imgName = $old['image_name'] ?: basename($p); }
        else return $err('이미지첨부형은 이미지를 올려 주세요. (가로 500px 이상 · 2:1 · JPG/PNG · 500KB)');
    }
    if ($emph === 'ITEM_LIST') { // 이미지·썸네일은 먼저 올려서 주소를 받아요
        if ($hasImg) {
            if ($e = lt_tpl_img_check($img, 'main')) return $err($e);
            $u = lt_wt_img_upload('template', $img['tmp_name'], basename($img['name']));
            if (!$u['ok']) return $err('이미지 올리기 실패: '.$u['msg']);
            $d['templateImageName'] = basename($img['name']); $d['templateImageUrl'] = $u['url'];
        } elseif ($old && $old['image_url'] !== '' && !lt_in('img_del')) { $d['templateImageName'] = $old['image_name']; $d['templateImageUrl'] = $old['image_url']; }
        if (!empty($d['templateItemHighlight'])) {
            $th = $_FILES['hl_image'] ?? null; $ohl = $old ? (array)json_decode((string)$old['highlight'], true) : [];
            if (!empty($th['tmp_name'])) {
                if ($e = lt_tpl_img_check($th, 'thumb')) return $err($e);
                $u = lt_wt_img_upload('itemHighlight', $th['tmp_name'], basename($th['name']));
                if (!$u['ok']) return $err('썸네일 올리기 실패: '.$u['msg']);
                $d['templateItemHighlight']['imageUrl'] = $u['url'];
            } elseif (!empty($ohl['imageUrl']) && !lt_in('hl_img_del')) $d['templateItemHighlight']['imageUrl'] = $ohl['imageUrl'];
            if (!empty($d['templateItemHighlight']['imageUrl'])) {
                if (mb_strlen($d['templateItemHighlight']['title']) > 21) return $err('썸네일이 있으면 하이라이트 제목은 21자까지예요.');
                if (mb_strlen($d['templateItemHighlight']['description']) > 13) return $err('썸네일이 있으면 하이라이트 설명은 13자까지예요.');
            }
        }
        if (empty($d['templateImageUrl']) && empty($d['templateHeader']) && empty($d['templateItemHighlight'])) return $err('리스트형은 이미지·헤더·하이라이트 중 하나 이상을 넣어 주세요.');
        if (empty($d['templateItem']['list']) || count($d['templateItem']['list']) < 2) return $err('리스트형은 목록을 2개 이상(최대 10개) 넣어 주세요.');
    }

    if ($emph === 'IMAGE') $r = $old ? lt_wt_tpl_update_img($sk, $type, $code, array_merge(['templateCode' => $code], $d), $imgPath, $imgName)
                                    : lt_wt_tpl_create_img($sk, $type, array_merge(['templateCode' => $code], $d), $imgPath, $imgName);
    else $r = $old ? lt_wt_tpl_update($sk, $type, $code, array_merge(['templateCode' => $code], $d))
                   : lt_wt_tpl_create($sk, $type, array_merge(['templateCode' => $code], $d));
    if (!$r['ok']) return $err('템플릿 저장 실패: '.$r['msg']);
    if ($emph === 'IMAGE') $d['templateImageName'] = $imgName;
    if ($emph !== 'IMAGE' && $emph !== 'ITEM_LIST') { $d['templateImageName'] = ''; $d['templateImageUrl'] = ''; }
    $id = lt_tpl_store($mb_id, $r['data'] ?: [], array_merge(['templateHeader' => '', 'templateItemHighlight' => null, 'templateItem' => null], $d,
                       ['senderKey' => $sk, 'senderKeyType' => $type, 'templateCode' => $code, 'inspectionStatus' => 'REG', 'status' => 'R']));
    if (!$inspect) return ['ok' => true, 'msg' => '임시 저장했어요. 내용을 확인하고 [검수 신청]을 눌러 주세요.', 'id' => $id];
    // 검수 요청 (의견 · 파일 첨부)
    $comment = mb_substr(trim((string)lt_in('insp_comment')), 0, 500);
    $files = [];
    if (!empty($_FILES['insp_files']['name']) && is_array($_FILES['insp_files']['name']))
        foreach ($_FILES['insp_files']['name'] as $i => $n) {
            if ($n === '' || empty($_FILES['insp_files']['tmp_name'][$i]) || !is_uploaded_file($_FILES['insp_files']['tmp_name'][$i])) continue;
            if (!preg_match('/\.(png|jpe?g|gif|pdf|hwp|docx?)$/i', $n) || $_FILES['insp_files']['size'][$i] > 50 * 1024 * 1024) continue;
            $files[] = ['name' => $n, 'tmp_name' => $_FILES['insp_files']['tmp_name'][$i]];
        }
    $q = $files ? lt_wt_tpl_request_file($sk, $type, $code, $comment !== '' ? $comment : '검수 부탁드립니다.', $files) : lt_wt_tpl_request($sk, $type, $code, $comment);
    if ($q['ok']) { sql_query("update lt_tpl set insp='REQ', updated_at='".lt_now()."' where id='{$id}'"); lt_mail_tpl(lt_tpl_row($id), 'req'); }
    return ['ok' => true, 'msg' => $q['ok'] ? '등록하고 검수를 신청했어요. 보통 1~2 영업일 안에 결과가 나와요.' : '저장했지만 검수 신청 실패: '.$q['msg'], 'id' => $id];
}

/** 템플릿 만들기 화면 (왼쪽 입력 · 오른쪽 카톡 미리보기) */
function lt_tpl_form_html($t, $cats, $hidden = [])
{
    $t = $t ?: ['id' => 0, 'name' => '', 'content' => '', 'emph_type' => 'NONE', 'title' => '', 'subtitle' => '', 'extra' => '', 'buttons' => '[]', 'category' => '999999',
                'image_name' => '', 'image_url' => '', 'header' => '', 'highlight' => '', 'item' => '', 'security' => 0, 'code' => ''];
    $btns = lt_tpl_buttons($t);
    $hl = (array)json_decode((string)($t['highlight'] ?? ''), true);
    $it = (array)json_decode((string)($t['item'] ?? ''), true);
    $rows = $it['list'] ?? [['title' => '', 'description' => ''], ['title' => '', 'description' => '']];
    $imgUrl = $t['image_url'] ?? '';
    $emph = $t['emph_type'] ?: 'NONE';
    // 카테고리: 그룹 → 항목 두 단계로
    $groups = [];
    foreach ($cats as $c) $groups[$c['groupName'] ?? '기타'][] = ['code' => $c['code'] ?? '', 'name' => $c['name'] ?? ''];
    if (!$groups) $groups['기타'][] = ['code' => '999999', 'name' => '기타'];
    $curGroup = '기타';
    foreach ($groups as $g => $list) foreach ($list as $c) if ($c['code'] === $t['category']) $curGroup = $g;
    $types = [
        'NONE' => ['기본형', '특별한 강조 없이 글자만 보내요. 간단한 알림이나 안내 문구에 써요.'],
        'TEXT' => ['강조표기형', '말풍선 위에 강조 제목을 크게 보여 줘요. 중요한 내용을 바로 알아보게 할 때 써요.'],
        'IMAGE' => ['이미지첨부형', '말풍선 위에 이미지를 넣어요. 브랜드 느낌을 살리고 믿음을 줄 때 써요.'],
        'ITEM_LIST' => ['리스트형', '항목을 표처럼 정리해 보여 줘요. 접수 내역·예약 정보처럼 여러 항목이 있을 때 써요.'],
    ];
    $samples = [
        ['name' => '새 리드 알림(강조형)', 'emph' => 'TEXT', 'title' => '#{상품명}', 'sub' => '새 리드 알림', 'content' => "#{담당자}님, 새 문의가 접수되었어요.\n\n■ 고객명: #{고객명}\n■ 연락처: #{연락처}\n■ 접수일시: #{접수일시}\n\n#{문의내용}\n\n빠르게 연락해 보세요.", 'extra' => '', 'btn' => ['리드 보기', 'https://leadtok.kr/lt/leads.php']],
        ['name' => '방문 예약 확인', 'emph' => 'NONE', 'content' => "#{고객명}님, 방문 예약이 확정되었습니다.\n\n■ 방문일시: #{방문일시}\n■ 장소: #{장소}\n\n변경이 필요하시면 회신 부탁드립니다.", 'extra' => ''],
        ['name' => '새 리드 알림(리스트형)', 'emph' => 'ITEM_LIST', 'header' => '새 리드 접수', 'content' => "새 리드가 접수되었어요.\n#{내용}", 'items' => [['양식', '#{폼이름}'], ['이름', '#{이름}'], ['연락처', '#{연락처}']], 'extra' => ''],
        ['name' => '회원가입 환영', 'emph' => 'NONE', 'content' => "#{고객명}님, 가입해 주셔서 감사합니다.\n\n이 메시지는 회원가입 시 알림 수신에 동의한 회원님께 발송됩니다.", 'extra' => ''],
    ];
    $GLOBALS['lt_kk_codes'] = ["미소", "윙크", "방긋", "반함", "눈물", "절규", "크크", "메롱", "잘자", "잘난척", "헤롱", "놀람", "아픔", "당황", "풍선껌", "버럭", "부끄", "궁금", "흡족", "깜찍", "으으", "민망", "곤란", "잠", "행복", "안도", "우웩", "외계인", "공포", "근심", "악마", "썩소", "쳇", "야호", "좌절", "삐짐", "하트", "실연", "별", "브이", "오케이", "최고", "최악", "그만", "땀", "알약", "밥", "커피", "맥주", "소주", "와인", "치킨", "축하", "음표", "선물", "케이크", "촛불", "해", "구름", "비", "눈", "꽃", "돈", "카톡"];
    ob_start(); ?>
<div class="tp-wrap">
  <form method="post" enctype="multipart/form-data" class="tp-form" id="tpForm"><?php echo lt_token_field(); ?>
    <?php foreach ($hidden as $k => $v) echo '<input type="hidden" name="'.lt_h($k).'" value="'.lt_h($v).'">'; ?>
    <input type="hidden" name="tpl_id" value="<?php echo (int)$t['id']; ?>"><input type="hidden" name="act" id="tpAct" value="tpl_save_inspect">

    <div class="lt-card lt-form">
      <div class="lt-row" style="flex-wrap:wrap;gap:8px"><h2 style="margin:0"><?php echo $t['id'] ? '템플릿 고치기' : '새 템플릿 만들기'; ?></h2>
        <?php if (!$t['id']) { ?><div class="tp-samples"><span class="lt-muted">✨ 샘플 불러오기</span> <?php foreach ($samples as $i => $s) echo '<button type="button" class="lt-btn xs gray" data-sample="'.$i.'">'.lt_h($s['name']).'</button> '; ?></div><?php } ?></div>
      <p class="lt-muted" style="margin:6px 0 0">알림톡은 받는 사람이 꼭 알아야 하는 <b>정보성 메시지</b>만 등록할 수 있어요. (예: 상담 접수, 예약 확인, 회원가입 안내)</p>
      <div class="lt-grid c2" style="margin-top:10px">
        <div><label>카테고리 그룹</label><select id="tpCatGroup" data-native><?php foreach (array_keys($groups) as $g) echo '<option '.($g === $curGroup ? 'selected' : '').'>'.lt_h($g).'</option>'; ?></select></div>
        <div><label>카테고리</label><select name="categoryCode" id="tpCat" data-native></select></div>
      </div>
    </div>

    <div class="lt-card lt-form">
      <h2>템플릿 유형</h2>
      <div class="tp-types">
        <?php foreach ($types as $k => $v) { ?>
        <label class="tp-type"><input type="radio" name="emph" value="<?php echo $k; ?>" <?php echo $emph === $k ? 'checked' : ''; ?>>
          <span class="tp-ico tp-ico-<?php echo strtolower($k); ?>"><i></i><i></i><i></i></span><b><?php echo $v[0]; ?></b></label>
        <?php } ?>
      </div>
      <div class="tp-help" id="tpTypeHelp"></div>
    </div>

    <div class="lt-card lt-form">
      <h2>템플릿 내용</h2>
      <label>템플릿 이름 <span class="hint">· 받는 사람에게는 보이지 않아요 (예: 상담 접수 알림)</span></label>
      <input type="text" name="name" id="tpName" value="<?php echo lt_h($t['name']); ?>" maxlength="100" required>
      <div class="tp-only tp-TEXT">
        <label>강조 보조 문구 <span class="hint">· 50자 이내 · <b>변수 사용 불가</b></span> <span class="tp-cnt" id="tpSubCnt"></span></label><input type="text" name="emSub" id="tpSub" value="<?php echo lt_h($t['subtitle']); ?>" maxlength="50" placeholder="예: 상담 안내">
        <label>강조 제목 <span class="hint">· 50자 이내 · 변수 사용 가능</span> <span class="tp-cnt" id="tpTitleCnt"></span></label><input type="text" name="emTitle" id="tpTitle" value="<?php echo lt_h($t['title']); ?>" maxlength="50" placeholder="예: 상담 접수 완료">
      </div>
      <label>내용 <span class="hint">· 바뀌는 곳은 #{고객명} 처럼 써요</span></label>
      <textarea name="content" id="tpContent" rows="9" required placeholder="#{고객명}님, 상담 신청이 접수되었습니다."><?php echo lt_h($t['content']); ?></textarea>
      <div class="tp-tools">
        <button type="button" class="lt-btn xs" data-pop="tpKakao" style="background:#fee500;color:#3c1e1e">💬 카카오 이모티콘</button>
        <button type="button" class="lt-btn xs gray" data-pop="tpEmoji">😊 이모티콘</button>
        <button type="button" class="lt-btn xs gray" data-pop="tpSpecial">♣ 특수문자</button>
        <button type="button" class="lt-btn xs gray" id="tpAddVar">{ } 변수 추가</button>
        <?php foreach (['고객명', '연락처', '접수일시', '상품명', '담당자'] as $v) echo '<button type="button" class="lt-btn xs line" data-v="#{'.$v.'}">#{'.$v.'}</button>'; ?>
      </div>
      <div class="tp-pop" id="tpKakao"><div class="tp-pophelp">카카오톡에서 이모티콘 그림으로 바뀌어 보여요. 미리보기에는 글자로 보여요.</div><button type="button" class="tp-kk" data-ins="(미소)">(미소)</button><button type="button" class="tp-kk" data-ins="(윙크)">(윙크)</button><button type="button" class="tp-kk" data-ins="(방긋)">(방긋)</button><button type="button" class="tp-kk" data-ins="(반함)">(반함)</button><button type="button" class="tp-kk" data-ins="(눈물)">(눈물)</button><button type="button" class="tp-kk" data-ins="(절규)">(절규)</button><button type="button" class="tp-kk" data-ins="(크크)">(크크)</button><button type="button" class="tp-kk" data-ins="(메롱)">(메롱)</button><button type="button" class="tp-kk" data-ins="(잘자)">(잘자)</button><button type="button" class="tp-kk" data-ins="(잘난척)">(잘난척)</button><button type="button" class="tp-kk" data-ins="(헤롱)">(헤롱)</button><button type="button" class="tp-kk" data-ins="(놀람)">(놀람)</button><button type="button" class="tp-kk" data-ins="(아픔)">(아픔)</button><button type="button" class="tp-kk" data-ins="(당황)">(당황)</button><button type="button" class="tp-kk" data-ins="(풍선껌)">(풍선껌)</button><button type="button" class="tp-kk" data-ins="(버럭)">(버럭)</button><button type="button" class="tp-kk" data-ins="(부끄)">(부끄)</button><button type="button" class="tp-kk" data-ins="(궁금)">(궁금)</button><button type="button" class="tp-kk" data-ins="(흡족)">(흡족)</button><button type="button" class="tp-kk" data-ins="(깜찍)">(깜찍)</button><button type="button" class="tp-kk" data-ins="(으으)">(으으)</button><button type="button" class="tp-kk" data-ins="(민망)">(민망)</button><button type="button" class="tp-kk" data-ins="(곤란)">(곤란)</button><button type="button" class="tp-kk" data-ins="(잠)">(잠)</button><button type="button" class="tp-kk" data-ins="(행복)">(행복)</button><button type="button" class="tp-kk" data-ins="(안도)">(안도)</button><button type="button" class="tp-kk" data-ins="(우웩)">(우웩)</button><button type="button" class="tp-kk" data-ins="(외계인)">(외계인)</button><button type="button" class="tp-kk" data-ins="(공포)">(공포)</button><button type="button" class="tp-kk" data-ins="(근심)">(근심)</button><button type="button" class="tp-kk" data-ins="(악마)">(악마)</button><button type="button" class="tp-kk" data-ins="(썩소)">(썩소)</button><button type="button" class="tp-kk" data-ins="(쳇)">(쳇)</button><button type="button" class="tp-kk" data-ins="(야호)">(야호)</button><button type="button" class="tp-kk" data-ins="(좌절)">(좌절)</button><button type="button" class="tp-kk" data-ins="(삐짐)">(삐짐)</button><button type="button" class="tp-kk" data-ins="(하트)">(하트)</button><button type="button" class="tp-kk" data-ins="(실연)">(실연)</button><button type="button" class="tp-kk" data-ins="(별)">(별)</button><button type="button" class="tp-kk" data-ins="(브이)">(브이)</button><button type="button" class="tp-kk" data-ins="(오케이)">(오케이)</button><button type="button" class="tp-kk" data-ins="(최고)">(최고)</button><button type="button" class="tp-kk" data-ins="(최악)">(최악)</button><button type="button" class="tp-kk" data-ins="(그만)">(그만)</button><button type="button" class="tp-kk" data-ins="(땀)">(땀)</button><button type="button" class="tp-kk" data-ins="(알약)">(알약)</button><button type="button" class="tp-kk" data-ins="(밥)">(밥)</button><button type="button" class="tp-kk" data-ins="(커피)">(커피)</button><button type="button" class="tp-kk" data-ins="(맥주)">(맥주)</button><button type="button" class="tp-kk" data-ins="(소주)">(소주)</button><button type="button" class="tp-kk" data-ins="(와인)">(와인)</button><button type="button" class="tp-kk" data-ins="(치킨)">(치킨)</button><button type="button" class="tp-kk" data-ins="(축하)">(축하)</button><button type="button" class="tp-kk" data-ins="(음표)">(음표)</button><button type="button" class="tp-kk" data-ins="(선물)">(선물)</button><button type="button" class="tp-kk" data-ins="(케이크)">(케이크)</button><button type="button" class="tp-kk" data-ins="(촛불)">(촛불)</button><button type="button" class="tp-kk" data-ins="(해)">(해)</button><button type="button" class="tp-kk" data-ins="(구름)">(구름)</button><button type="button" class="tp-kk" data-ins="(비)">(비)</button><button type="button" class="tp-kk" data-ins="(눈)">(눈)</button><button type="button" class="tp-kk" data-ins="(꽃)">(꽃)</button><button type="button" class="tp-kk" data-ins="(돈)">(돈)</button><button type="button" class="tp-kk" data-ins="(카톡)">(카톡)</button></div>
      <div class="tp-pop" id="tpEmoji"><?php foreach (['😊', '😀', '🙂', '😉', '😍', '🥰', '👍', '👏', '🙏', '💪', '✅', '☑️', '✔️', '❗', '❓', '⭐', '🌟', '✨', '🎉', '🎁', '📢', '📌', '📍', '📅', '⏰', '📞', '☎️', '📱', '💬', '🏠', '🏢', '🔑', '💰', '💳', '🚗', '🔔', '❤️', '💙', '🌸', '☀️'] as $e) echo '<button type="button" data-ins="'.$e.'">'.$e.'</button>'; ?></div>
      <div class="tp-pop" id="tpSpecial"><?php foreach (['■', '□', '▶', '▷', '●', '○', '◆', '◇', '★', '☆', '※', '♣', '♠', '♥', '♡', '☞', '→', '←', '↑', '↓', '·', '─', '━', '【', '】', '「', '」', '『', '』', '<', '>', '①', '②', '③', '④', '⑤', '♪', '☎', '✉', '℃'] as $e) echo '<button type="button" data-ins="'.lt_h($e).'">'.lt_h($e).'</button>'; ?></div>
      <label>부가정보 <span class="hint">· 말풍선 아래 회색 글씨 · 변수 사용 불가 (선택)</span></label>
      <textarea name="extra" id="tpExtra" rows="2" placeholder="예: 고객센터 운영시간 오전 9시 ~ 오후 6시"><?php echo lt_h($t['extra']); ?></textarea>
      <div class="lt-muted" id="tpCount" style="margin-top:4px"></div>
      <label class="lt-toggle" style="margin-top:12px"><input type="checkbox" name="security" value="1" <?php echo !empty($t['security']) ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>🔒 보안 템플릿 <span class="lt-muted">· 모바일 카카오톡에서만 내용이 보여요 (인증번호·비밀번호 등)</span></span></label>
    </div>

    <div class="lt-card lt-form tp-only tp-IMAGE tp-ITEM_LIST">
      <h2>알림톡 이미지 <span class="tp-only tp-ITEM_LIST lt-muted" style="font-size:14px;font-weight:400">(선택)</span></h2>
      <ul class="tp-guide"><li>가로 500px 이상 (권장 800×400)</li><li>가로:세로 비율 2:1</li><li>JPG · PNG / 최대 500KB</li><li>이미지 속 글자는 짧게 · 광고 문구는 반려돼요</li></ul>
      <label class="tp-drop"><input type="file" name="tpl_image" id="tpImg" accept="image/jpeg,image/png"><span>📤 이미지 올리기 (JPG, PNG)<br><small>여기를 눌러 파일을 골라 주세요</small></span></label>
      <?php if ($imgUrl) { ?><div class="lt-muted" style="margin-top:6px">지금 이미지: <?php echo lt_h($t['image_name'] ?: '등록됨'); ?> <span class="tp-only tp-ITEM_LIST"><label style="display:inline"><input type="checkbox" name="img_del" value="1"> 빼기</label></span></div><?php } ?>
    </div>

    <div class="lt-card lt-form tp-only tp-ITEM_LIST">
      <h2>아이템 리스트 설정</h2>
      <p class="lt-muted" style="margin-top:-4px">이미지·헤더·하이라이트 중 하나 이상, 목록은 2~10개 넣어요.</p>
      <div class="tp-sec"><label class="lt-toggle"><input type="checkbox" name="lh_on" value="1" <?php echo !empty($t['header']) ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>헤더 사용</span></label>
        <input type="text" name="lh_text" id="tpHeader" maxlength="16" value="<?php echo lt_h($t['header']); ?>" placeholder="헤더 · 16자 이내 · 변수 가능"></div>
      <div class="tp-sec"><label class="lt-toggle"><input type="checkbox" name="hl_on" value="1" <?php echo $hl ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>하이라이트 사용</span></label>
        <div class="lt-grid c2"><input type="text" name="hl_title" id="tpHlT" maxlength="30" value="<?php echo lt_h($hl['title'] ?? ''); ?>" placeholder="하이라이트 제목 · 30자 (썸네일 있으면 21자)">
          <input type="text" name="hl_desc" id="tpHlD" maxlength="19" value="<?php echo lt_h($hl['description'] ?? ''); ?>" placeholder="하이라이트 설명 · 19자 (썸네일 있으면 13자)"></div>
        <label class="tp-drop small"><input type="file" name="hl_image" id="tpHlImg" accept="image/jpeg,image/png"><span>썸네일 올리기 (선택) · 1:1 정사각형 · 가로 108px 이상</span></label>
        <?php if (!empty($hl['imageUrl'])) echo '<div class="lt-muted">지금 썸네일 있음 <label style="display:inline"><input type="checkbox" name="hl_img_del" value="1"> 빼기</label></div>'; ?></div>
      <div class="tp-sec"><label class="lt-toggle"><input type="checkbox" name="it_on" value="1" <?php echo !empty($it['list']) || !$t['id'] ? 'checked' : ''; ?>><span class="lt-toggle-ui"></span><span>목록 사용 <span class="lt-muted">(2개 이상)</span></span></label>
        <div id="tpItems"><?php foreach ($rows as $r) { ?>
          <div class="tp-item"><input type="text" name="it_title[]" maxlength="6" value="<?php echo lt_h($r['title'] ?? ''); ?>" placeholder="항목 · 6자"><input type="text" name="it_desc[]" maxlength="23" value="<?php echo lt_h($r['description'] ?? ''); ?>" placeholder="내용 · 23자 · 변수 가능"><button type="button" class="lt-btn xs gray tp-del">✕</button></div>
        <?php } ?></div>
        <button type="button" class="lt-btn xs gray" id="tpAddItem">+ 목록 추가</button>
        <div class="lt-grid c2" style="margin-top:10px"><input type="text" name="sum_title" id="tpSumT" maxlength="6" value="<?php echo lt_h($it['summary']['title'] ?? ''); ?>" placeholder="요약 제목 (선택) · 6자 · 예: 결제금액">
          <input type="text" name="sum_desc" id="tpSumD" maxlength="14" value="<?php echo lt_h($it['summary']['description'] ?? ''); ?>" placeholder="요약 내용 · 14자 · 숫자·화폐단위"></div></div>
    </div>

    <div class="lt-card lt-form">
      <h2>알림톡 버튼 <span class="lt-muted" style="font-size:14px;font-weight:400">(선택 · 최대 5개)</span></h2>
      <div id="tpBtns">
        <?php for ($i = 0; $i < 5; $i++) { $b = $btns[$i] ?? []; $bt = $b['linkType'] ?? ''; ?>
        <div class="tp-btn" style="<?php echo $b ? '' : 'display:none'; ?>">
          <select name="btn_type[]" data-native><option value="">없음</option><?php foreach (['WL' => '웹링크', 'AC' => '채널 추가', 'BK' => '봇 키워드', 'MD' => '메시지 전달', 'DS' => '배송 조회'] as $k => $v) echo '<option value="'.$k.'" '.($bt === $k ? 'selected' : '').'>'.$v.'</option>'; ?></select>
          <input type="text" name="btn_name[]" placeholder="버튼 이름 · 14자" maxlength="14" value="<?php echo lt_h($b['name'] ?? ''); ?>">
          <input type="url" name="btn_mo[]" placeholder="모바일 주소 https://" value="<?php echo lt_h($b['linkMo'] ?? ''); ?>">
          <input type="url" name="btn_pc[]" placeholder="PC 주소 (선택)" value="<?php echo lt_h($b['linkPc'] ?? ''); ?>">
          <button type="button" class="lt-btn xs gray tp-bdel">✕</button>
        </div><?php } ?>
      </div>
      <button type="button" class="lt-btn xs gray" id="tpAddBtn">+ 버튼 추가</button>
      <p class="lt-muted" style="margin:8px 0 0">· 웹링크 주소에는 변수를 넣을 수 있어요 (예: https://site.kr/#{번호}) · 채널 추가 버튼은 맨 위에 놓여요</p>
    </div>

    <div class="lt-card lt-form"><h2>사용 변수 목록</h2><div id="tpVarList" class="lt-muted">지금 템플릿에 변수가 없어요.</div></div>

    <div class="lt-card lt-form">
      <label class="lt-toggle"><input type="checkbox" id="tpInspect" checked><span class="lt-toggle-ui"></span><span><b>등록하면서 바로 검수 요청</b></span></label>
      <div id="tpInspBox">
        <div class="tp-help" style="margin-top:10px">ℹ️ <b>의견 제출 안내</b> · 카카오 검수자가 참고할 의견이에요. 받는 사람에게는 보이지 않아요.</div>
        <label>검수자 참고 의견 (선택)</label>
        <textarea name="insp_comment" rows="3" maxlength="500" placeholder="예) 상담을 신청한 고객에게만 보내는 접수 안내 메시지입니다."></textarea>
        <label class="tp-drop small"><input type="file" name="insp_files[]" multiple accept=".png,.jpg,.jpeg,.gif,.pdf,.hwp,.doc,.docx"><span>📎 검수팀에 전달할 파일 첨부 (선택) · png·jpg·gif·pdf·hwp·doc · 최대 5개</span></label>
      </div>
      <div class="tp-warn"><b>⛔ 이런 경우 반려돼요</b><ul><li>광고성 내용 (할인·이벤트·홍보 문구)</li><li>받는 사람과 보내는 이유가 분명하지 않은 내용</li><li>혜택을 조건으로 개인정보 입력 등을 유도하는 내용</li><li>앱 설치를 유도하는 내용</li></ul></div>
      <label style="display:flex;gap:8px;align-items:center;margin-top:12px;font-weight:600"><input type="checkbox" id="tpAgree" style="width:auto"> 위 내용을 확인했고, 해당하는 내용이 없어요.</label>
      <div class="lt-actions"><button class="lt-btn" id="tpSubmit" disabled><?php echo $t['id'] ? '템플릿 고치기 완료' : '템플릿 등록 완료'; ?></button>
        <button type="submit" class="lt-btn gray" id="tpDraft" formnovalidate>💾 임시 저장</button>
        <a class="lt-btn gray" href="javascript:history.back()">취소</a></div>
      <p class="lt-muted">· 검수는 보통 1~2 영업일 걸려요 · 승인된 뒤 한 번이라도 보낸 템플릿은 고칠 수 없어요</p>
    </div>
  </form>

  <div class="tp-prev-wrap"><div class="tp-prev"><div class="tp-date"><?php echo date('Y년 n월 j일'); ?></div><div class="tp-ch">채널명</div>
    <div class="tp-bubble"><div class="tp-head">알림톡 도착</div><div id="pvImg"></div>
      <div class="tp-body"><div id="pvList"></div><div class="tp-emsub" id="pvSub"></div><div class="tp-emtitle" id="pvTitle"></div><div id="pvContent" class="tp-text"></div><div id="pvExtra" class="tp-extra"></div><div id="pvBtns"></div></div></div>
    <p class="tp-note">미리보기는 실제 휴대폰과 조금 다를 수 있어요.</p></div></div>
</div>
<style>.tp-wrap{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px;align-items:start}@media(max-width:900px){.tp-wrap{grid-template-columns:minmax(0,1fr)}.tp-prev-wrap{order:-1;position:static!important}}
.tp-form .lt-card{margin-bottom:14px}.tp-prev-wrap{position:sticky;top:80px}.tp-prev{background:#b2c7d9;border-radius:16px;padding:14px 14px 10px;min-height:260px}
.tp-date{text-align:center;font-size:12px;color:#556;margin-bottom:10px}.tp-ch{font-size:13px;color:#333;margin-bottom:6px}
.tp-bubble{background:#fff;border-radius:4px 14px 14px 14px;overflow:hidden;max-width:290px;box-shadow:0 1px 2px rgba(0,0,0,.08)}.tp-head{background:#fee500;font-weight:800;padding:9px 13px;font-size:13px}
#pvImg img{display:block;width:100%;aspect-ratio:2/1;object-fit:cover;background:#f2f2f2}
.tp-body{padding:13px}.tp-emsub{font-size:12px;color:#888}.tp-emtitle{font-size:18px;font-weight:800;margin:2px 0 10px}.tp-text{white-space:pre-wrap;font-size:13.5px;line-height:1.6;word-break:break-all}
.tp-extra{white-space:pre-wrap;font-size:12px;color:#888;margin-top:10px}.tp-pbtn{display:block;text-align:center;background:#f1f3f5;border-radius:6px;padding:9px;margin-top:8px;font-size:13.5px}
.tp-pbtn.ac{background:#fee500;font-weight:700}.tp-note{text-align:center;font-size:11.5px;color:#556;margin:8px 0 0}
.tp-lh{font-weight:700;font-size:13px;padding-bottom:8px;border-bottom:1px solid #eee;margin-bottom:8px}.tp-lhl{display:flex;justify-content:space-between;gap:8px;align-items:center;padding-bottom:8px;border-bottom:1px solid #eee;margin-bottom:8px}
.tp-lhl b{display:block;font-size:15px}.tp-lhl small{color:#888}.tp-lhl img{width:44px;height:44px;border-radius:6px;object-fit:cover}
.tp-lrow{display:flex;justify-content:space-between;font-size:12.5px;padding:2px 0}.tp-lrow span:first-child{color:#888}.tp-lsum{display:flex;justify-content:space-between;font-weight:800;border-top:1px solid #eee;margin-top:6px;padding-top:6px}
.tp-lend{border-bottom:1px solid #eee;margin:8px 0}
.tp-types{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}@media(max-width:600px){.tp-types{grid-template-columns:repeat(2,1fr)}}
.tp-type{border:2px solid var(--line);border-radius:12px;padding:14px 8px 10px;text-align:center;cursor:pointer;margin:0;background:#fff}.tp-type input{display:none}
.tp-type:has(input:checked){border-color:var(--pri);background:var(--pri-l)}.tp-type b{display:block;margin-top:8px;font-size:14px}
.tp-ico{display:inline-block;width:46px;height:34px;border-radius:5px;background:#f1f3f5;position:relative;overflow:hidden;vertical-align:middle}
.tp-ico i{position:absolute;left:7px;height:3px;border-radius:2px;background:#adb5bd}.tp-ico:before{content:'';position:absolute;left:0;right:0;top:0;height:7px;background:#fee500}
.tp-ico i:nth-child(1){top:12px;width:26px}.tp-ico i:nth-child(2){top:18px;width:32px}.tp-ico i:nth-child(3){top:24px;width:20px}
.tp-ico-text i:nth-child(1){height:5px;width:28px;background:#495057}.tp-ico-image:after{content:'';position:absolute;left:4px;right:4px;top:9px;height:12px;background:#a5d8ff;border-radius:2px}.tp-ico-image i{top:25px!important}.tp-ico-image i:nth-child(2),.tp-ico-image i:nth-child(3){display:none}
.tp-ico-item_list i{left:7px;width:12px!important}.tp-ico-item_list i:nth-child(1){box-shadow:16px 0 0 #adb5bd}.tp-ico-item_list i:nth-child(2){box-shadow:16px 0 0 #adb5bd}.tp-ico-item_list i:nth-child(3){box-shadow:16px 0 0 #adb5bd}
.tp-help{background:#f1f5f9;border-radius:10px;padding:10px 12px;font-size:13px;color:#445;margin-top:12px}.tp-only{display:none}
.tp-tools{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0}.tp-pop{display:none;flex-wrap:wrap;gap:2px;border:1px solid var(--line);border-radius:10px;padding:8px;margin-bottom:8px;background:#fff}.tp-pop.on{display:flex}
.tp-cnt{float:right;font-size:12.5px;font-weight:600;color:#667}.tp-pophelp{width:100%;font-size:12.5px;color:#667;margin:0 0 6px}.tp-pop .tp-kk{width:auto;height:30px;font-size:13px;padding:0 8px;background:#fffbe0;margin:2px}.tp-kkv{display:inline-block;background:#fee500;color:#3c1e1e;border-radius:999px;padding:0 6px;font-size:12px;font-weight:700}
.tp-pop button{border:0;background:none;font-size:20px;width:38px;height:38px;border-radius:8px;cursor:pointer}.tp-pop button:hover{background:#f1f3f5}
.tp-guide{margin:0 0 10px;padding-left:18px;color:#556;font-size:13px;line-height:1.7}.tp-drop{display:block;border:2px dashed var(--line);border-radius:12px;padding:18px;text-align:center;cursor:pointer;margin:6px 0 0;background:#fafbfc;font-weight:600}
.tp-drop small{font-weight:400;color:#778}.tp-drop input{display:block;margin:0 auto 6px;font-size:13px}.tp-drop.small{padding:10px;font-weight:500;font-size:13px}
.tp-sec{border-top:1px solid #eef1f4;padding:12px 0}.tp-sec:first-of-type{border-top:0}.tp-item,.tp-btn{display:grid;grid-template-columns:110px 1fr 40px;gap:6px;margin-bottom:6px}
.tp-btn{grid-template-columns:130px 1fr 1.3fr 1fr 40px}@media(max-width:700px){.tp-btn{grid-template-columns:1fr 1fr}.tp-btn .tp-bdel{grid-column:2}}
.tp-warn{background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:12px 14px;margin-top:14px;font-size:13px}.tp-warn b{color:#c2410c}.tp-warn ul{margin:6px 0 0;padding-left:18px;line-height:1.7}
#tpSubmit:disabled{opacity:.45;cursor:not-allowed}.tp-vchip{display:inline-block;background:var(--pri-l);color:var(--pri-d);border-radius:999px;padding:3px 10px;margin:2px;font-size:13px;font-weight:600}</style>
<script>
(function(){
  var $=function(i){return document.getElementById(i)}, F=$('tpForm');
  var CATS=<?php echo json_encode($groups, JSON_UNESCAPED_UNICODE); ?>, CUR=<?php echo json_encode((string)$t['category']); ?>;
  var HELP=<?php echo json_encode(array_map(function ($v) { return $v[1]; }, $types), JSON_UNESCAPED_UNICODE); ?>;
  var SAMPLES=<?php echo json_encode($samples, JSON_UNESCAPED_UNICODE); ?>;
  var IMG=<?php echo json_encode($imgUrl); ?>, HLIMG=<?php echo json_encode((string)($hl['imageUrl'] ?? '')); ?>;
  function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
  var KK=<?php echo json_encode($GLOBALS['lt_kk_codes'] ?? []); ?>;
  function hl(s){return esc(s).replace(/#\{([^}]+)\}/g,'<b style="color:#0b7d73">#{$1}</b>').replace(/\(([가-힣a-z]{1,4})\)/g,function(m,k){return KK.indexOf(k)>=0?'<span class="tp-kkv">'+m+'</span>':m})}
  function emph(){var r=F.querySelector('input[name=emph]:checked');return r?r.value:'NONE'}
  function catFill(){var g=$('tpCatGroup').value,s=$('tpCat');s.innerHTML='';(CATS[g]||[]).forEach(function(c){var o=document.createElement('option');o.value=c.code;o.textContent=c.name+' ('+c.code+')';if(c.code===CUR)o.selected=true;s.appendChild(o)})}
  $('tpCatGroup').addEventListener('change',function(){CUR='';catFill()}); catFill();
  function on(n){var e=F.querySelector('[name='+n+']');return e&&e.checked}
  function draw(){
    var t=emph(); F.querySelectorAll('.tp-only').forEach(function(e){e.style.display=e.classList.contains('tp-'+t)?(e.tagName==='SPAN'?'inline':'block'):'none'});
    function bl(x){var n=0;for(var c of x)n+=c.charCodeAt(0)<128?1:2;return n}
    (function(){var n=$('tpSub').value.length;$('tpSubCnt').textContent=n+' / 50자';$('tpSubCnt').style.color=n>=50?'#d63c3c':''})();
    (function(){var v=$('tpTitle').value,n=v.length,fixed=v.replace(/#\{[^}]+\}/g,''),fb=bl(fixed),hasVar=/#\{/.test(v),left=Math.floor((50-fb)/2);
      var msg=n+' / 50자';if(hasVar)msg+=' · 보낼 때 변수 자리에 한글 약 '+Math.max(0,left)+'자까지';else if(fb>50)msg+=' · 보낼 때 잘려요(한글 약 25자까지)';
      $('tpTitleCnt').textContent=msg;$('tpTitleCnt').style.color=(n>=50||fb>50||(hasVar&&left<8))?'#d63c3c':''})();
    $('tpTypeHelp').innerHTML='<b>도움말</b> · '+esc(HELP[t]);
    $('pvTitle').innerHTML=t==='TEXT'?hl($('tpTitle').value||'강조 제목'):''; $('pvSub').innerHTML=t==='TEXT'?($('tpSub').value.indexOf('#{')>=0?'<span style="color:#d63c3c">⚠️ 보조 문구에는 변수를 쓸 수 없어요</span>':esc($('tpSub').value)):'';
    var showImg=(t==='IMAGE'||t==='ITEM_LIST')&&IMG&&!(t==='ITEM_LIST'&&on('img_del'));
    $('pvImg').innerHTML=showImg?'<img src="'+esc(IMG)+'" alt="">':(t==='IMAGE'?'<div style="aspect-ratio:2/1;background:#f1f3f5;display:flex;align-items:center;justify-content:center;color:#99a;font-size:13px">이미지를 올리면 여기에 보여요</div>':'');
    var L='';
    if(t==='ITEM_LIST'){
      if(on('lh_on')&&$('tpHeader').value) L+='<div class="tp-lh">'+hl($('tpHeader').value)+'</div>';
      if(on('hl_on')&&$('tpHlT').value) L+='<div class="tp-lhl"><div><b>'+hl($('tpHlT').value)+'</b><small>'+hl($('tpHlD').value)+'</small></div>'+(HLIMG&&!on('hl_img_del')?'<img src="'+esc(HLIMG)+'">':'')+'</div>';
      if(on('it_on')){var rows='';F.querySelectorAll('.tp-item').forEach(function(r){var a=r.children[0].value,b=r.children[1].value;if(a)rows+='<div class="tp-lrow"><span>'+esc(a)+'</span><span>'+hl(b)+'</span></div>'});
        if($('tpSumT').value) rows+='<div class="tp-lsum"><span>'+esc($('tpSumT').value)+'</span><span>'+hl($('tpSumD').value)+'</span></div>';
        if(rows) L+=rows+'<div class="tp-lend"></div>';}
    }
    $('pvList').innerHTML=L;
    $('pvContent').innerHTML=hl($('tpContent').value)||'<span style="color:#aaa">내용을 쓰면 여기에 보여요</span>';
    $('pvExtra').textContent=$('tpExtra').value;
    var max=t==='ITEM_LIST'?1000:1300, n=$('tpContent').value.length+$('tpExtra').value.length;
    $('tpCount').innerHTML='지금 <b style="color:'+(n>max?'#d63c3c':'inherit')+'">'+n.toLocaleString()+'</b>자 / 최대 '+max.toLocaleString()+'자'+(t==='ITEM_LIST'?' · 부가정보 200자':'');
    var h='',ac='';F.querySelectorAll('.tp-btn').forEach(function(r){if(r.style.display==='none')return;var ty=r.querySelector('select').value,nm=r.querySelector('input').value;
      r.querySelectorAll('input[type=url]').forEach(function(u){u.style.visibility=ty==='WL'?'':'hidden'}); r.querySelector('input[type=text]').style.visibility=ty==='AC'?'hidden':'';
      if(ty==='AC')ac='<span class="tp-pbtn ac">💬 채널 추가</span>';else if(ty)h+='<span class="tp-pbtn">'+esc(nm||'버튼')+'</span>'});
    $('pvBtns').innerHTML=(ac?'<div class="tp-extra">채널 추가하고 이 채널의 마케팅 메시지 등을 카카오톡으로 받기</div>':'')+ac+h;
    var all=[$('tpContent').value,$('tpTitle').value,$('tpSub').value,$('tpHeader').value,$('tpHlT').value,$('tpHlD').value,$('tpSumD').value];
    F.querySelectorAll('.tp-item input:nth-child(2),input[name="btn_mo[]"],input[name="btn_pc[]"]').forEach(function(e){all.push(e.value)});
    var seen={},vs=[];all.join(' ').replace(/#\{([^}]+)\}/g,function(m,k){if(!seen[k]){seen[k]=1;vs.push(k)}});
    $('tpVarList').innerHTML=vs.length?vs.map(function(v){return '<span class="tp-vchip">#{'+esc(v)+'}</span>'}).join('')+'<div style="margin-top:6px">보낼 때 이 칸들에 실제 값이 들어가요.</div>':'지금 템플릿에 변수가 없어요.';
  }
  F.addEventListener('input',draw); F.addEventListener('change',draw);
  var last=$('tpContent'); F.querySelectorAll('input[type=text],textarea').forEach(function(e){e.addEventListener('focus',function(){last=e})});
  function ins(v){var c=last||$('tpContent'),p=c.selectionStart==null?c.value.length:c.selectionStart;c.value=c.value.slice(0,p)+v+c.value.slice(c.selectionEnd||p);c.focus();c.selectionStart=c.selectionEnd=p+v.length;draw()}
  F.querySelectorAll('[data-v]').forEach(function(b){b.addEventListener('click',function(){ins(b.dataset.v)})});
  F.querySelectorAll('[data-ins]').forEach(function(b){b.addEventListener('click',function(){ins(b.dataset.ins)})});
  F.querySelectorAll('[data-pop]').forEach(function(b){b.addEventListener('click',function(){var p=$(b.dataset.pop),o=p.classList.contains('on');F.querySelectorAll('.tp-pop').forEach(function(x){x.classList.remove('on')});if(!o)p.classList.add('on')})});
  $('tpAddVar').addEventListener('click',function(){var n=prompt('변수 이름을 넣어 주세요 (예: 방문일시)');if(n&&n.trim())ins('#{'+n.trim().replace(/[#{}]/g,'')+'}')});
  function readImg(inp,cb){inp.addEventListener('change',function(){var f=inp.files[0];if(!f)return;var r=new FileReader();r.onload=function(){cb(r.result)};r.readAsDataURL(f)})}
  readImg($('tpImg'),function(u){IMG=u;draw()}); readImg($('tpHlImg'),function(u){HLIMG=u;draw()});
  function bindItem(r){r.querySelector('.tp-del').addEventListener('click',function(){if(F.querySelectorAll('.tp-item').length>2){r.remove();draw()}else{r.querySelectorAll('input').forEach(function(i){i.value=''});draw()}})}
  F.querySelectorAll('.tp-item').forEach(bindItem);
  $('tpAddItem').addEventListener('click',function(){var it=F.querySelectorAll('.tp-item');if(it.length>=10)return alert('목록은 10개까지 넣을 수 있어요.');var c=it[0].cloneNode(true);c.querySelectorAll('input').forEach(function(i){i.value=''});$('tpItems').appendChild(c);bindItem(c);draw()});
  $('tpAddBtn').addEventListener('click',function(){var h=[].filter.call(F.querySelectorAll('.tp-btn'),function(r){return r.style.display==='none'});if(!h[0])return alert('버튼은 5개까지예요.');h[0].style.display='';var s=h[0].querySelector('select');if(!s.value)s.value='WL';draw()});
  F.querySelectorAll('.tp-bdel').forEach(function(b){b.addEventListener('click',function(){var r=b.parentNode;r.style.display='none';r.querySelector('select').value='';r.querySelectorAll('input').forEach(function(i){i.value=''});draw()})});
  F.querySelectorAll('[data-sample]').forEach(function(b){b.addEventListener('click',function(){var s=SAMPLES[b.dataset.sample];if(($('tpContent').value||$('tpName').value)&&!confirm('지금 쓴 내용을 샘플로 바꿀까요?'))return;
    $('tpName').value=s.name;$('tpContent').value=s.content;$('tpExtra').value=s.extra||'';F.querySelector('input[name=emph][value='+s.emph+']').checked=true;
    $('tpTitle').value=s.title||'';$('tpSub').value=s.sub||'';
    if(s.btn){var r=F.querySelector('.tp-btn');r.style.display='';r.querySelector('select').value='WL';r.querySelector('input[type=text]').value=s.btn[0];r.querySelector('input[name="btn_mo[]"]').value=s.btn[1]}
    if(s.emph==='ITEM_LIST'){F.querySelector('[name=lh_on]').checked=!!s.header;$('tpHeader').value=s.header||'';F.querySelector('[name=it_on]').checked=true;
      var it=F.querySelectorAll('.tp-item');while(it.length<s.items.length){$('tpAddItem').click();it=F.querySelectorAll('.tp-item')}
      it.forEach(function(r,i){r.children[0].value=s.items[i]?s.items[i][0]:'';r.children[1].value=s.items[i]?s.items[i][1]:''})}
    draw()})});
  $('tpInspect').addEventListener('change',function(){$('tpInspBox').style.display=this.checked?'':'none';$('tpAct').value=this.checked?'tpl_save_inspect':'tpl_save'});
  $('tpAgree').addEventListener('change',function(){$('tpSubmit').disabled=!this.checked});
  $('tpDraft').addEventListener('click',function(){$('tpAct').value='tpl_save'});
  $('tpSubmit').addEventListener('click',function(){$('tpAct').value=$('tpInspect').checked?'tpl_save_inspect':'tpl_save'});
  draw();
})();
</script>
<?php return ob_get_clean();
}

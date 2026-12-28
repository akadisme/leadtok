<?php
include_once(__DIR__.'/_common.php');

// 앱에서 로그인 안 했으면 바로 로그인 화면으로
if (!$is_member && lt_is_app() && !lt_in('home')) { header('Location: '.G5_BBS_URL.'/login.php?url='.urlencode('/lt/')); exit; }
// 로그인 안 했거나 ?home=1 이면 홈페이지(소개 화면)
if (!$is_member || lt_in('home')) { include LT_PATH.'/landing.inc.php'; exit; }

$lm = lt_member($member['mb_id']);
$mb = lt_esc($member['mb_id']);
$plan = lt_member_plan($lm) ?: lt_plan_info($lm['plan']);

$today = sql_fetch("select count(*) c from lt_lead where mb_id='{$mb}' and received_at >= '".date('Y-m-d 00:00:00')."'")['c'];
$month = sql_fetch("select count(*) c from lt_lead where mb_id='{$mb}' and received_at >= '".date('Y-m-01 00:00:00')."'")['c'];
$fail  = sql_fetch("select count(*) c from lt_lead where mb_id='{$mb}' and send_status in ('fail','partial') and received_at >= '".date('Y-m-d H:i:s', strtotime('-7 days'))."'")['c'];
$forms = sql_fetch("select count(*) c, sum(active) a from lt_source where mb_id='{$mb}'");
$pages = sql_fetch("select count(*) c from lt_fb_page where mb_id='{$mb}' and active=1")['c'];

$has_key = !empty($lm['solapi_key']);
$has_src = (int)$forms['c'] > 0;
$has_on  = (int)$forms['a'] > 0;

lt_head('대시보드', 'dash');
?>
<div class="lt-wrap">
  <h1 class="lt-h1"><?php echo lt_h($member['mb_nick'] ?: $member['mb_name']); ?>님, 반가워요 👋</h1>
  <p class="lt-desc">요금제: <b><?php echo lt_h($plan['name'] ?? '없음'); ?></b>
     <?php if (lt_is_super($lm['mb_id'])) { ?>· 기간 무제한<?php } elseif ($lm['expire_date']) { ?>· <?php echo lt_h($lm['expire_date']); ?>까지<?php } ?></p>

  <div class="lt-grid c4">
    <div class="lt-stat"><b><?php echo number_format($today); ?></b><span>오늘 들어온 리드</span></div>
    <div class="lt-stat"><b><?php echo number_format($month); ?></b><span>이번 달 리드</span></div>
    <div class="lt-stat"><b><?php echo (int)$forms['a']; ?> / <?php echo (int)$forms['c']; ?></b><span>알림톡 켜진 폼 / 전체 폼</span></div>
    <div class="lt-stat"><b style="color:<?php echo $fail ? 'var(--err)' : 'var(--pri-d)'; ?>"><?php echo number_format($fail); ?></b><span>최근 7일 발송 실패</span></div>
  </div>

  <?php if (!$has_key || !$has_src || !$has_on) { ?>
  <div class="lt-card" style="margin-top:16px">
    <h2>처음 시작하기 · 3단계면 끝나요</h2>
    <ol class="lt-steps">
      <li><b>알림톡 준비</b> — <?php echo lt_show_key($lm) ? '내 정보에 알림톡 API 키를 넣고, 카카오 채널과 템플릿을 등록해요.' : lt_h(lt_key_hidden_msg()); ?>
        <?php echo $has_key ? '<span class="lt-badge green">완료</span>' : (lt_show_key($lm) ? '<a class="lt-btn xs" href="'.LT_URL.'/my.php">하러 가기</a>' : ''); ?></li>
      <li><b>리드폼 연결</b> — 메타는 [페이스북 연결] 버튼 한 번, 당근은 시트 주소만 붙여넣으면 돼요.
        <?php echo $has_src ? '<span class="lt-badge green">완료</span>' : '<a class="lt-btn xs" href="'.LT_URL.'/connect.php">메타 연결</a> <a class="lt-btn xs line" href="'.LT_URL.'/daangn.php">당근 연결</a>'; ?></li>
      <li><b>폼마다 발송 켜기</b> — 템플릿을 고르고 받을 번호(관리자·담당자)를 넣은 뒤 켜면 끝!
        <?php echo $has_on ? '<span class="lt-badge green">완료</span>' : '<a class="lt-btn xs" href="'.LT_URL.'/forms.php">설정하기</a>'; ?></li>
    </ol>
  </div>
  <?php } ?>

  <div class="lt-card" style="margin-top:16px">
    <div class="lt-row" style="justify-content:space-between"><h2 style="margin:0">최근 리드</h2>
      <a class="auto" href="<?php echo LT_URL; ?>/leads.php">전체 보기 →</a></div>
    <div class="lt-scroll"><table class="lt-table" style="margin-top:10px">
      <tr><th>받은 시간</th><th>폼</th><th>유입 경로</th><th>고객</th><th>배정</th><th>알림톡</th></tr>
      <?php
      $r = sql_query("select l.*, s.name sname, s.type stype from lt_lead l left join lt_source s on s.id=l.source_id
                      where l.mb_id='{$mb}' order by l.id desc limit 10");
      $n = 0;
      while ($row = sql_fetch_array($r)) { $n++; ?>
        <tr><td><?php echo substr($row['received_at'], 5, 11); ?></td>
            <td><span class="lt-badge <?php echo $row['stype'] === 'meta' ? 'blue' : 'orange'; ?>"><?php echo $row['stype'] === 'meta' ? '메타' : '당근'; ?></span> <?php echo lt_h($row['sname']); ?></td>
            <td><?php $pfb = meta_platform_badge($row['platform'] ?? ''); echo $pfb !== '' ? $pfb : '<span class="lt-muted">-</span>'; ?></td>
            <td><?php echo lt_h($row['name']); ?> <span class="lt-muted"><?php echo lt_phone_fmt($row['phone']); ?></span></td>
            <td><?php echo lt_h($row['assigned']); ?></td>
            <td><?php echo lt_badge($row['send_status']); ?></td></tr>
      <?php } if (!$n) echo '<tr><td colspan="6" class="lt-muted">아직 들어온 리드가 없어요.</td></tr>'; ?>
    </table></div>
  </div>

  <p class="lt-muted">연결된 페이스북 페이지 <?php echo (int)$pages; ?>개 · 도움이 필요하면 <a href="<?php echo LT_URL; ?>/guide.php">연결 안내</a>를 봐 주세요.</p>
</div>
<?php lt_tail();

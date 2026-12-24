<?php
// 상담 결과 남기기 — 담당자가 알림톡 링크로 들어와 1~4번을 골라요 (로그인 없이 · 리드마다 다른 주소)
include_once(__DIR__.'/_common.php');
$k = preg_replace('/[^A-Za-z0-9]/', '', (string)lt_in('k'));
$lead = strlen($k) >= 8 ? sql_fetch("select l.*, s.name sname, s.fb_page from lt_lead l left join lt_source s on s.id=l.source_id where l.fb_token='".lt_esc($k)."'") : null;
$opts = lt_fb_options();
$demo = ($k === 'TESTLINK00'); // 테스트 발송용 링크
if ($demo) $lead = ['sname' => '테스트 양식', 'name' => '홍길동', 'received_at' => lt_now(), 'fb_result' => 0, 'id' => 0];
$saved = false;
if ($lead && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = (int)lt_in('v');
    if (isset($opts[$v])) {
        if (!$demo) sql_query("update lt_lead set fb_result='{$v}', fb_at='".lt_now()."' where id='".(int)$lead['id']."'");
        $lead['fb_result'] = $v; $saved = true;
    }
}
$mask = function ($n) { $n = (string)$n; return mb_strlen($n) <= 1 ? $n : mb_substr($n, 0, 1).str_repeat('*', mb_strlen($n) - 2).mb_substr($n, -1); };
header('Content-Type: text/html; charset=utf-8');
?><!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>상담 결과 남기기 · 리드톡</title>
<style>
body{margin:0;font-family:-apple-system,"Noto Sans KR","Apple SD Gothic Neo",sans-serif;background:#f3f7f6;color:#000}
.w{max-width:460px;margin:0 auto;padding:22px 16px 40px}
.card{background:#fff;border:1px solid #6b7682;border-radius:18px;padding:20px}
h1{font-size:22px;margin:0 0 6px}.sub{font-size:15px;line-height:1.6;margin:0 0 16px}
.info{background:#eef8f6;border-radius:12px;padding:12px 14px;font-size:15px;line-height:1.7;margin-bottom:16px}
.opt{display:flex;align-items:center;gap:12px;width:100%;border:2px solid #6b7682;background:#fff;border-radius:14px;padding:16px;font-size:18px;font-weight:800;margin:0 0 10px;cursor:pointer;text-align:left;color:#000}
.opt b{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:#fff;border:2px solid #6b7682;color:#000;font-size:17px;flex:0 0 auto}
.opt:active{background:#f3f7f6}
.opt.on{border-color:#0e9f8e;background:#0e9f8e;color:#fff}.opt.on b{background:#fff;border-color:#fff;color:#0e9f8e}
.ok{background:#e6f6f4;border:1px solid #0e9f8e;border-radius:12px;padding:12px 14px;font-weight:800;margin-bottom:14px}
.f{text-align:center;font-size:13px;margin-top:16px}
</style></head><body><div class="w"><div class="card">
<?php if ($saved) { $o = $opts[(int)$lead['fb_result']]; ?>
  <div style="text-align:center;padding:26px 0 10px">
    <div style="font-size:64px;line-height:1">✅</div>
    <h1 style="font-size:26px;margin:16px 0 8px">완료되었습니다</h1>
    <p class="sub" style="font-size:18px"><b><?php echo (int)$lead['fb_result']; ?>번 <?php echo lt_h($o[0]); ?></b> 결과를 남겼어요.<?php echo $demo ? '<br><span style="font-size:14px">🧪 테스트 링크라 저장되지는 않아요.</span>' : ''; ?></p>
    <p id="closing" class="sub" style="font-size:14px">잠시 뒤 창이 닫혀요…</p>
    <button type="button" class="opt" style="justify-content:center;margin-top:6px" onclick="closeMe()">창 닫기</button>
    <a href="?k=<?php echo lt_h($k); ?>" style="display:block;margin-top:10px;font-size:14px;color:#0b7d73">다른 번호로 바꾸기</a>
  </div>
  <script>
  function closeMe(){
    try{ if(/KAKAOTALK/i.test(navigator.userAgent)){ location.href='kakaotalk://inappbrowser/close'; } }catch(e){}
    try{ window.close(); }catch(e){}
    setTimeout(function(){ var c=document.getElementById('closing'); if(c) c.textContent='창이 닫히지 않으면 화면 위의 ✕ 또는 뒤로 가기를 눌러 주세요.'; }, 700);
  }
  setTimeout(closeMe, 1500);
  </script>
<?php } elseif (!$lead) { ?>
  <h1>링크를 찾지 못했어요</h1><p class="sub">주소가 잘못됐거나 지워진 리드예요. 알림톡에 있는 링크를 다시 눌러 주세요.</p>
<?php } else { ?>
  <h1>📋 상담 결과 남기기</h1>
  <p class="sub"><?php echo nl2br(lt_h((string)($lead['fb_page'] ?? '') !== '' ? $lead['fb_page'] : lt_fb_page_default())); ?></p>
  <div class="info">양식: <b><?php echo lt_h($lead['sname']); ?></b><br>고객: <b><?php echo lt_h($mask($lead['name'] ?: '고객')); ?></b> · <?php echo lt_h(substr($lead['received_at'], 5, 11)); ?> 접수</div>
  <?php if ((int)$lead['fb_result'] > 0 && isset($opts[(int)$lead['fb_result']])) { $co = $opts[(int)$lead['fb_result']]; ?>
  <div class="ok">📌 지금 남겨진 결과: <b><?php echo (int)$lead['fb_result']; ?>번 <?php echo lt_h($co[0]); ?></b>
    <?php if (!empty($lead['fb_at'])) echo '<br><span style="font-weight:500;font-size:14px">'.lt_h(substr($lead['fb_at'], 5, 11)).'에 남김 · 바꾸려면 아래에서 다시 고르세요</span>'; ?></div>
  <?php } ?>
  <?php if ($demo) { ?><div class="ok" style="background:#fff7d6;border-color:#e0b400">🧪 테스트 링크예요. 실제 리드에서는 여기서 고른 결과가 리드 목록에 저장돼요.</div><?php } ?>
  <form method="post">
    <?php foreach ($opts as $n => $o) { ?>
      <button class="opt <?php echo $o[1] === 'no' ? 'no' : ''; ?> <?php echo (int)$lead['fb_result'] === $n ? 'on' : ''; ?>" name="v" value="<?php echo $n; ?>"><b><?php echo $n; ?></b><?php echo lt_h($o[0]); ?><?php echo (int)$lead['fb_result'] === $n ? ' ✔' : ''; ?></button>
    <?php } ?>
  </form>
<?php } ?>
</div><p class="f">리드톡</p></div></body></html>

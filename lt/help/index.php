<?php
include_once(dirname(__DIR__).'/_common.php');
$arts = include __DIR__.'/articles.php';
$GLOBALS['lt_seo'] = ['desc' => '메타·인스타그램·당근 리드폼 알림을 카카오톡으로 받는 방법, 담당자 순번 배정, 알림톡 템플릿 예시 등 리드톡 이용 안내 모음이에요.',
                      'url' => rtrim(G5_URL, '/').'/lt/help/'];
lt_head('이용 안내', '');
?>
<div class="lt-wrap" style="max-width:820px">
  <h1 class="lt-h1">리드톡 이용 안내</h1>
  <p class="lt-muted">리드폼 알림을 카카오톡으로 받는 방법부터 담당자 배정까지, 차근차근 정리했어요.</p>
  <div class="lt-help-cards">
  <?php foreach ($arts as $k => $a) { ?>
    <a class="lt-card lt-help-card" href="<?php echo LT_URL; ?>/help/<?php echo $k; ?>.php">
      <?php echo lt_help_shot($k); ?>
      <b><?php echo lt_h($a['title']); ?></b>
      <span><?php echo lt_h($a['desc']); ?></span>
    </a>
  <?php } ?>
  </div>
</div>
<?php lt_tail();

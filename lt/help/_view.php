<?php
if (!defined('_GNUBOARD_')) exit;
$arts = include __DIR__.'/articles.php';
if (empty($arts[$slug])) { http_response_code(404); goto_url(LT_URL.'/help/'); }
$a = $arts[$slug];
$url = rtrim(G5_URL, '/').'/lt/help/'.$slug.'.php';
$faq = [];
foreach ($a['faq'] as $f) $faq[] = ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
$GLOBALS['lt_seo'] = [
    'desc' => $a['desc'], 'url' => $url, 'article' => true,
    'jsonld' => array_filter([
        ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $a['title'], 'description' => $a['desc'],
         'datePublished' => $a['date'], 'dateModified' => $a['date'], 'inLanguage' => 'ko-KR', 'mainEntityOfPage' => $url,
         'author' => ['@type' => 'Organization', 'name' => '리드톡'], 'publisher' => ['@type' => 'Organization', 'name' => '리드톡', 'logo' => ['@type' => 'ImageObject', 'url' => LT_URL.'/assets/icon/icon512.png']]],
        $faq ? ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq] : null,
    ]),
];
lt_head($a['title'], '');
?>
<div class="lt-wrap" style="max-width:820px">
  <p class="lt-muted" style="margin:0 0 6px"><a href="<?php echo LT_URL; ?>/help/">리드톡 이용 안내</a> ›</p>
  <article class="lt-card lt-article">
    <h1 class="lt-h1"><?php echo lt_h($a['title']); ?></h1>
    <p class="lt-muted"><?php echo lt_h($a['date']); ?> · 리드톡</p>
    <?php echo $a['body']; ?>
    <?php if ($a['faq']) { ?>
    <h2>자주 묻는 질문</h2>
    <?php foreach ($a['faq'] as $f) { ?><details><summary><?php echo lt_h($f[0]); ?></summary><p><?php echo lt_h($f[1]); ?></p></details><?php } ?>
    <?php } ?>
    <div class="lt-alert info" style="margin-top:22px">리드톡은 메타·당근 리드폼을 담당자 카카오톡 알림톡으로 바로 보내 드려요. <a class="lt-btn xs" href="<?php echo G5_BBS_URL; ?>/register.php"><?php echo (int)lt_setting('trial_days', 14); ?>일 무료로 시작하기</a></div>
  </article>
  <h2 style="font-size:18px;margin:24px 0 10px">다른 안내 글</h2>
  <ul class="lt-help-list">
  <?php foreach ($arts as $k => $o) if ($k !== $slug) echo '<li><a href="'.LT_URL.'/help/'.$k.'.php">'.lt_h($o['title']).'</a></li>'; ?>
  </ul>
</div>
<?php lt_tail();

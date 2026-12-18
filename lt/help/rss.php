<?php
// 리드톡 이용 안내 RSS (네이버 서치어드바이저 RSS 제출용) — 안내 글을 추가하면 자동으로 들어가요
include_once(dirname(__DIR__).'/_common.php');
$arts = include __DIR__.'/articles.php';
uasort($arts, function ($a, $b) { return strcmp($b['date'], $a['date']); });
$base = rtrim(G5_URL, '/');
$x = function ($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
header('Content-Type: application/rss+xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
  <title>리드톡 이용 안내</title>
  <link><?php echo $x($base.'/lt/help/'); ?></link>
  <description>메타·당근 리드폼 알림을 카카오톡 알림톡으로 받는 방법, 담당자 배정, 알림톡 템플릿 예시 등 리드톡 이용 안내</description>
  <language>ko</language>
  <atom:link href="<?php echo $x($base.'/lt/help/rss.php'); ?>" rel="self" type="application/rss+xml" />
  <lastBuildDate><?php echo date(DATE_RSS); ?></lastBuildDate>
<?php foreach ($arts as $k => $a) { $u = $base.'/lt/help/'.$k.'.php'; ?>
  <item>
    <title><?php echo $x($a['title']); ?></title>
    <link><?php echo $x($u); ?></link>
    <guid isPermaLink="true"><?php echo $x($u); ?></guid>
    <description><?php echo $x($a['desc']); ?></description>
    <pubDate><?php echo date(DATE_RSS, strtotime($a['date'].' 10:00:00')); ?></pubDate>
  </item>
<?php } ?>
</channel>
</rss>

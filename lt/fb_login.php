<?php
include_once(__DIR__.'/_common.php');
lt_require_member();
if (!lt_setting('meta_app_id')) lt_go(LT_URL.'/connect.php', '메타 앱 설정이 아직 없어요.', 'err');
$state = bin2hex(random_bytes(16));
set_session('lt_fb_state', $state);
header('Location: '.meta_login_url($state));
exit;

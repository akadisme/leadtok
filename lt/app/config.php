<?php
// 앱 규칙 (앱이 켜질 때 받아 가요) — 바깥 인터넷으로 열 주소 · 파일로 받을 주소
include_once(__DIR__.'/_common.php');
lt_json(lt_app_rules() + ['v' => 1]);

<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가
// 리드톡 테마: 회원가입·정보수정·비밀번호 찾기 같은 그누보드 화면도 리드톡 메뉴·색으로
include_once(G5_PATH.'/lt/_common.php');
add_stylesheet(lt_head_tags(), 0);
include_once(G5_PATH.'/head.sub.php');
lt_top_nav('');
echo '<main class="lt-main lt-g5"><div class="lt-wrap">';
lt_notice_bars('landing');

<?php
// 그누보드 회원 목록의 [알림톡 키 보임/안보임] 스위치
include_once(dirname(__DIR__).'/_common.php');
if ($is_admin !== 'super') lt_json(['ok' => false, 'msg' => '최고관리자만 바꿀 수 있어요.']);
if (!hash_equals((string)get_session('lt_csrf'), (string)lt_in('lt_token'))) lt_json(['ok' => false, 'msg' => '페이지를 새로고침한 뒤 다시 눌러 주세요.']);
$id = trim((string)lt_in('mb_id'));
if ($id === '' || !get_member($id)) lt_json(['ok' => false, 'msg' => '회원을 찾을 수 없어요.']);
lt_member($id);
$on = lt_in('on') ? 1 : 0;
sql_query("update lt_member set show_key='{$on}' where mb_id='".lt_esc($id)."'");
lt_json(['ok' => true, 'on' => $on]);

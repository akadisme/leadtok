<?php
/**
 * 📧 리드톡: 그누보드 기본 메일(가입 메일 인증·비밀번호 찾기 등)을 다이렉트센드로 보내기
 *  · 설정은 코디야 다이렉트센드 설정을 그대로 씀 (관리자 > 설정 > 메일 에서 따로 넣을 수도 있음)
 *  · 실패하면 그누보드 기존 방식으로 한 번 더 보내고, 이유는 data/lt_mail.log 에 남김
 * 위치: /var/www/leadtok/extend/a03_lt_mail.extend.php
 */
if (!defined('_GNUBOARD_')) exit;
if (!is_file(G5_PATH.'/lt/lib/mail.lib.php')) return;
include_once(G5_PATH.'/lt/lib/mail.lib.php');

add_replace('mailer', 'lt_ds_mailer_hook', 10, 10);
function lt_ds_mailer_hook($fname, $fmail = '', $to = '', $subject = '', $content = '', $type = 0, $file = '', $cc = '', $bcc = '')
{
    if ($file != '' || $to === '') return $fname;                 // 첨부파일 메일은 기존 방식
    if ((int)$type === 0) $content = nl2br(htmlspecialchars((string)$content, ENT_QUOTES, 'UTF-8')); // 글자 메일은 HTML로
    list($ok) = lt_mail_send($to, $subject, $content, '리드톡');
    return $ok ? array('return' => true) : $fname;                 // 실패하면 기존 방식으로 한 번 더
}

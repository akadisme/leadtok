<?php
/*
 * QR 승인 로그인 - 로그인 화면에 "QR코드 로그인" 버튼 자동 추가
 *
 * 그누보드는 extend 폴더의 .php 파일을 자동으로 불러옵니다.
 * 이 파일은 로그인 스킨 파일을 고치지 않고, 화면이 다 만들어진 뒤
 * 로그인 상자(flogin / foutlogin) 아래에 버튼만 끼워 넣습니다.
 *
 * 버튼을 없애려면: 서버에서 이 파일(extend/qrlogin_button.extend.php)만 지우세요.
 */
if (!defined('_GNUBOARD_')) exit;

// 휴대폰 화면에서도 버튼을 보이게 하려면 false 를 true 로 바꾸세요.
// (보통은 휴대폰이 QR 을 "찍는 쪽"이라 숨겨 두는 것이 맞습니다. 네이버도 PC 에서만 보여줍니다.)
if (!defined('QRL_BTN_SHOW_MOBILE')) define('QRL_BTN_SHOW_MOBILE', false);

if (!function_exists('qrl_button_inject')) {

    // 아미나빌더처럼 </body> 를 버퍼 밖에서 출력하는 경우도 처리:
    // 페이지(HTML 문서)인지 기억해 두었다가, 버퍼가 끝나는 순간 맨 끝에 버튼 코드를 붙입니다.
    function qrl_button_inject($html, $phase = 0)
    {
        static $is_page = false, $done = false;
        if ($done) return $html;

        // HTML 이 아닌 응답(JSON, 파일 다운로드 등)은 건드리지 않음
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) { $done = true; return $html; }
        }
        if (!$is_page && preg_match('/^(\xEF\xBB\xBF)?\s*(<!--.*?-->\s*)*(<!doctype\s+html|<html[\s>])/is', $html)) $is_page = true;
        if (!$is_page) return $html;

        $pos = strripos($html, '</body>');
        $is_final = ($phase & (defined('PHP_OUTPUT_HANDLER_FINAL') ? PHP_OUTPUT_HANDLER_FINAL : 8)) ? true : false;
        if ($pos === false && !$is_final) return $html;   // 아직 중간 조각이면 다음 조각에서 처리
        $done = true;

        $qr_url = G5_URL.'/qrlogin/';
        $req    = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
        $back   = '';
        if (isset($_GET['url']) && $_GET['url'] !== '') {
            $back = urldecode($_GET['url']);
        } else if (strpos($req, '/bbs/login.php') === false) {
            $back = $req;
        }
        // 같은 사이트 경로만 넘김
        if ($back !== '') {
            $p = @parse_url($back);
            $back = (isset($p['path']) ? $p['path'] : '/').(isset($p['query']) ? '?'.$p['query'] : '');
            if (!preg_match('#^/[^/\\\\]#', $back)) $back = '';
        }
        if ($back !== '') $qr_url .= '?url='.urlencode($back);

        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" style="vertical-align:-4px;margin-right:6px"><path fill="currentColor" d="M3 3h8v8H3V3zm2 2v4h4V5H5zm8-2h8v8h-8V3zm2 2v4h4V5h-4zM3 13h8v8H3v-8zm2 2v4h4v-4H5zm8-2h2v2h-2v-2zm2 2h2v2h-2v-2zm2-2h2v2h-2v-2zm2 2h2v2h-2v-2zm-6 2h2v2h-2v-2zm2 2h2v2h-2v-2zm2-2h2v2h-2v-2zm2 2h2v2h-2v-2zm-2 2h2v2h-2v-2z"/></svg>';

        $snippet  = "\n<!-- QR 승인 로그인 버튼 (extend/qrlogin_button.extend.php) -->\n";
        $snippet .= '<style id="qrl-btn-css">'
                  . '.qrl-login-btn{display:block;clear:both;float:none;box-sizing:border-box;width:100%;margin:0;padding:12px 10px;border:0;border-radius:6px;background:#0f9b8e;color:#fff !important;font-size:15px;font-weight:700;text-align:center;text-decoration:none !important;line-height:1.3}'
                  . '.qrl-login-btn:hover,.qrl-login-btn:focus{background:#0b7d73;color:#fff !important}'
                  . '.qrl-login-btn small{display:block;margin-top:2px;font-size:12px;font-weight:400;color:#e6f6f4 !important}'
                  . '.qrl-login-btn.qrl-mini{padding:9px 6px;font-size:14px}'
                  . '.qrl-login-btn.qrl-mini small{display:none}'
                  . '.qrl-btn-wrap{clear:both;padding:14px 0 10px}.qrl-btn-wrap.qrl-mini-wrap{padding:10px 0 4px}'
                  . '</style>';
        $snippet .= '<script>(function(){'
                  . 'var url=' . json_encode($qr_url) . ',icon=' . json_encode($icon) . ';'
                  . 'function add(form,mini){if(!form||form.getAttribute("data-qrl"))return;form.setAttribute("data-qrl","1");'
                  . 'var a=document.createElement("a");a.href=url;a.className="qrl-login-btn"+(mini?" qrl-mini":"");'
                  . 'a.innerHTML=icon+"QR코드 로그인"+(mini?"":"<small>휴대폰으로 찍어서 비밀번호 없이 로그인</small>");'
                  . 'var w=document.createElement("div");w.className="qrl-btn-wrap"+(mini?" qrl-mini-wrap":"");w.appendChild(a);a=w;'
                  . 'var sb=mini?null:form.querySelector("[type=submit],button:not([type])");'
                  . 'if(sb){while(sb.parentNode&&sb.parentNode!==form)sb=sb.parentNode;}'
                  . 'if(sb&&sb.parentNode===form){form.insertBefore(a,sb.nextSibling);}else{form.appendChild(a);}}'
                  . 'var isLoginPage=/\\/bbs\\/login\\.php/.test(location.pathname);'
                  . 'function run(){var fs=document.getElementsByTagName("form");for(var i=0;i<fs.length;i++){var f=fs[i];'
                  . 'var act=(f.getAttribute("action")||"");var nm=(f.getAttribute("name")||"");'
                  . 'if(nm!=="flogin"&&nm!=="foutlogin"&&act.indexOf("login_check.php")<0)continue;'
                  . 'if(!f.querySelector("input[type=password]"))continue;'
                  . 'add(f,!(isLoginPage&&nm!=="foutlogin"));}}'
                  . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",run);else run();'
                  . 'if(window.MutationObserver){var mo=new MutationObserver(function(){run();});'
                  . 'var st=function(){mo.observe(document.body,{childList:true,subtree:true});setTimeout(function(){mo.disconnect();},15000);};'
                  . 'if(document.body)st();else document.addEventListener("DOMContentLoaded",st);}'
                  . '})();</script>'."\n";

        if ($pos === false) return $html.$snippet;         // </body> 가 버퍼 밖에 있는 경우: 끝에 붙임
        return substr($html, 0, $pos).$snippet.substr($html, $pos);
    }

    $qrl_btn_run = true;
    $qrl_script  = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    $qrl_ua      = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';

    if (!empty($is_member)) $qrl_btn_run = false;                                   // 이미 로그인됨
    if (strpos($qrl_script, '/'.G5_ADMIN_DIR.'/') !== false) $qrl_btn_run = false;   // 관리자 화면 제외
    if (strpos($qrl_script, '/qrlogin/') !== false) $qrl_btn_run = false;            // QR 화면 자체 제외
    if (!QRL_BTN_SHOW_MOBILE && defined('G5_MOBILE_AGENT') && preg_match('/'.G5_MOBILE_AGENT.'/i', $qrl_ua)) $qrl_btn_run = false; // 휴대폰에서는 숨김 (네이버와 동일)
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') $qrl_btn_run = false;
    if (!is_dir(G5_PATH.'/qrlogin')) $qrl_btn_run = false;                            // qrlogin 폴더가 없으면 버튼도 없음

    if ($qrl_btn_run) ob_start('qrl_button_inject');
    unset($qrl_btn_run, $qrl_script, $qrl_ua);
}

<?php if (!defined('_GNUBOARD_')) exit; // 비밀번호 칸마다 [보기] 버튼 (눈 모양) ?>
<style>
.lt-pwwrap{position:relative;display:block}
.lt-pwwrap>input{padding-right:52px!important;width:100%;box-sizing:border-box}
.lt-pweye{position:absolute;top:50%;right:6px;transform:translateY(-50%);width:42px;height:38px;border:0;background:transparent;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#000;border-radius:8px;padding:0}
.lt-pweye:hover{background:#eef6f5}
.lt-pweye svg{width:22px;height:22px}
</style>
<script>
(function () {
  var on = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var off = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-7 0-11-7-11-7a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  function run() {
    document.querySelectorAll('input[type=password]').forEach(function (inp) {
      if (inp.dataset.pweye) return; inp.dataset.pweye = '1';
      var w = document.createElement('span'); w.className = 'lt-pwwrap';
      inp.parentNode.insertBefore(w, inp); w.appendChild(inp);
      var b = document.createElement('button'); b.type = 'button'; b.className = 'lt-pweye'; b.innerHTML = on;
      b.setAttribute('aria-label', '비밀번호 보기'); b.title = '비밀번호 보기';
      b.addEventListener('click', function () {
        var show = inp.type === 'password'; inp.type = show ? 'text' : 'password';
        b.innerHTML = show ? off : on; b.title = show ? '비밀번호 숨기기' : '비밀번호 보기'; b.setAttribute('aria-label', b.title);
        inp.focus();
      });
      w.appendChild(b);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>

/* 리드톡 공통 스크립트 - 카카오 알림톡 미리보기 (솔라피 미리보기와 같은 모양) */
(function () {
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function today() {
    var d = new Date(), h = d.getHours(), m = ('0' + d.getMinutes()).slice(-2);
    return { date: d.getFullYear() + '년 ' + (d.getMonth() + 1) + '월 ' + d.getDate() + '일', time: (h < 12 ? '오전 ' : '오후 ') + ((h % 12) || 12) + ':' + m };
  }
  // d = {ch, emph, sub, title, content, buttons:[이름...]}
  window.ltKakaoHTML = function (d) {
    var t = today(), btns = '';
    (d.buttons || []).forEach(function (b) { if (b) btns += '<div class="kk-btn">' + esc(b) + '</div>'; });
    var head = '';
    if (d.emph && (d.sub || d.title)) {
      head = (d.sub ? '<div class="kk-sub">' + esc(d.sub) + '</div>' : '') +
             (d.title ? '<div class="kk-title">' + esc(d.title) + '</div>' : '') + '<div class="kk-hr"></div>';
    }
    return '<div class="kk">' +
      '<div class="kk-date"><span>' + t.date + '</span></div>' +
      '<div class="kk-row"><div class="kk-av"></div><div class="kk-col">' +
        '<div class="kk-ch">' + esc(d.ch || '채널명') + '</div>' +
        '<div class="kk-line"><div class="kk-bub"><div class="kk-h">알림톡 도착</div><i class="kk-badge">kakao</i>' +
          '<div class="kk-in">' + head + '<div class="kk-txt">' + esc(d.content || '') + '</div>' +
            (d.extra ? '<div class="kk-extra">' + esc(d.extra) + '</div>' : '') + btns + '</div>' +
        '</div><span class="kk-time">' + t.time + '</span></div>' +
      '</div></div>' +
      '<div class="kk-note">미리보기는 실제 단말기와 차이가 있을 수 있습니다.</div>' +
    '</div>';
  };
  window.ltKakaoRender = function (el, d) { if (el) el.innerHTML = window.ltKakaoHTML(d); };
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-kk]').forEach(function (el) {
      try { window.ltKakaoRender(el, JSON.parse(el.getAttribute('data-kk'))); } catch (e) {}
    });
  });
})();

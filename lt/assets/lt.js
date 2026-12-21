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

/* 휴대폰: 표를 한 건씩 카드로 보이게 (맨 위 제목 줄의 칸 이름을 각 칸에 붙여 둠) */
(function () {
  function prep(tb) {
    if (tb.classList.contains('lt-nocard') || tb.dataset.cards) return;
    var rows = tb.rows, labels = null;
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      if (r.querySelector('th') && !r.querySelector('td')) {   // 제목 줄
        labels = []; r.classList.add('lt-hrow');
        Array.prototype.forEach.call(r.cells, function (c) { var n = c.colSpan || 1; for (var k = 0; k < n; k++) labels.push(c.textContent.trim()); });
        continue;
      }
      if (!labels) continue;
      var idx = 0;
      Array.prototype.forEach.call(r.cells, function (c) {
        var lb = labels[idx] || ''; idx += c.colSpan || 1;
        if (c.tagName !== 'TD') return;
        if (lb && (c.colSpan || 1) < labels.length) c.setAttribute('data-label', lb); else c.classList.add('lt-nolabel');
        // 칸 안 내용을 한 덩어리로 묶어 카드에서 이름 옆에 가지런히 놓이게
        var w = document.createElement('div'); w.className = 'lt-cv';
        while (c.firstChild) w.appendChild(c.firstChild);
        c.appendChild(w);
      });
    }
    if (labels) { tb.classList.add('lt-cards'); tb.dataset.cards = '1'; }
  }
  function run() { document.querySelectorAll('table.lt-table').forEach(prep); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  window.ltCards = run;
})();

/* 앱(1.0.2~)이 보내는 알림 받기: 파일 받기 안내·오류 표시 (앱 업데이트 없이 웹에서 바꿔요) */
(function () {
  if (!/LeadtokApp\//.test(navigator.userAgent)) return;
  function toast(t, err) {
    var d = document.createElement('div');
    d.textContent = t;
    d.style.cssText = 'position:fixed;left:50%;bottom:90px;transform:translateX(-50%);z-index:99999;max-width:86%;padding:12px 18px;border-radius:12px;font-size:15px;font-weight:700;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.25);background:' + (err ? '#d63c3c' : '#0e9f8e');
    document.body.appendChild(d);
    setTimeout(function () { d.remove(); }, err ? 6000 : 2500);
  }
  var prev = window.ltAppEvent;
  window.ltAppEvent = function (type, d) {
    if (d && d.ok === false && d.error) toast('⚠️ ' + d.error, true);
    else if (type === 'download' && d && d.ok) toast('저장·공유 창을 열었어요');
    if (typeof prev === 'function') try { prev(type, d); } catch (e) {}
  };
  // 파일 받기 누르면 바로 "준비 중" 표시
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (a && /excel=1|\.csv|\.xlsx/i.test(a.getAttribute('href'))) toast('파일을 준비하고 있어요…');
  }, true);
})();

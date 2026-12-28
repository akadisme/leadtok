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

/* 앱(1.0.2~)에서 파일 받기: 단계마다 깜빡이는 안내 (준비 중 → 저장·공유 창 여는 중 → 열었어요) · 오류 표시 */
(function () {
  if (!/LeadtokApp\//.test(navigator.userAgent)) return;
  var st = document.createElement('style');
  st.textContent = '@keyframes ltBlink{0%,100%{opacity:1}50%{opacity:.35}}.lt-apptoast{position:fixed;left:50%;bottom:90px;transform:translateX(-50%);z-index:99999;max-width:86%;padding:13px 20px;border-radius:12px;font-size:15px;font-weight:800;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.25);background:#0e9f8e;text-align:center}.lt-apptoast.blink{animation:ltBlink 1s ease-in-out infinite}.lt-apptoast.err{background:#d63c3c}';
  document.head.appendChild(st);
  var box = null, hide = null, wait = null;
  function toast(t, mode, ms) { // mode: blink | ok | err
    if (!box) { box = document.createElement('div'); document.body.appendChild(box); }
    clearTimeout(hide);
    box.textContent = t;
    box.className = 'lt-apptoast' + (mode === 'blink' ? ' blink' : '') + (mode === 'err' ? ' err' : '');
    box.style.display = 'block';
    if (ms) hide = setTimeout(function () { box.style.display = 'none'; }, ms);
  }
  var prev = window.ltAppEvent;
  window.ltAppEvent = function (type, d) {
    if (type === 'download') {
      clearTimeout(wait);
      if (d && d.ok) toast('✅ 저장·공유 창을 열었어요', 'ok', 3000);
      else toast('⚠️ 파일을 열지 못했어요' + (d && d.error ? ': ' + d.error : ''), 'err', 8000);
    } else if (d && d.ok === false && d.error) toast('⚠️ ' + d.error, 'err', 8000);
    if (typeof prev === 'function') try { prev(type, d); } catch (e) {}
  };
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || !/excel=1|\.csv(\?|$)|\.xlsx(\?|$)/i.test(a.getAttribute('href'))) return;
    e.preventDefault(); e.stopPropagation();
    if (!window.LeadtokApp || !window.LeadtokApp.postMessage) { toast('⚠️ 파일 받기는 앱 1.0.2부터 돼요. 메뉴에서 앱 업데이트를 해 주세요.', 'err', 8000); return; }
    var u = a.href;
    toast('⏳ 파일을 준비하고 있어요…', 'blink');
    fetch(u, { credentials: 'include' }).then(function (r) {
      var cd = r.headers.get('content-disposition') || '', ct = r.headers.get('content-type') || '';
      if (!/attachment/i.test(cd) && /text\/html/i.test(ct)) { box.style.display = 'none'; location.href = u; return; } // 안내 화면(요금제 등)
      var m1 = /filename\*=UTF-8''([^;]+)/i.exec(cd), m2 = /filename="?([^";]+)"?/i.exec(cd), n = m1 ? decodeURIComponent(m1[1]) : (m2 ? m2[1] : '');
      return r.blob().then(function (b) {
        var fr = new FileReader();
        fr.onload = function () {
          toast('📂 저장·공유 창을 여는 중이에요…', 'blink');
          wait = setTimeout(function () { toast('⚠️ 앱에서 응답이 없어요. 앱을 껐다 켠 뒤 다시 눌러 주세요.', 'err', 8000); }, 20000);
          window.LeadtokApp.postMessage(JSON.stringify({ act: 'download', cb: 'download', name: n, mime: ct, b64: String(fr.result).split(',')[1] || '' }));
        };
        fr.readAsDataURL(b);
      });
    }).catch(function (err) { toast('⚠️ 파일을 받지 못했어요: ' + err, 'err', 8000); });
  }, true);
})();

/* ===== 고르기 칸 (select) — 휴대폰 기본 선택창 대신 리드톡 디자인 =====
   · 휴대폰: 아래에서 올라오는 창 · PC: 칸 바로 아래로 펼쳐지는 목록
   · 항목 8개 넘으면 검색칸 · 로고: <option data-icon="주소"> 또는 data-emoji="💬"
   · 원래 <select> 는 그대로 두고 값만 바꿔서 change 이벤트를 보내요 (기존 화면 코드가 그대로 동작)
   · 그대로 두고 싶은 칸은 <select data-native> */
(function () {
  var MOBILE = 760, cur = null;
  function ok(sel) { return sel && sel.tagName === 'SELECT' && !sel.multiple && !(sel.size > 1) && !sel.disabled && !sel.hasAttribute('data-native'); }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function icoHTML(o) { return o.dataset.icon ? '<img src="' + esc(o.dataset.icon) + '" alt="">' : (o.dataset.emoji ? '<i>' + esc(o.dataset.emoji) + '</i>' : ''); }
  function emojiURL(e) { return 'url("data:image/svg+xml,' + encodeURIComponent("<svg xmlns='http://www.w3.org/2000/svg' width='22' height='22'><text x='11' y='17' font-size='17' text-anchor='middle'>" + e + "</text></svg>") + '")'; }
  // 칸 안에도 고른 항목의 로고 보이기
  function paint(sel) {
    if (!sel.querySelector('option[data-icon],option[data-emoji]')) return;
    var o = sel.options[sel.selectedIndex], img = '';
    if (o && o.dataset.icon) img = 'url("' + o.dataset.icon + '")'; else if (o && o.dataset.emoji) img = emojiURL(o.dataset.emoji);
    sel.classList.toggle('lt-sel-ico', !!img);
    var arrow = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1.5 1.5l5.5 5.5 5.5-5.5' fill='none' stroke='%23555' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E\")";
    sel.style.backgroundImage = img ? img + ',' + arrow : '';
    sel.style.backgroundRepeat = img ? 'no-repeat,no-repeat' : '';
    sel.style.backgroundPosition = img ? '13px center,right 14px center' : '';
    sel.style.backgroundSize = img ? '20px 20px,14px 9px' : '';
  }
  function titleOf(sel) {
    if (sel.getAttribute('aria-label')) return sel.getAttribute('aria-label');
    if (sel.id) { var l = document.querySelector('label[for="' + sel.id + '"]'); if (l) return l.textContent.trim(); }
    var p = sel.previousElementSibling;
    while (p && p.tagName !== 'LABEL' && p.tagName !== 'SELECT' && p.tagName !== 'INPUT') p = p.previousElementSibling;
    if (p && p.tagName === 'LABEL') return (p.childNodes[0] && p.childNodes[0].nodeType === 3 ? p.childNodes[0].textContent : p.textContent).trim().replace(/[·\s]+$/, '');
    var f = sel.options[0]; // 첫 항목이 '노출 위치 전체' 같은 안내면 그걸 제목으로
    if (f && f.value === '' && f.text.trim()) return f.text.trim().replace(/\s*전체$/, '').replace(/^모든\s*/, '') + ' 고르기';
    return '골라 주세요';
  }
  function close() {
    if (!cur) return;
    var c = cur; cur = null;
    c.pop.classList.remove('on'); if (c.dim) c.dim.classList.remove('on');
    setTimeout(function () { c.pop.remove(); if (c.dim) c.dim.remove(); }, c.sheet ? 220 : 0);
    document.removeEventListener('keydown', c.key, true);
    window.removeEventListener('resize', c.rs); window.removeEventListener('scroll', c.sc, true);
    if (!c.sheet) try { c.sel.focus({ preventScroll: true }); } catch (e) {}
  }
  function pick(sel, i) {
    if (sel.selectedIndex !== i) {
      sel.selectedIndex = i;
      sel.dispatchEvent(new Event('input', { bubbles: true }));
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    paint(sel); close();
  }
  function open(sel) {
    close();
    var sheet = window.innerWidth <= MOBILE, items = [], n = 0;
    Array.prototype.forEach.call(sel.children, function (el) {
      if (el.tagName === 'OPTGROUP') { items.push({ g: el.label }); Array.prototype.forEach.call(el.children, function (o) { items.push({ o: o }); n++; }); }
      else if (el.tagName === 'OPTION') { items.push({ o: el }); n++; }
    });
    var pop = document.createElement('div'); pop.className = 'lt-sel-pop' + (sheet ? ' sheet' : '');
    var h = '';
    if (sheet) h += '<div class="lt-sel-grip"></div><div class="lt-sel-title">' + esc(titleOf(sel)) + '</div>';
    if (n > 8) h += '<div class="lt-sel-find"><input type="search" placeholder="이름으로 찾기" autocomplete="off"></div>';
    h += '<div class="lt-sel-list">';
    items.forEach(function (it) {
      if (it.g !== undefined) { h += '<div class="lt-sel-grp">' + esc(it.g) + '</div>'; return; }
      var o = it.o, on = o.index === sel.selectedIndex;
      if (o.hidden) return;
      h += '<button type="button" class="lt-sel-item' + (on ? ' on' : '') + '" data-i="' + o.index + '"' + (o.disabled ? ' disabled' : '') + '>' + icoHTML(o) + '<span>' + esc(o.text) + '</span></button>';
    });
    h += '<div class="lt-sel-none" style="display:none">찾는 항목이 없어요</div></div>';
    pop.innerHTML = h;
    var dim = null;
    if (sheet) { dim = document.createElement('div'); dim.className = 'lt-sel-dim'; document.body.appendChild(dim); dim.addEventListener('click', close); }
    document.body.appendChild(pop);
    var list = pop.querySelector('.lt-sel-list');
    if (!sheet) { // PC: 칸 아래 (모자라면 위)
      var r = sel.getBoundingClientRect(), w = Math.max(r.width, 200), below = window.innerHeight - r.bottom - 12, above = r.top - 12;
      var maxH = Math.min(window.innerHeight * 0.5, Math.max(below, above));
      pop.style.width = w + 'px'; pop.style.left = Math.min(r.left, window.innerWidth - w - 8) + 'px'; pop.style.maxHeight = maxH + 'px';
      if (below >= Math.min(300, pop.scrollHeight) || below >= above) pop.style.top = (r.bottom + 4) + 'px';
      else pop.style.bottom = (window.innerHeight - r.top + 4) + 'px';
    }
    pop.addEventListener('click', function (e) {
      var b = e.target.closest('.lt-sel-item'); if (!b || b.disabled) return;
      pick(sel, +b.dataset.i);
    });
    var find = pop.querySelector('.lt-sel-find input');
    if (find) find.addEventListener('input', function () {
      var q = find.value.trim().toLowerCase(), shown = 0;
      list.querySelectorAll('.lt-sel-item').forEach(function (b) { var v = !q || b.textContent.toLowerCase().indexOf(q) >= 0; b.style.display = v ? '' : 'none'; if (v) shown++; });
      list.querySelectorAll('.lt-sel-grp').forEach(function (g) { g.style.display = q ? 'none' : ''; });
      pop.querySelector('.lt-sel-none').style.display = shown ? 'none' : '';
    });
    var key = function (e) {
      if (e.key === 'Escape') { e.preventDefault(); close(); return; }
      var bs = Array.prototype.filter.call(list.querySelectorAll('.lt-sel-item'), function (b) { return !b.disabled && b.style.display !== 'none'; });
      var at = bs.indexOf(document.activeElement);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); var nx = bs[Math.max(0, Math.min(bs.length - 1, at < 0 ? 0 : at + (e.key === 'ArrowDown' ? 1 : -1)))]; if (nx) nx.focus(); }
      if (e.key === 'Tab') close();
    };
    var rs = function () { close(); }, sc = function (e) { if (!pop.contains(e.target)) close(); };
    document.addEventListener('keydown', key, true);
    window.addEventListener('resize', rs);
    if (!sheet) window.addEventListener('scroll', sc, true);
    cur = { sel: sel, pop: pop, dim: dim, sheet: sheet, key: key, rs: rs, sc: sc };
    var on = list.querySelector('.lt-sel-item.on');
    requestAnimationFrame(function () {
      pop.classList.add('on'); if (dim) dim.classList.add('on');
      if (on) list.scrollTop = on.offsetTop - list.clientHeight / 2 + on.offsetHeight / 2;
      if (!sheet) (find || on || list.querySelector('.lt-sel-item:not([disabled])') || pop).focus && (find || on || list.querySelector('.lt-sel-item')).focus({ preventScroll: true });
    });
  }
  // 바깥 누르면 닫기 (PC)
  document.addEventListener('mousedown', function (e) { if (cur && !cur.sheet && !cur.pop.contains(e.target) && e.target !== cur.sel) close(); }, true);
  // 열기: 터치(스크롤 아닌 탭) · 마우스 · 키보드
  var t0 = null;
  document.addEventListener('touchstart', function (e) { var s = e.target.closest && e.target.closest('select'); t0 = ok(s) ? { s: s, x: e.touches[0].clientX, y: e.touches[0].clientY } : null; }, { passive: true });
  document.addEventListener('touchmove', function (e) { if (t0 && (Math.abs(e.touches[0].clientX - t0.x) > 10 || Math.abs(e.touches[0].clientY - t0.y) > 10)) t0 = null; }, { passive: true });
  document.addEventListener('touchend', function (e) { if (!t0) return; var s = t0.s; t0 = null; e.preventDefault(); open(s); }, { passive: false });
  document.addEventListener('mousedown', function (e) {
    var s = e.target.closest && e.target.closest('select'); if (!ok(s) || e.button !== 0) return;
    e.preventDefault(); if (cur && cur.sel === s) { close(); return; } s.focus({ preventScroll: true }); open(s);
  });
  document.addEventListener('keydown', function (e) {
    var s = e.target; if (!ok(s) || cur) return;
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowUp' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); open(s); }
  });
  document.addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') paint(e.target); });
  function paintAll() { document.querySelectorAll('select').forEach(paint); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', paintAll); else paintAll();
  window.addEventListener('pageshow', paintAll);
})();


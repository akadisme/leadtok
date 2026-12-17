/* 리드톡 채팅 고객센터 (코디야와 같은 방식) - 화면 오른쪽 아래 💬 */
(function () {
    var C = window.CD_CHAT; if (!C || document.getElementById('cdcBtn')) return;
    var state = { open: false, last: 0, has: false, loaded: false, timer: null, busy: false, needContact: false, contactAsked: false };

    function post(data) {
        var fd = new FormData(); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(C.api, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html !== undefined) e.innerHTML = html; return e; }
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function linkify(s) { return esc(s).replace(/(https?:\/\/[^\s<]+)/g, function (u) { return /\/data\/chat_faq\/[\w.-]+\.(jpe?g|png|gif|webp)$/i.test(u) ? '<a href="' + u + '" target="_blank" rel="noopener"><img src="' + u + '" alt="" loading="lazy" style="display:block;max-width:100%;max-height:360px;border-radius:10px;margin:6px 0"></a>' : '<a href="' + u + '" target="_blank" rel="noopener">' + u + '</a>'; }).replace(/\n/g, '<br>'); } // [v263] 자주 묻는 질문 답변 속 사진

    /* ---- 버튼 + 창 ---- */
    var btn = el('button', 'cdc-btn', '<i class="cdc-ic">💬</i><span class="cdc-btn-t">고객센터</span><b class="cdc-badge" hidden>0</b>');
    btn.id = 'cdcBtn'; btn.type = 'button'; btn.setAttribute('aria-label', '고객센터 채팅 열기');
    var box = el('div', 'cdc-box');
    box.innerHTML =
        '<div class="cdc-head"><div class="cdc-av"><img src="' + (C.icon || '') + '" alt=""></div><div class="cdc-ht"><b></b><span class="cdc-st"></span></div>' +
        (C.agent ? '<a class="cdc-agent" href="' + C.agent + '">상담원 화면</a>' : '') +
        '<button type="button" class="cdc-x" aria-label="닫기">×</button></div>' +
        '<div class="cdc-body"><div class="cdc-list"></div></div>' +
        '<form class="cdc-contact" hidden><p><b>답변 받을 연락처</b>를 남겨 주시면 더 빨리 연락드릴 수 있어요. (선택)</p>' +
        '<div class="cdc-crow"><input name="name" maxlength="20" placeholder="이름"><input name="hp" maxlength="13" inputmode="tel" placeholder="휴대폰 번호"></div>' +
        '<div class="cdc-crow"><button type="submit" class="cdc-csave">남기기</button><button type="button" class="cdc-cskip">괜찮아요</button></div></form>' +
        '<form class="cdc-input"><textarea rows="1" maxlength="1000" placeholder="궁금한 점을 적어 주세요"></textarea><button type="submit" aria-label="보내기">➤</button></form>';
    document.body.appendChild(btn); document.body.appendChild(box);
    var list = box.querySelector('.cdc-list'), body = box.querySelector('.cdc-body'), ta = box.querySelector('textarea'),
        badge = btn.querySelector('.cdc-badge'), cform = box.querySelector('.cdc-contact');
    box.querySelector('.cdc-ht b').textContent = C.name;

    function scroll() { body.scrollTop = body.scrollHeight; }
    function setBadge(n) { badge.hidden = !(n > 0); badge.textContent = n > 9 ? '9+' : n; }
    function bubble(m) {
        if (m.id && list.querySelector('[data-id="' + m.id + '"]')) return;
        var who = m.from === 'user' ? 'me' : (m.from === 'faq' ? 'me faq' : (m.from === 'bot' ? 'bot' : 'ag'));
        var w = el('div', 'cdc-m ' + who); if (m.id) w.setAttribute('data-id', m.id);
        if (who === 'ag') w.appendChild(el('span', 'cdc-who', esc(C.name)));
        if (who === 'bot') w.appendChild(el('span', 'cdc-who', '자동 안내'));
        w.appendChild(el('div', 'cdc-b', linkify(m.text)));
        if (m.at) w.appendChild(el('span', 'cdc-at', m.at));
        list.appendChild(w);
        if (m.id && m.id > state.last) state.last = m.id;
    }
    function faqChips(faqs) {
        if (!faqs || !faqs.length) return;
        var wrap = el('div', 'cdc-faq'); wrap.appendChild(el('p', 'cdc-faq-t', '자주 묻는 질문'));
        faqs.forEach(function (f) {
            var b = el('button', 'cdc-chip', esc(f.q)); b.type = 'button';
            b.onclick = function () {
                post({ act: 'faq', id: f.id }).then(function (j) {
                    if (!j.ok) return;
                    if (j.saved) { poll(); return; } // 대화 중이면 서버에 남은 것을 그대로 가져오기 (두 번 안 보이게)
                    bubble({ from: 'faq', text: j.q }); bubble({ from: 'bot', text: j.a + '\n\n해결이 안 되셨으면 아래에 편하게 적어 주세요. 상담원이 답변드려요.' }); scroll();
                });
            };
            wrap.appendChild(b);
        });
        list.appendChild(wrap);
    }
    function status(open, hours) {
        if (hours) state.hours = hours; else hours = state.hours || '';
        var st = box.querySelector('.cdc-st');
        st.className = 'cdc-st ' + (open ? 'on' : 'off');
        st.textContent = open ? '상담 중 · 보통 몇 분 안에 답변드려요' : '지금은 상담 시간이 아니에요 · ' + hours;
    }
    function load() {
        return post({ act: 'init', open: 1 }).then(function (j) {
            if (!j.ok) { list.innerHTML = '<p class="cdc-empty">' + esc(j.msg || '잠시 후 다시 열어 주세요.') + '</p>'; return; }
            state.loaded = true; list.innerHTML = '';
            status(j.open, j.hours);
            bubble({ from: 'ag', text: j.welcome });
            faqChips(j.faqs);
            if (j.msgs.length) { list.appendChild(el('div', 'cdc-sep', '이전 대화')); j.msgs.forEach(bubble); state.has = true; }
            state.needContact = !!j.need_contact; setBadge(0); scroll();
        });
    }
    function poll() {
        if (!state.has) return;
        post({ act: 'poll', after: state.last, open: state.open ? 1 : 0 }).then(function (j) {
            if (!j.ok) return;
            if (state.open) { (j.msgs || []).forEach(bubble); if (j.msgs && j.msgs.length) scroll(); if ('open' in j) status(j.open, ''); }
            else setBadge(j.unread);
        }).catch(function () {});
    }
    function loop() { clearInterval(state.timer); state.timer = setInterval(poll, state.open ? 4000 : 60000); }
    function openBox() {
        state.open = true; box.classList.add('on'); btn.classList.add('on');
        (state.loaded ? Promise.resolve() : load()).then(function () { poll(); scroll(); setTimeout(function () { if (window.innerWidth > 700) ta.focus(); }, 50); });
        loop();
    }
    function closeBox() { state.open = false; box.classList.remove('on'); btn.classList.remove('on'); loop(); }
    btn.onclick = function () { state.open ? closeBox() : openBox(); };
    box.querySelector('.cdc-x').onclick = closeBox;

    /* ---- 보내기 ---- */
    function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 110) + 'px'; }
    ta.addEventListener('input', grow);
    ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.innerWidth > 700) { e.preventDefault(); box.querySelector('.cdc-input').requestSubmit ? box.querySelector('.cdc-input').requestSubmit() : send(); } });
    function send() {
        var t = ta.value.trim(); if (!t || state.busy) return;
        state.busy = true;
        post({ act: 'send', text: t, after: state.last }).then(function (j) {
            state.busy = false;
            if (!j.ok) { alert(j.msg || '보내지 못했어요.'); return; }
            ta.value = ''; grow(); state.has = true;
            (j.msgs || []).forEach(bubble); scroll();
            if (j.need_contact && !state.contactAsked) { state.contactAsked = true; cform.hidden = false; }
        }).catch(function () { state.busy = false; alert('보내지 못했어요. 인터넷 연결을 확인해 주세요.'); });
    }
    box.querySelector('.cdc-input').addEventListener('submit', function (e) { e.preventDefault(); send(); });
    cform.addEventListener('submit', function (e) {
        e.preventDefault();
        post({ act: 'contact', name: cform.name.value, hp: cform.hp.value }).then(function (j) {
            if (!j.ok) { alert(j.msg || '저장하지 못했어요.'); return; }
            cform.hidden = true; bubble({ from: 'bot', text: '연락처를 남겨 주셨어요. 답변이 늦어지면 이 번호로 연락드릴게요.' }); scroll();
        });
    });
    cform.querySelector('.cdc-cskip').onclick = function () { cform.hidden = true; };

    /* ---- 처음: 안 읽은 답변 확인, ?chat=1 이면 바로 열기 ---- */
    post({ act: 'unread' }).then(function (j) { if (j && j.ok) { state.has = !!j.has; setBadge(j.unread); loop(); } }).catch(function () {});
    if (/[?&]chat=1/.test(location.search)) openBox();
    window.cdChatOpen = openBox;
})();

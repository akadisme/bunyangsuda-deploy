// 분양수다 앱 화면
(function () {
  'use strict';
  var $app = document.getElementById('app');
  var S = { me: null, roles: [], regions: [], cats: [], showJobs: 0, curRoom: null, socket: null, room: null, msgs: [], region: '', jobRole: '', jobRegion: '' };

  // ---------- 도구 ----------
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function api(a, data) {
    return fetch('./api.php?a=' + a, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data || {}) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, msg: '잠시 문제가 생겼어요.' }; }); })
      .then(function (j) { if (!j.ok && j.msg === '로그인이 필요해요.') { S.me = null; go('#/login'); } return j; })
      .catch(function () { return { ok: false, msg: '인터넷 연결을 확인해 주세요.' }; });
  }
  var toastT;
  function toast(msg) { var t = document.getElementById('toast'); t.textContent = msg; t.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove('on'); }, 2400); }
  function go(h) { if (location.hash === h) route(); else location.hash = h; }
  function ago(s) {
    if (!s) return '';
    var d = new Date(s.replace(' ', 'T') + '+09:00'), diff = (Date.now() - d.getTime()) / 1000;
    if (diff < 60) return '방금'; if (diff < 3600) return Math.floor(diff / 60) + '분 전';
    if (diff < 86400) return Math.floor(diff / 3600) + '시간 전'; if (diff < 172800) return '어제';
    return Math.floor(diff / 86400) + '일 전';
  }
  function hm(s) { return s ? s.slice(11, 16) : ''; }
  var I = {
    home: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 11l8-6 8 6v9H4z"/></svg>',
    chat: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg>',
    anon: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="9" r="4"/><path d="M5 20c1-4 4-6 7-6s6 2 7 6"/><path d="M9 9h6"/></svg>',
    job: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5h6v2"/></svg>',
    me: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-5 5-7 8-7s7 2 8 7"/></svg>',
    back: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#23302A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>',
    send: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h13"/><path d="M13 6l6 6-6 6"/></svg>',
    house: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#2F6B4F" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 11l8-6 8 6v9H4z"/><path d="M10 20v-5h4v5"/></svg>',
    search: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5F6B64" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>'
  };
  function nav(on) {
    var items = [['#/rooms', '현장방', I.home, 'rooms'], ['#/room/1', '전체방', I.chat, 'all'], ['#/room/2', '익명방', I.anon, 'anon']];
    if (S.showJobs) items.push(['#/jobs', '구인', I.job, 'jobs']);
    items.push(['#/me', '내 정보', I.me, 'me']);
    return '<nav class="nav">' + items.map(function (x) { return '<a href="' + x[0] + '" class="' + (x[3] === on ? 'on' : '') + '">' + x[2] + x[1] + '</a>'; }).join('') + '</nav>';
  }
  function sheet(html) {
    var bg = document.createElement('div'); bg.className = 'sheet-bg';
    bg.innerHTML = '<div class="sheet" role="dialog" aria-modal="true">' + html + '</div>';
    bg.addEventListener('click', function (e) { if (e.target === bg) bg.remove(); });
    document.body.appendChild(bg);
    return bg;
  }
  function leaveRoom() { if (S.socket) { S.socket.disconnect(); S.socket = null; } S.room = null; }

  // ---------- 시작 ----------
  function boot() {
    api('me').then(function (j) {
      if (j.ok) { S.me = j.me; S.curRoom = j.current_room || null; S.showJobs = j.show_jobs; S.roles = j.roles || []; S.regions = j.regions || []; S.cats = j.info_cats || []; }
      if (!S.jobRole && S.me) S.jobRole = ['팀원', '팀장', '본부장'].indexOf(S.me.role) >= 0 ? S.me.role : '팀장';
      route();
    });
  }
  window.addEventListener('hashchange', route);
  function route() {
    var h = location.hash || '#/rooms';
    if (!S.me) { leaveRoom(); return viewLogin(); }
    var m;
    if ((m = h.match(/^#\/room\/(\d+)(\/info)?$/))) return viewRoom(parseInt(m[1], 10), !!m[2]);
    leaveRoom();
    if (h === '#/jobs' && S.showJobs) return viewJobs();
    if (h === '#/me') return viewMe();
    if (h === '#/login') return go('#/rooms');
    return viewRooms();
  }

  // ---------- 로그인·가입 ----------
  function viewLogin() {
    var hp = '';
    $app.innerHTML = '<div class="login"><div class="logo">분양수다</div><p>분양 현장 얘기가 차곡차곡 쌓이는 편안한 수다방</p>' +
      '<label class="field"><span>휴대폰 번호</span><input id="hp" inputmode="numeric" autocomplete="tel" placeholder="010-0000-0000"></label>' +
      '<button class="btn" id="sendBtn">카카오톡으로 인증번호 받기</button>' +
      '<div id="codeBox" hidden style="margin-top:18px"><label class="field"><span>인증번호 6자리</span><input id="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6"></label>' +
      '<div class="hint" id="codeHint">카카오톡으로 온 인증번호를 입력해 주세요.</div><button class="btn" id="okBtn">확인</button></div></div>';
    var $hp = document.getElementById('hp');
    document.getElementById('sendBtn').onclick = function () {
      hp = $hp.value; var b = this; b.disabled = true;
      api('send_code', { hp: hp }).then(function (j) {
        b.disabled = false; toast(j.msg || '');
        if (!j.ok) return;
        document.getElementById('codeBox').hidden = false; b.textContent = '인증번호 다시 받기';
        if (j.test_code) { document.getElementById('code').value = j.test_code; document.getElementById('codeHint').textContent = '테스트 모드라 인증번호가 자동으로 채워졌어요.'; }
        document.getElementById('code').focus();
      });
    };
    document.getElementById('okBtn').onclick = function () {
      var b = this; b.disabled = true;
      api('verify_code', { hp: hp, code: document.getElementById('code').value }).then(function (j) {
        b.disabled = false;
        if (!j.ok) return toast(j.msg);
        if (j.is_new) return viewSignup(j.ticket);
        boot();
      });
    };
  }
  function viewSignup(ticket) {
    api('me').then(function (j) {
      var roles = (j.roles || []).map(function (r) { return '<option>' + esc(r) + '</option>'; }).join('');
      $app.innerHTML = '<div class="login"><div class="logo">반가워요!</div><p>수다방에서 쓸 닉네임과 직책을 정해 주세요.</p>' +
        '<label class="field"><span>닉네임 (2~12글자)</span><input id="nick" maxlength="12"></label>' +
        '<label class="field"><span>직책</span><select id="role">' + roles + '</select></label><div class="hint">직책은 현장이 바뀔 때마다 내 정보에서 바꿀 수 있어요.</div>' +
        '<button class="btn" id="joinBtn">시작하기</button></div>';
      document.getElementById('joinBtn').onclick = function () {
        var b = this; b.disabled = true;
        api('signup', { ticket: ticket, nick: document.getElementById('nick').value, role: document.getElementById('role').value }).then(function (r) {
          b.disabled = false; if (!r.ok) return toast(r.msg); location.hash = '#/rooms'; boot();
        });
      };
    });
  }

  // ---------- 현장방 목록 ----------
  function viewRooms() {
    var q = '';
    $app.innerHTML = '<div class="top"><div class="logo">분양수다</div></div><div class="scroll">' +
      '<label class="search">' + I.search + '<input id="q" placeholder="현장 이름으로 찾기" aria-label="현장 이름으로 찾기"></label>' +
      '<div class="chips" id="regions"></div><div class="sec">지금 대화가 활발한 현장</div><div id="list"><div class="empty">불러오는 중…</div></div></div>' +
      '<button class="fab" id="newRoom">+ 현장 방 만들기</button>' + nav('rooms');
    function chips() {
      document.getElementById('regions').innerHTML = [''].concat(S.regions).map(function (r) { return '<button class="chip' + (S.region === r ? ' on' : '') + '" data-r="' + esc(r) + '">' + (r || '전체') + '</button>'; }).join('');
    }
    chips();
    document.getElementById('regions').onclick = function (e) { var b = e.target.closest('[data-r]'); if (!b) return; S.region = b.dataset.r; chips(); load(); };
    var t; document.getElementById('q').oninput = function () { clearTimeout(t); var v = this.value; t = setTimeout(function () { q = v; load(); }, 300); };
    document.getElementById('newRoom').onclick = newRoomSheet;
    function load() {
      api('rooms', { q: q, region: S.region }).then(function (j) {
        var el = document.getElementById('list'); if (!el) return;
        if (!j.ok) { el.innerHTML = '<div class="empty">' + esc(j.msg) + '</div>'; return; }
        if (!j.rooms.length) { el.innerHTML = '<div class="empty">아직 현장 방이 없어요.<br>첫 현장 방을 만들어 보세요!</div>'; return; }
        el.innerHTML = j.rooms.map(function (r) {
          var live = r.online > 0 ? '<div class="live">● 지금 ' + r.online + '명 대화 중</div>' : '<div class="idle">' + (r.last_msg_at ? '마지막 대화 ' + ago(r.last_msg_at) : '아직 대화가 없어요') + '</div>';
          return '<a class="card room" href="#/room/' + r.id + '"><div class="ic">' + I.house + '</div><div style="flex:1;min-width:0"><div class="nm">' + esc(r.name) + '<span class="rg">' + esc(r.region) + '</span></div>' +
            '<div class="pv">' + esc(r.preview || '첫 이야기를 남겨 보세요') + '</div>' + live + '</div></a>';
        }).join('');
      });
    }
    load();
  }
  function newRoomSheet() {
    var opts = S.regions.map(function (r) { return '<option>' + esc(r) + '</option>'; }).join('');
    var bg = sheet('<h2>현장 방 만들기</h2><label class="field"><span>현장 이름</span><input id="rn" maxlength="40" placeholder="예: 아크메르 동탄"></label>' +
      '<label class="field"><span>지역</span><select id="rr">' + opts + '</select></label><div class="hint">같은 이름의 방이 있으면 그 방으로 들어가요.</div><button class="btn" id="rOk">만들기</button>');
    bg.querySelector('#rOk').onclick = function () {
      api('room_create', { name: bg.querySelector('#rn').value, region: bg.querySelector('#rr').value }).then(function (j) {
        if (!j.ok) return toast(j.msg); if (j.msg) toast(j.msg); bg.remove(); go('#/room/' + j.id);
      });
    };
  }

  // ---------- 방 ----------
  function viewRoom(id, infoTab) {
    if (S.room && S.room.id === id && S.socket) { renderRoomShell(infoTab); return; }
    leaveRoom();
    api('room', { id: id }).then(function (j) {
      if (!j.ok) { toast(j.msg); return go('#/rooms'); }
      S.room = j.room; S.msgs = [];
      renderRoomShell(infoTab);
      connect();
    });
  }
  function roomSub() {
    var r = S.room, parts = [];
    if (r.region) parts.push(esc(r.region));
    if (r.type === 'anon') parts.push('모두 익명으로 대화해요');
    parts.push('<span id="onl" style="color:#2F6B4F;font-weight:700">' + (r.online ? '지금 ' + r.online + '명 대화 중' : '') + '</span>');
    return parts.join(' · ');
  }
  function renderRoomShell(infoTab) {
    var r = S.room, site = r.type === 'site';
    var backHref = site ? '#/rooms' : '#/rooms';
    var tabs = site ? '<div class="tabs"><a href="#/room/' + r.id + '" class="' + (infoTab ? '' : 'on') + '">수다</a><a href="#/room/' + r.id + '/info" class="' + (infoTab ? 'on' : '') + '">정보 ' + (r.info_count || '') + '</a></div>' : '';
    var head = '<div class="rhead"><a class="iconbtn" href="' + backHref + '" aria-label="뒤로">' + I.back + '</a><div class="ti"><h1>' + esc(r.name) + '</h1><div class="sub">' + roomSub() + '</div></div></div>' + tabs;
    if (infoTab && site) { $app.innerHTML = head + '<div class="scroll" style="padding-top:12px"><div class="chips" id="cats"></div><div id="infos"><div class="empty">불러오는 중…</div></div><div class="hint" style="text-align:center;margin-top:12px">수다에서 말풍선을 눌러 <b style="color:#2F6B4F">정보로 저장</b>하면 여기에 모여요</div></div>'; return loadInfos(''); }
    var anonOpt = site ? '<div class="row" style="font-size:13px"><label class="sw"><input type="checkbox" id="anon" checked aria-label="익명으로 쓰기"><i></i></label><span>익명으로 쓰기' + (S.curRoom && S.curRoom.id === r.id ? ' · 근무 중 표시가 함께 붙어요' : '') + '</span></div>' : '';
    $app.innerHTML = '<div class="room-wrap">' + head + '<div class="msgs" id="msgs"><div class="empty">불러오는 중…</div></div>' +
      '<div class="compose">' + anonOpt + '<div class="row"><textarea id="txt" rows="1" placeholder="' + (site ? '현장 얘기를 편하게 남겨 보세요' : '편하게 이야기해 보세요') + '" aria-label="메시지 입력"></textarea><button class="send" id="sendMsg" aria-label="보내기">' + I.send + '</button></div></div></div>';
    if (S.msgs.length) drawMsgs(true);
    var $t = document.getElementById('txt');
    $t.oninput = function () { this.style.height = 'auto'; this.style.height = Math.min(this.scrollHeight, 120) + 'px'; };
    $t.onkeydown = function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.innerWidth > 700) { e.preventDefault(); sendMsg(); } };
    document.getElementById('sendMsg').onclick = sendMsg;
    document.getElementById('msgs').onclick = onMsgClick;
    document.getElementById('msgs').onscroll = function () { if (this.scrollTop < 40) loadOlder(); };
  }
  function connect() {
    if (typeof io === 'undefined') { toast('채팅 서버에 연결하지 못했어요.'); return; }
    var sock = io({ path: '/socket.io/', auth: { token: S.me.chat_token }, transports: ['websocket', 'polling'] });
    S.socket = sock;
    sock.on('connect', function () {
      sock.emit('join', { room_id: S.room.id }, function (j) {
        if (!j || !j.ok) return toast((j && j.msg) || '방에 들어가지 못했어요.');
        S.msgs = j.msgs; S.noOlder = j.msgs.length < 80; drawMsgs(true);
      });
    });
    sock.on('connect_error', function (e) { if (e && e.message === 'auth') { api('me').then(function (j) { if (j.me) { S.me = j.me; sock.auth.token = j.me.chat_token; } }); } });
    sock.on('msg', function (m) { if (!S.room || m.room_id !== S.room.id) return; S.msgs.push(m); appendMsg(m); });
    sock.on('msg_update', function (m) { for (var i = 0; i < S.msgs.length; i++) if (S.msgs[i].id === m.id) { m.mine = S.msgs[i].mine; S.msgs[i] = m; } drawMsgs(false); });
    sock.on('presence', function (p) { if (!S.room) return; S.room.online = p.online; var el = document.getElementById('onl'); if (el) el.textContent = p.online ? '지금 ' + p.online + '명 대화 중' : ''; });
  }
  function msgHtml(m) {
    var who = '';
    if (!m.mine) who = '<div class="who"><b>' + esc(m.nick) + '</b>' + (m.role ? '<span class="r">' + esc(m.role) + '</span>' : '') + (m.is_working ? '<span class="badge">근무 중</span>' : (m.is_anon && S.room.type === 'site' ? '<span class="r">구경 중</span>' : '')) + '</div>';
    var body = m.is_blind ? '<div class="bubble blind">블라인드 처리된 메시지예요</div>' : '<button class="bubble" data-id="' + m.id + '">' + esc(m.body) + '</button>';
    if (m.mine && m.is_anon) who = '<div class="who"><span class="r">익명으로 보냄</span>' + (m.is_working ? '<span class="badge">근무 중</span>' : '') + '</div>';
    return '<div class="m' + (m.mine ? ' mine' : '') + '" id="m' + m.id + '">' + who + body + (m.info_saved && !m.is_blind ? '<div class="saved">정보로 저장됨</div>' : '') + '<div class="time">' + hm(m.created_at) + '</div></div>';
  }
  function drawMsgs(bottom) {
    var el = document.getElementById('msgs'); if (!el) return;
    if (!S.msgs.length) { el.innerHTML = '<div class="empty">아직 대화가 없어요.<br>첫 이야기를 남겨 보세요!</div>'; return; }
    var keep = el.scrollHeight - el.scrollTop;
    el.innerHTML = S.msgs.map(msgHtml).join('');
    if (bottom) el.scrollTop = el.scrollHeight; else el.scrollTop = el.scrollHeight - keep;
  }
  function appendMsg(m) {
    var el = document.getElementById('msgs'); if (!el) return;
    var near = el.scrollHeight - el.scrollTop - el.clientHeight < 120;
    if (S.msgs.length === 1) el.innerHTML = '';
    el.insertAdjacentHTML('beforeend', msgHtml(m));
    if (near || m.mine) el.scrollTop = el.scrollHeight;
  }
  function loadOlder() {
    if (S.loadingOlder || S.noOlder || !S.socket || !S.msgs.length) return;
    S.loadingOlder = true;
    S.socket.emit('older', { before: S.msgs[0].id }, function (j) {
      S.loadingOlder = false;
      if (!j || !j.ok) return;
      if (j.msgs.length < 80) S.noOlder = true;
      S.msgs = j.msgs.concat(S.msgs); drawMsgs(false);
    });
  }
  function sendMsg() {
    var $t = document.getElementById('txt'), body = $t.value.trim();
    if (!body || !S.socket) return;
    var anonEl = document.getElementById('anon');
    S.socket.emit('send', { body: body, anon: anonEl ? anonEl.checked : false }, function (j) {
      if (!j || !j.ok) return toast((j && j.msg) || '보내지 못했어요.');
      $t.value = ''; $t.style.height = 'auto';
    });
  }
  function onMsgClick(e) {
    var b = e.target.closest('.bubble[data-id]'); if (!b) return;
    var id = parseInt(b.dataset.id, 10), m = S.msgs.filter(function (x) { return x.id === id; })[0]; if (!m) return;
    var site = S.room.type === 'site', btns = '';
    if (site && !m.info_saved) btns += '<button class="p" data-act="save">정보로 저장</button>';
    if (!m.mine) btns += '<button data-act="report">신고</button>';
    if (S.me.is_admin) btns += '<button data-act="blind">블라인드</button>';
    btns += '<button data-act="copy">복사</button>';
    var bg = sheet('<h2>메시지</h2><div class="bubble" style="margin-bottom:14px;background:#F5F6F3;width:100%">' + esc(m.body) + '</div><div class="acts">' + btns + '</div>');
    bg.querySelector('.acts').onclick = function (ev) {
      var act = ev.target.dataset && ev.target.dataset.act; if (!act) return;
      if (act === 'copy') { if (navigator.clipboard) navigator.clipboard.writeText(m.body); toast('복사했어요.'); bg.remove(); }
      if (act === 'save') {
        bg.querySelector('.sheet').innerHTML = '<h2>어떤 정보인가요?</h2><div class="acts">' + S.cats.map(function (c) { return '<button data-cat="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>';
        bg.querySelector('.acts').onclick = function (e2) {
          var c = e2.target.dataset && e2.target.dataset.cat; if (!c) return;
          api('info_save', { msg_id: id, category: c }).then(function (j) { toast(j.ok ? '정보 탭에 저장했어요.' : j.msg); if (j.ok) S.room.info_count = (S.room.info_count || 0) + 1; bg.remove(); });
        };
      }
      if (act === 'report') {
        bg.querySelector('.sheet').innerHTML = '<h2>신고하기</h2><div class="acts">' + ['욕설·비방', '홍보·광고', '개인정보 노출', '거짓 정보', '기타'].map(function (c) { return '<button data-rs="' + c + '">' + c + '</button>'; }).join('') + '</div>';
        bg.querySelector('.acts').onclick = function (e2) {
          var rs = e2.target.dataset && e2.target.dataset.rs; if (!rs) return;
          api('report', { type: 'msg', id: id, reason: rs }).then(function (j) { toast(j.msg || '신고했어요.'); bg.remove(); });
        };
      }
      if (act === 'blind') api('blind', { id: id, on: 1 }).then(function (j) { toast(j.ok ? '블라인드 처리했어요.' : j.msg); bg.remove(); });
    };
  }
  function loadInfos(cat) {
    var c = document.getElementById('cats');
    if (c) {
      c.innerHTML = [''].concat(S.cats).map(function (x) { return '<button class="chip' + (x === cat ? ' on' : '') + '" data-c="' + esc(x) + '">' + (x || '전체') + '</button>'; }).join('');
      c.onclick = function (e) { var b = e.target.closest('[data-c]'); if (b) loadInfos(b.dataset.c); };
    }
    api('infos', { room_id: S.room.id, category: cat }).then(function (j) {
      var el = document.getElementById('infos'); if (!el) return;
      if (!j.ok) { el.innerHTML = '<div class="empty">' + esc(j.msg) + '</div>'; return; }
      if (!j.infos.length) { el.innerHTML = '<div class="empty">아직 저장된 정보가 없어요.</div>'; return; }
      el.innerHTML = j.infos.map(function (x) {
        return '<div class="card info"><div style="display:flex;justify-content:space-between"><span class="cat">' + esc(x.category) + '</span><span style="font-size:12px;color:#5F6B64">' + ago(x.created_at) + '</span></div>' +
          '<div class="body">' + esc(x.body) + '</div><div class="foot"><span>' + esc(x.writer_label) + '</span><button class="like' + (x.liked == 1 ? ' on' : '') + '" data-like="' + x.id + '">도움돼요 ' + x.likes + '</button></div></div>';
      }).join('');
      el.onclick = function (e) {
        var b = e.target.closest('[data-like]'); if (!b || b.classList.contains('on')) return;
        api('info_like', { id: b.dataset.like }).then(function () { b.classList.add('on'); b.textContent = '도움돼요 ' + (parseInt(b.textContent.replace(/\D/g, ''), 10) + 1); });
      };
    });
  }

  // ---------- 구인구직 ----------
  function viewJobs() {
    $app.innerHTML = '<div class="top"><h1 class="t">구인구직</h1></div><div class="scroll"><div id="jbody"><div class="empty">불러오는 중…</div></div></div>' + nav('jobs');
    api('jobs', { region: S.jobRegion }).then(function (j) {
      var el = document.getElementById('jbody'); if (!el) return;
      if (!j.ok) { el.innerHTML = '<div class="empty">' + esc(j.msg) + '</div>'; return; }
      var html = j.admin_only ? '<div class="notice">지금은 관리자에게만 보여요. 관리자 설정에서 회원 공개를 켜면 모두에게 보여요.</div>' : '';
      if (j.banners.length) html += '<div class="banner" id="bn">' + j.banners.map(function (b, i) { return '<a href="' + esc(b.link || '#') + '" data-i="' + i + '"' + (i ? ' hidden' : '') + (b.link ? ' target="_blank" rel="noopener"' : '') + '><img src="' + esc(b.image) + '" alt="광고 배너"></a>'; }).join('') + (j.banners.length > 1 ? '<span class="cnt" id="bnc">1 / ' + j.banners.length + '</span>' : '') + '</div>';
      html += '<div class="hint" style="margin:0 0 6px">내 직책 기준으로 수수료를 보여 드려요</div><div class="seg" id="seg">' + ['팀원', '팀장', '본부장'].map(function (r) { return '<button class="' + (S.jobRole === r ? 'on' : '') + '" data-role="' + r + '">' + r + '</button>'; }).join('') + '</div>';
      html += '<div class="chips" id="jreg">' + [''].concat(S.regions).map(function (r) { return '<button class="chip' + (S.jobRegion === r ? ' on' : '') + '" data-r="' + esc(r) + '">' + (r || '전국') + '</button>'; }).join('') + '</div>';
      if (!j.jobs.length) html += '<div class="empty">지금 올라온 공고가 없어요.</div>';
      html += j.jobs.map(function (x) {
        var fee = S.jobRole === '팀원' ? x.fee_member : S.jobRole === '본부장' ? x.fee_head : x.fee_leader;
        var room = x.room_id > 0 ? '<a class="golink" href="#/room/' + x.room_id + '"><span>현장 방 · ' + (x.online > 0 ? '<b>지금 ' + x.online + '명 대화 중</b>' : (x.last_msg_at ? '마지막 대화 ' + ago(x.last_msg_at) : '아직 대화 없음')) + ' · 정보 ' + x.info_count + '</span><b>얘기 보기 ›</b></a>' : '';
        return '<div class="card job">' + (x.image ? '<img class="img" src="' + esc(x.image) + '" alt="' + esc(x.title) + ' 현장 사진" loading="lazy">' : '<div class="img"></div>') +
          '<div class="meta">' + esc(x.kind) + ' · ' + esc(x.region) + '</div><div class="tt">' + esc(x.title) + '</div><div class="fee">' + esc(S.jobRole) + ' 수수료 <b>' + esc(fee || '상담 문의') + '</b></div>' +
          '<div class="grid4"><div><small>지급</small><b>' + esc(x.pay_when || '-') + '</b></div><div><small>일비</small><b>' + esc(x.daily || '-') + '</b></div><div><small>광고비</small><b>' + esc(x.ad_support || '-') + '</b></div><div><small>숙소</small><b>' + esc(x.lodging || '-') + '</b></div></div>' +
          (x.body ? '<div style="font-size:14px;line-height:1.5;margin-top:10px;white-space:pre-wrap">' + esc(x.body) + '</div>' : '') +
          (x.phone ? '<a class="btn sm" style="display:inline-flex;align-items:center;margin-top:10px;text-decoration:none" href="tel:' + esc(x.phone) + '">전화 문의 ' + esc(x.phone) + '</a>' : '') + room + '</div>';
      }).join('');
      el.innerHTML = html;
      document.getElementById('seg').onclick = function (e) { var b = e.target.closest('[data-role]'); if (b) { S.jobRole = b.dataset.role; viewJobs(); } };
      document.getElementById('jreg').onclick = function (e) { var b = e.target.closest('[data-r]'); if (b) { S.jobRegion = b.dataset.r; viewJobs(); } };
      if (j.banners.length > 1 && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        var i = 0, n = j.banners.length;
        var iv = setInterval(function () {
          var bn = document.getElementById('bn'); if (!bn) return clearInterval(iv);
          bn.querySelector('[data-i="' + i + '"]').hidden = true; i = (i + 1) % n; bn.querySelector('[data-i="' + i + '"]').hidden = false;
          document.getElementById('bnc').textContent = (i + 1) + ' / ' + n;
        }, 4000);
      }
    });
  }

  // ---------- 내 정보 ----------
  function viewMe() {
    var me = S.me;
    var roles = S.roles.map(function (r) { return '<option' + (r === me.role ? ' selected' : '') + '>' + esc(r) + '</option>'; }).join('');
    $app.innerHTML = '<div class="top"><h1 class="t">내 정보</h1></div><div class="scroll">' +
      '<div class="card"><div style="font-size:13px;color:#5F6B64">가입 번호</div><div style="font-weight:700;margin-top:2px">' + esc(me.hp) + '</div></div>' +
      '<label class="field"><span>닉네임</span><input id="nick" maxlength="12" value="' + esc(me.nick) + '"></label>' +
      '<label class="field"><span>직책 (현장이 바뀌면 바꿔 주세요)</span><select id="role">' + roles + '</select></label>' +
      '<div class="field"><span style="display:block;font-size:13px;color:#5F6B64;margin-bottom:6px">지금 근무 중인 현장</span><div class="row"><div id="curName" style="flex:1;font-weight:700">' + esc(S.curRoom ? S.curRoom.name : '없음') + '</div><button class="btn sm line" id="pick">바꾸기</button></div>' +
      '<div class="hint" style="margin-top:6px">이 현장 방에서 글을 쓰면 "근무 중" 표시가 붙어요. 익명이어도 붙어요.</div></div>' +
      '<label class="field"><span>자랑 칸 (일한 현장, 경력 등)</span><textarea id="bio" maxlength="500">' + esc(me.bio) + '</textarea></label>' +
      '<button class="btn" id="save">저장하기</button><button class="btn line" id="out" style="margin-top:10px">로그아웃</button>' +
      (me.is_admin ? '<a class="btn line" style="display:flex;align-items:center;justify-content:center;margin-top:10px;text-decoration:none" href="/adm/suda_config.php">관리자 설정 열기</a>' : '') + '</div>' + nav('me');
    var cur = S.curRoom ? S.curRoom.id : 0;
    document.getElementById('pick').onclick = function () {
      var bg = sheet('<h2>근무 중인 현장 고르기</h2><label class="search">' + I.search + '<input id="pq" placeholder="현장 이름으로 찾기"></label><div id="pl" style="max-height:50vh;overflow:auto"></div><button class="btn line" id="none" style="margin-top:10px">근무 중인 현장 없음</button>');
      function ld(q) { api('rooms', { q: q }).then(function (j) { bg.querySelector('#pl').innerHTML = (j.rooms || []).map(function (r) { return '<button class="card room" style="width:100%;border:0;text-align:left" data-id="' + r.id + '" data-nm="' + esc(r.name) + '"><div style="flex:1"><div class="nm">' + esc(r.name) + '<span class="rg">' + esc(r.region) + '</span></div></div></button>'; }).join('') || '<div class="empty">없어요. 현장방에서 먼저 방을 만들어 주세요.</div>'; }); }
      ld(''); var t; bg.querySelector('#pq').oninput = function () { clearTimeout(t); var v = this.value; t = setTimeout(function () { ld(v); }, 300); };
      bg.querySelector('#pl').onclick = function (e) { var b = e.target.closest('[data-id]'); if (!b) return; cur = parseInt(b.dataset.id, 10); document.getElementById('curName').textContent = b.dataset.nm; bg.remove(); };
      bg.querySelector('#none').onclick = function () { cur = 0; document.getElementById('curName').textContent = '없음'; bg.remove(); };
    };
    document.getElementById('save').onclick = function () {
      api('update_profile', { nick: document.getElementById('nick').value, role: document.getElementById('role').value, bio: document.getElementById('bio').value, current_room_id: cur }).then(function (j) {
        if (!j.ok) return toast(j.msg); toast('저장했어요.'); boot();
      });
    };
    document.getElementById('out').onclick = function () { api('logout').then(function () { S.me = null; location.hash = '#/login'; route(); }); };
  }

  // 앱 껍데기(나중)에서 푸시 토큰을 넘겨줄 때 쓰는 통로
  window.sudaSetPushToken = function (token, platform) { if (S.me) api('push_token', { token: token, platform: platform || '' }); };

  boot();
})();

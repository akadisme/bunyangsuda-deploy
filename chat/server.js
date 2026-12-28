// 분양수다 실시간 채팅 서버
'use strict';
const http = require('http');
const crypto = require('crypto');
const mysql = require('mysql2/promise');
const { Server } = require('socket.io');

const PORT = parseInt(process.env.SUDA_CHAT_PORT || '3100', 10);
const SECRET = process.env.SUDA_SECRET || '';
if (!SECRET) { console.error('SUDA_SECRET is missing'); process.exit(1); }

const db = mysql.createPool({
  host: process.env.SUDA_DB_HOST || 'localhost',
  user: process.env.SUDA_DB_USER,
  password: process.env.SUDA_DB_PASS,
  database: process.env.SUDA_DB_NAME,
  socketPath: process.env.SUDA_DB_SOCKET || undefined,
  charset: 'utf8mb4',
  connectionLimit: 10,
  dateStrings: true,
});
const G5 = process.env.SUDA_G5_PREFIX || 'g5_';

// ---- 공통 ----
function checkToken(token) {
  const p = String(token || '').split('.');
  if (p.length !== 3) return '';
  const [mbId, exp, sig] = p;
  if (!/^[a-zA-Z0-9_]{1,20}$/.test(mbId) || parseInt(exp, 10) < Date.now() / 1000) return '';
  const good = crypto.createHmac('sha256', SECRET).update(mbId + '.' + exp).digest('hex');
  if (good.length !== sig.length || !crypto.timingSafeEqual(Buffer.from(good), Buffer.from(sig))) return '';
  return mbId;
}

let conf = {}; let confAt = 0;
async function getConf() {
  if (Date.now() - confAt < 30000) return conf;
  const [rows] = await db.query('select k, v from suda_config');
  conf = {}; rows.forEach(r => { conf[r.k] = r.v; }); confAt = Date.now();
  return conf;
}

// PHP 쪽 suda_text_problem 과 같은 규칙
async function textProblem(text, isAdmin) {
  const c = await getConf();
  const words = String(c.banned_words || '').split(/[,\n]/).map(s => s.trim()).filter(Boolean);
  const low = text.toLowerCase();
  for (const w of words) if (low.includes(w.toLowerCase())) return '사용할 수 없는 단어가 들어 있어요.';
  if (!isAdmin && (c.block_contact === undefined || c.block_contact === '1')) {
    const t = text.replace(/[\s\-.]/g, '');
    if (/01[016789]\d{7,8}|0\d{1,2}\d{7,8}|1[5-9]\d{6}/.test(t)) return '전화번호는 올릴 수 없어요.';
    if (/(https?:\/\/|www\.|open\.kakao|카톡\s*아이디|카톡\s*id|오픈채팅)/i.test(text)) return '링크·카톡 아이디는 올릴 수 없어요.';
  }
  return '';
}

async function loadMember(mbId) {
  const [rows] = await db.query(
    `select s.mb_id, s.nick, s.role, s.current_room_id, s.is_blocked, m.mb_level
       from suda_member s join ${G5}member m on m.mb_id = s.mb_id
      where s.mb_id = ? and m.mb_leave_date = '' and m.mb_intercept_date = ''`, [mbId]);
  if (!rows.length || rows[0].is_blocked) return null;
  const r = rows[0];
  return { mbId: r.mb_id, nick: r.nick, role: r.role, currentRoomId: r.current_room_id, isAdmin: r.mb_level >= 10 };
}

function pubMsg(m, me) {
  return {
    id: Number(m.id), room_id: m.room_id,
    nick: m.is_anon ? '익명' : m.nick,
    role: m.is_anon ? '' : m.role,
    is_anon: m.is_anon, is_working: m.is_working,
    body: m.is_blind ? '' : m.body,
    is_blind: m.is_blind, info_saved: m.info_saved,
    created_at: m.created_at,
    mine: me && m.mb_id === me.mbId ? 1 : 0,
  };
}

// ---- 내부 HTTP (PHP 전용, 이 서버 안에서만) ----
const server = http.createServer((req, res) => {
  const local = ['127.0.0.1', '::1', '::ffff:127.0.0.1'].includes(req.socket.remoteAddress);
  if (!req.url.startsWith('/internal/')) { res.writeHead(404); return res.end(); }
  if (!local || req.headers['x-suda-secret'] !== SECRET) { res.writeHead(403); return res.end(); }
  if (req.url === '/internal/stats') {
    const out = {};
    for (const [name, set] of io.sockets.adapter.rooms) {
      if (name.startsWith('r:')) out[name.slice(2)] = countUsers(name);
    }
    res.writeHead(200, { 'Content-Type': 'application/json' });
    return res.end(JSON.stringify(out));
  }
  if (req.url === '/internal/msg_update' && req.method === 'POST') {
    let body = '';
    req.on('data', c => { body += c; if (body.length > 1e5) req.destroy(); });
    req.on('end', async () => {
      try {
        const d = JSON.parse(body);
        const [rows] = await db.query('select * from suda_msg where id = ?', [d.id]);
        if (rows.length) io.to('r:' + rows[0].room_id).emit('msg_update', pubMsg(rows[0], null));
        res.writeHead(200, { 'Content-Type': 'application/json' }); res.end('{"ok":true}');
      } catch (e) { res.writeHead(400); res.end(); }
    });
    return;
  }
  res.writeHead(404); res.end();
});

const io = new Server(server, { path: '/socket.io/', cors: { origin: false }, maxHttpBufferSize: 20000 });

// 방 안의 사람 수 (같은 회원이 여러 기기면 1명)
function countUsers(roomName) {
  const set = io.sockets.adapter.rooms.get(roomName);
  if (!set) return 0;
  const ids = new Set();
  for (const sid of set) { const s = io.sockets.sockets.get(sid); if (s && s.data.me) ids.add(s.data.me.mbId); }
  return ids.size;
}
function sendPresence(roomName) { io.to(roomName).emit('presence', { online: countUsers(roomName) }); }

io.use(async (socket, next) => {
  try {
    const mbId = checkToken(socket.handshake.auth && socket.handshake.auth.token);
    if (!mbId) return next(new Error('auth'));
    const me = await loadMember(mbId);
    if (!me) return next(new Error('auth'));
    socket.data.me = me;
    socket.data.sent = [];
    next();
  } catch (e) { next(new Error('server')); }
});

io.on('connection', (socket) => {
  socket.on('join', async (d, ack) => {
    try {
      const roomId = parseInt(d && d.room_id, 10);
      const [rooms] = await db.query('select id, type from suda_room where id = ? and is_hidden = 0', [roomId]);
      if (!rooms.length) return ack && ack({ ok: false, msg: '없는 방이에요.' });
      for (const r of socket.rooms) if (r.startsWith('r:')) { socket.leave(r); sendPresence(r); }
      // 근무 중 현장이 바뀌었을 수 있으니 회원 정보 새로 읽기
      const fresh = await loadMember(socket.data.me.mbId);
      if (!fresh) return ack && ack({ ok: false, msg: '로그인이 필요해요.' });
      socket.data.me = fresh;
      socket.data.roomId = roomId;
      socket.data.roomType = rooms[0].type;
      socket.join('r:' + roomId);
      const [msgs] = await db.query('select * from suda_msg where room_id = ? order by id desc limit 80', [roomId]);
      ack && ack({ ok: true, msgs: msgs.reverse().map(m => pubMsg(m, fresh)) });
      sendPresence('r:' + roomId);
    } catch (e) { console.error(e); ack && ack({ ok: false, msg: '잠시 문제가 생겼어요.' }); }
  });

  socket.on('older', async (d, ack) => {
    try {
      const roomId = socket.data.roomId; const before = parseInt(d && d.before, 10);
      if (!roomId || !before) return ack && ack({ ok: false });
      const [msgs] = await db.query('select * from suda_msg where room_id = ? and id < ? order by id desc limit 80', [roomId, before]);
      ack && ack({ ok: true, msgs: msgs.reverse().map(m => pubMsg(m, socket.data.me)) });
    } catch (e) { ack && ack({ ok: false }); }
  });

  socket.on('send', async (d, ack) => {
    try {
      const me = socket.data.me; const roomId = socket.data.roomId;
      if (!roomId) return ack && ack({ ok: false, msg: '방에 먼저 들어가 주세요.' });
      const body = String((d && d.body) || '').trim();
      if (!body) return ack && ack({ ok: false });
      if (body.length > 1000) return ack && ack({ ok: false, msg: '1000자까지만 쓸 수 있어요.' });
      // 도배 방지: 1초에 1개, 1분에 20개
      const now = Date.now();
      socket.data.sent = socket.data.sent.filter(t => now - t < 60000);
      if (!me.isAdmin && (socket.data.sent.length >= 20 || (socket.data.sent.length && now - socket.data.sent[socket.data.sent.length - 1] < 1000))) {
        return ack && ack({ ok: false, msg: '조금 천천히 보내 주세요.' });
      }
      const problem = await textProblem(body, me.isAdmin);
      if (problem) return ack && ack({ ok: false, msg: problem });
      const type = socket.data.roomType;
      const anon = type === 'anon' ? 1 : (type === 'site' && d && d.anon ? 1 : 0);
      const working = type === 'site' && me.currentRoomId === roomId ? 1 : 0;
      const created = new Date(Date.now() + 9 * 3600 * 1000).toISOString().slice(0, 19).replace('T', ' ');
      const [r] = await db.query(
        'insert into suda_msg (room_id, mb_id, nick, role, is_anon, is_working, body, created_at) values (?, ?, ?, ?, ?, ?, ?, ?)',
        [roomId, me.mbId, me.nick, me.role, anon, working, body, created]);
      await db.query('update suda_room set last_msg_at = ? where id = ?', [created, roomId]);
      socket.data.sent.push(now);
      const row = { id: r.insertId, room_id: roomId, mb_id: me.mbId, nick: me.nick, role: me.role, is_anon: anon, is_working: working, body, is_blind: 0, info_saved: 0, created_at: created };
      for (const sid of io.sockets.adapter.rooms.get('r:' + roomId) || []) {
        const s = io.sockets.sockets.get(sid);
        if (s) s.emit('msg', pubMsg(row, s.data.me));
      }
      ack && ack({ ok: true });
    } catch (e) { console.error(e); ack && ack({ ok: false, msg: '보내지 못했어요. 다시 시도해 주세요.' }); }
  });

  socket.on('disconnecting', () => {
    const rooms = [...socket.rooms].filter(r => r.startsWith('r:'));
    setTimeout(() => rooms.forEach(sendPresence), 50);
  });
});

server.listen(PORT, '127.0.0.1', () => console.log('suda-chat listening on 127.0.0.1:' + PORT));

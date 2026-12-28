<?php
// 분양수다 앱 API (모든 요청: POST JSON, ?a=동작이름)
define('SUDA_API', true);
include_once __DIR__.'/_common.php';

$a = isset($_GET['a']) ? preg_replace('/[^a-z_]/', '', $_GET['a']) : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') suda_fail('잘못된 요청이에요.', 405);

try {
    switch ($a) {

    // ---------- 가입·로그인 ----------
    case 'send_code':
        $hp = suda_hp(suda_in('hp'));
        if (!$hp) suda_fail('휴대폰 번호를 정확히 입력해 주세요.');
        $ip = suda_ip();
        $recent = suda_one("select count(*) c from suda_verify where hp = ? and created_at > ?", array($hp, date('Y-m-d H:i:s', time() - 60)));
        if ($recent['c'] > 0) suda_fail('1분 뒤에 다시 받아 주세요.');
        $day = suda_one("select count(*) c from suda_verify where hp = ? and created_at > ?", array($hp, date('Y-m-d H:i:s', time() - 86400)));
        if ($day['c'] >= 5) suda_fail('오늘은 인증번호를 더 받을 수 없어요. 내일 다시 시도해 주세요.');
        $ipday = suda_one("select count(*) c from suda_verify where ip = ? and created_at > ?", array($ip, date('Y-m-d H:i:s', time() - 86400)));
        if ($ipday['c'] >= 30) suda_fail('요청이 너무 많아요. 잠시 후 다시 시도해 주세요.');

        $code = (string)random_int(100000, 999999);
        $vr = suda_q("insert into suda_verify (hp, code_hash, ip, expires_at, created_at) values (?, ?, ?, ?, ?)",
            array($hp, hash('sha256', $hp.$code.SUDA_SECRET), $ip, date('Y-m-d H:i:s', time() + 300), suda_now()));

        $tests = array_filter(array_map('suda_hp', preg_split('/[,\s]+/', suda_conf('test_phones'))));
        if (suda_conf('test_mode') === '1' && in_array($hp, $tests, true)) {
            suda_json(array('ok' => true, 'test_code' => $code, 'msg' => '테스트 모드: 인증번호가 화면에 표시돼요.'));
        }
        $err = suda_send_alimtalk($hp, $code);
        if ($err) { suda_q("delete from suda_verify where id = ?", array((int)$vr['id'])); suda_fail($err); }
        suda_json(array('ok' => true, 'msg' => '카카오톡으로 인증번호를 보냈어요.'));

    case 'verify_code':
        $hp = suda_hp(suda_in('hp'));
        $code = preg_replace('/[^0-9]/', '', suda_in('code'));
        if (!$hp || strlen($code) != 6) suda_fail('인증번호 6자리를 입력해 주세요.');
        $v = suda_one("select * from suda_verify where hp = ? and used = 0 order by id desc limit 1", array($hp));
        if (!$v || strtotime($v['expires_at']) < time()) suda_fail('인증번호가 만료됐어요. 다시 받아 주세요.');
        if ($v['tries'] >= 5) suda_fail('5번 틀려서 다시 받아야 해요.');
        if (!hash_equals($v['code_hash'], hash('sha256', $hp.$code.SUDA_SECRET))) {
            suda_q("update suda_verify set tries = tries + 1 where id = ?", array((int)$v['id']));
            suda_fail('인증번호가 맞지 않아요.');
        }
        suda_q("update suda_verify set used = 1 where id = ?", array((int)$v['id']));
        $mem = suda_one("select mb_id, is_blocked from suda_member where hp = ?", array($hp));
        if ($mem) {
            if ($mem['is_blocked']) suda_fail('이용이 제한된 계정이에요.', 403);
            suda_set_login_cookie($mem['mb_id']);
            suda_json(array('ok' => true, 'is_new' => false));
        }
        $exp = time() + 1800;
        suda_json(array('ok' => true, 'is_new' => true, 'ticket' => $hp.'.'.$exp.'.'.suda_sign('signup.'.$hp.'.'.$exp)));

    case 'signup':
        $t = explode('.', suda_in('ticket'));
        if (count($t) != 3 || (int)$t[1] < time() || !hash_equals(suda_sign('signup.'.$t[0].'.'.$t[1]), $t[2])) suda_fail('인증 시간이 지났어요. 처음부터 다시 해 주세요.');
        $hp = suda_hp($t[0]);
        $nick = preg_replace('/\s+/u', '', suda_in('nick'));
        $role = suda_in('role');
        if (mb_strlen($nick) < 2 || mb_strlen($nick) > 12) suda_fail('닉네임은 2~12글자로 정해 주세요.');
        if (preg_match('/[^0-9a-zA-Z가-힣_]/u', $nick)) suda_fail('닉네임은 한글·영문·숫자만 쓸 수 있어요.');
        if (preg_match('/관리자|운영자|admin/iu', $nick)) suda_fail('쓸 수 없는 닉네임이에요.');
        if (!in_array($role, explode(',', SUDA_ROLES), true)) suda_fail('직책을 골라 주세요.');
        if (suda_one("select mb_id from suda_member where hp = ?", array($hp))) suda_fail('이미 가입된 번호예요. 다시 로그인해 주세요.');
        if (suda_one("select mb_id from suda_member where nick = ?", array($nick))) suda_fail('이미 쓰는 닉네임이에요.');

        $mt = G5_TABLE_PREFIX.'member';
        do { $mb_id = 's'.substr(bin2hex(random_bytes(6)), 0, 9); } while (suda_one("select mb_id from $mt where mb_id = ?", array($mb_id)));
        $now = suda_now();
        suda_q("insert into $mt (mb_id, mb_password, mb_name, mb_nick, mb_nick_date, mb_email, mb_level, mb_hp, mb_datetime, mb_ip, mb_email_certify, mb_open, mb_open_date, mb_memo, mb_lost_certify, mb_profile, mb_signature, mb_agree_log)
                values (?, ?, ?, ?, ?, '', 2, ?, ?, ?, ?, 0, ?, '', '', '', '', '')",
            array($mb_id, get_encrypt_string(bin2hex(random_bytes(16))), $nick, $nick, date('Y-m-d'), suda_hp_dash($hp), $now, suda_ip(), $now, date('Y-m-d')));
        suda_q("insert into suda_member (mb_id, nick, role, hp, created_at) values (?, ?, ?, ?, ?)", array($mb_id, $nick, $role, $hp, $now));
        suda_set_login_cookie($mb_id);
        suda_json(array('ok' => true));

    case 'logout':
        suda_clear_login_cookie();
        suda_json(array('ok' => true));

    case 'me':
        $me = suda_me();
        if (!$me) suda_json(array('ok' => true, 'me' => null));
        $jobs = suda_conf('jobs_public') === '1' || $me['is_admin'];
        $room = $me['current_room_id'] ? suda_one("select id, name from suda_room where id = ?", array((int)$me['current_room_id'])) : null;
        suda_json(array('ok' => true, 'me' => suda_public_me($me), 'current_room' => $room, 'show_jobs' => $jobs ? 1 : 0,
            'roles' => explode(',', SUDA_ROLES), 'regions' => explode(',', SUDA_REGIONS), 'info_cats' => explode(',', SUDA_INFO_CATS)));

    case 'update_profile':
        $me = suda_need_login();
        $nick = preg_replace('/\s+/u', '', suda_in('nick', $me['nick']));
        $role = suda_in('role', $me['role']);
        $bio = mb_substr(suda_in('bio', $me['bio']), 0, 500);
        $room_id = (int)suda_in('current_room_id', $me['current_room_id']);
        if (mb_strlen($nick) < 2 || mb_strlen($nick) > 12 || preg_match('/[^0-9a-zA-Z가-힣_]/u', $nick)) suda_fail('닉네임은 한글·영문·숫자 2~12글자로 정해 주세요.');
        if (!$me['is_admin'] && preg_match('/관리자|운영자|admin/iu', $nick)) suda_fail('쓸 수 없는 닉네임이에요.');
        if ($nick !== $me['nick'] && suda_one("select mb_id from suda_member where nick = ?", array($nick))) suda_fail('이미 쓰는 닉네임이에요.');
        if (!in_array($role, explode(',', SUDA_ROLES), true)) suda_fail('직책을 골라 주세요.');
        if ($room_id && !suda_one("select id from suda_room where id = ? and type = 'site' and is_hidden = 0", array($room_id))) $room_id = 0;
        $p = suda_text_problem($bio, $me['is_admin']);
        if ($p) suda_fail('자랑 칸: '.$p);
        suda_q("update suda_member set nick = ?, role = ?, bio = ?, current_room_id = ? where mb_id = ?", array($nick, $role, $bio, $room_id, $me['mb_id']));
        suda_q("update ".G5_TABLE_PREFIX."member set mb_nick = ?, mb_name = ? where mb_id = ?", array($nick, $nick, $me['mb_id']));
        suda_json(array('ok' => true));

    case 'push_token':
        $me = suda_need_login();
        $tok = substr(suda_in('token'), 0, 255);
        if ($tok) suda_q("insert into suda_push_token (token, mb_id, platform, updated_at) values (?, ?, ?, ?) on duplicate key update mb_id = values(mb_id), updated_at = values(updated_at)",
            array($tok, $me['mb_id'], substr(suda_in('platform'), 0, 10), suda_now()));
        suda_json(array('ok' => true));

    // ---------- 방 ----------
    case 'rooms':
        $me = suda_need_login();
        $q = suda_in('q'); $region = suda_in('region');
        $sql = "select r.id, r.name, r.region, r.last_msg_at,
                  (select concat(if(m.is_anon, '익명', m.nick), if(m.is_working, ' · 근무 중', ''), ': ', if(m.is_blind, '블라인드 처리된 메시지', left(m.body, 60))) from suda_msg m where m.room_id = r.id order by m.id desc limit 1) as preview
                from suda_room r where r.type = 'site' and r.is_hidden = 0";
        $params = array();
        if ($q !== '') { $sql .= " and r.name like ?"; $params[] = '%'.$q.'%'; }
        if ($region !== '' && in_array($region, explode(',', SUDA_REGIONS), true)) { $sql .= " and r.region = ?"; $params[] = $region; }
        $sql .= " order by r.last_msg_at is null, r.last_msg_at desc, r.id desc limit 200";
        $rows = suda_q($sql, $params);
        $stats = suda_chat_stats();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['online'] = isset($stats[$r['id']]) ? (int)$stats[$r['id']] : 0; }
        unset($r);
        usort($rows, function ($x, $y) { return $y['online'] - $x['online']; });
        suda_json(array('ok' => true, 'rooms' => $rows, 'online_all' => isset($stats[1]) ? (int)$stats[1] : 0, 'online_anon' => isset($stats[2]) ? (int)$stats[2] : 0));

    case 'room_create':
        $me = suda_need_login();
        $name = trim(preg_replace('/\s+/u', ' ', suda_in('name')));
        $region = suda_in('region');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) suda_fail('현장 이름을 2~40글자로 적어 주세요.');
        if (!in_array($region, explode(',', SUDA_REGIONS), true)) suda_fail('지역을 골라 주세요.');
        $p = suda_text_problem($name, $me['is_admin']);
        if ($p) suda_fail($p);
        $dup = suda_one("select id, is_hidden from suda_room where name_key = ? and type = 'site'", array(suda_room_key($name)));
        if ($dup && !$dup['is_hidden']) suda_json(array('ok' => true, 'id' => (int)$dup['id'], 'msg' => '이미 있는 현장 방이라 그 방으로 들어가요.'));
        $today = suda_one("select count(*) c from suda_room where created_by = ? and created_at > ?", array($me['mb_id'], date('Y-m-d H:i:s', time() - 86400)));
        if (!$me['is_admin'] && $today['c'] >= 3) suda_fail('현장 방은 하루에 3개까지 만들 수 있어요.');
        $r = suda_q("insert into suda_room (type, name, name_key, region, created_by, created_at) values ('site', ?, ?, ?, ?, ?)",
            array($name, suda_room_key($name), $region, $me['mb_id'], suda_now()));
        suda_json(array('ok' => true, 'id' => (int)$r['id']));

    case 'room':
        $me = suda_need_login();
        $room = suda_one("select id, type, name, region from suda_room where id = ? and is_hidden = 0", array((int)suda_in('id')));
        if (!$room) suda_fail('없는 방이에요.', 404);
        $room['id'] = (int)$room['id'];
        $info = suda_one("select count(*) c from suda_info where room_id = ? and is_blind = 0", array($room['id']));
        $members = suda_one("select count(distinct mb_id) c from suda_msg where room_id = ?", array($room['id']));
        $stats = suda_chat_stats();
        $room['info_count'] = (int)$info['c'];
        $room['member_count'] = (int)$members['c'];
        $room['online'] = isset($stats[$room['id']]) ? (int)$stats[$room['id']] : 0;
        suda_json(array('ok' => true, 'room' => $room));

    // ---------- 정보 ----------
    case 'info_save':
        $me = suda_need_login();
        $cat = suda_in('category');
        if (!in_array($cat, explode(',', SUDA_INFO_CATS), true)) suda_fail('분류를 골라 주세요.');
        $m = suda_one("select m.*, r.type from suda_msg m join suda_room r on r.id = m.room_id where m.id = ?", array((int)suda_in('msg_id')));
        if (!$m || $m['is_blind']) suda_fail('저장할 수 없는 메시지예요.');
        if ($m['type'] !== 'site') suda_fail('정보 저장은 현장 방에서만 할 수 있어요.');
        if (suda_one("select id from suda_info where msg_id = ?", array((int)$m['id']))) suda_fail('이미 정보로 저장된 메시지예요.');
        $label = ($m['is_anon'] ? '익명' : $m['nick'].($m['role'] ? ' · '.$m['role'] : '')).($m['is_working'] ? ' · 근무 중' : '');
        suda_q("insert into suda_info (room_id, msg_id, category, body, writer_label, saved_by, created_at) values (?, ?, ?, ?, ?, ?, ?)",
            array((int)$m['room_id'], (int)$m['id'], $cat, $m['body'], $label, $me['mb_id'], suda_now()));
        suda_q("update suda_msg set info_saved = 1 where id = ?", array((int)$m['id']));
        suda_chat_notify('/internal/msg_update', array('id' => (int)$m['id'], 'room_id' => (int)$m['room_id'], 'info_saved' => 1));
        suda_json(array('ok' => true));

    case 'infos':
        $me = suda_need_login();
        $room_id = (int)suda_in('room_id');
        $cat = suda_in('category');
        $sql = "select i.id, i.category, i.body, i.writer_label, i.likes, i.created_at,
                  exists(select 1 from suda_info_like l where l.info_id = i.id and l.mb_id = ?) as liked
                from suda_info i where i.room_id = ? and i.is_blind = 0";
        $params = array($me['mb_id'], $room_id);
        if ($cat !== '' && in_array($cat, explode(',', SUDA_INFO_CATS), true)) { $sql .= " and i.category = ?"; $params[] = $cat; }
        $sql .= " order by i.id desc limit 200";
        suda_json(array('ok' => true, 'infos' => suda_q($sql, $params)));

    case 'info_like':
        $me = suda_need_login();
        $id = (int)suda_in('id');
        $r = suda_q("insert ignore into suda_info_like (info_id, mb_id) values (?, ?)", array($id, $me['mb_id']));
        if ($r['affected']) suda_q("update suda_info set likes = likes + 1 where id = ?", array($id));
        suda_json(array('ok' => true));

    // ---------- 신고·블라인드 ----------
    case 'report':
        $me = suda_need_login();
        $type = suda_in('type') === 'info' ? 'info' : 'msg';
        $id = (int)suda_in('id');
        $reason = mb_substr(suda_in('reason'), 0, 200);
        $table = $type === 'info' ? 'suda_info' : 'suda_msg';
        $target = suda_one("select * from $table where id = ?", array($id));
        if (!$target) suda_fail('없는 글이에요.');
        $r = suda_q("insert ignore into suda_report (target_type, target_id, mb_id, reason, created_at) values (?, ?, ?, ?, ?)", array($type, $id, $me['mb_id'], $reason, suda_now()));
        if (!$r['affected']) suda_json(array('ok' => true, 'msg' => '이미 신고한 글이에요.'));
        $cnt = suda_one("select count(*) c from suda_report where target_type = ? and target_id = ?", array($type, $id));
        $limit = max(1, (int)suda_conf('report_blind', '3'));
        if ($type === 'msg') suda_q("update suda_msg set report_count = ? where id = ?", array((int)$cnt['c'], $id));
        if ($cnt['c'] >= $limit) {
            suda_q("update $table set is_blind = 1 where id = ?", array($id));
            if ($type === 'msg') suda_chat_notify('/internal/msg_update', array('id' => $id, 'room_id' => (int)$target['room_id'], 'is_blind' => 1));
        }
        suda_json(array('ok' => true, 'msg' => '신고가 접수됐어요.'));

    case 'blind':
        $me = suda_need_login();
        if (!$me['is_admin']) suda_fail('관리자만 할 수 있어요.', 403);
        $id = (int)suda_in('id');
        $on = suda_in('on', 1) ? 1 : 0;
        $m = suda_one("select room_id from suda_msg where id = ?", array($id));
        if (!$m) suda_fail('없는 메시지예요.');
        suda_q("update suda_msg set is_blind = ? where id = ?", array($on, $id));
        suda_q("update suda_info set is_blind = ? where msg_id = ?", array($on, $id));
        suda_chat_notify('/internal/msg_update', array('id' => $id, 'room_id' => (int)$m['room_id'], 'is_blind' => $on));
        suda_json(array('ok' => true));

    // ---------- 구인구직 ----------
    case 'jobs':
        $me = suda_need_login();
        if (suda_conf('jobs_public') !== '1' && !$me['is_admin']) suda_fail('아직 준비 중인 메뉴예요.', 403);
        $region = suda_in('region');
        $sql = "select j.*, r.name as room_name,
                  (select count(*) from suda_info i where i.room_id = j.room_id and i.is_blind = 0) as info_count,
                  (select max(m.created_at) from suda_msg m where m.room_id = j.room_id) as last_msg_at
                from suda_job j left join suda_room r on r.id = j.room_id
                where j.start_at <= ? and j.end_at > ?";
        $params = array(suda_now(), suda_now());
        if ($region !== '' && in_array($region, explode(',', SUDA_REGIONS), true)) { $sql .= " and j.region = ?"; $params[] = $region; }
        $sql .= " order by j.start_at desc limit 200";
        $jobs = suda_q($sql, $params);
        $stats = suda_chat_stats();
        foreach ($jobs as &$j) { $j['online'] = isset($stats[$j['room_id']]) ? (int)$stats[$j['room_id']] : 0; }
        unset($j);
        $banners = suda_q("select image, link from suda_banner where is_active = 1 order by sort, id desc");
        suda_json(array('ok' => true, 'jobs' => $jobs, 'banners' => $banners, 'admin_only' => suda_conf('jobs_public') !== '1'));

    default:
        suda_fail('알 수 없는 요청이에요.', 404);
    }
} catch (Exception $e) {
    @file_put_contents(G5_DATA_PATH.'/suda_error.log', date('c').' '.$a.' '.$e->getMessage()."\n", FILE_APPEND);
    suda_fail('잠시 문제가 생겼어요. 다시 시도해 주세요.', 500);
}

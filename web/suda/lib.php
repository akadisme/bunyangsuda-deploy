<?php
// 분양수다 공통 함수
if (!defined('_GNUBOARD_')) exit;

if (is_file(G5_DATA_PATH.'/suda_secret.php')) include_once G5_DATA_PATH.'/suda_secret.php';
if (!defined('SUDA_SECRET')) define('SUDA_SECRET', 'not-installed');
if (!defined('SUDA_CHAT_PORT')) define('SUDA_CHAT_PORT', 3100);

define('SUDA_ROLES', '팀원,팀장,실장,본부장,총괄,대행사대표,기타');
define('SUDA_REGIONS', '서울,경기남부,경기북부,인천,강원,충청,대전,세종,전라,광주,경상,대구,부산,울산,제주');
define('SUDA_INFO_CATS', '수수료,분위기,지원,행사,기타');

function suda_db() { global $g5; return $g5['connect_db']; }

// 준비된 쿼리 실행: suda_q("select * from t where a=?", [$a])
function suda_q($sql, $params = array()) {
    $db = suda_db();
    $st = mysqli_prepare($db, $sql);
    if (!$st) throw new Exception('db prepare: '.mysqli_error($db));
    if ($params) {
        $types = '';
        foreach ($params as $p) $types .= is_int($p) ? 'i' : 's';
        mysqli_stmt_bind_param($st, $types, ...$params);
    }
    if (!mysqli_stmt_execute($st)) throw new Exception('db exec: '.mysqli_stmt_error($st));
    $res = mysqli_stmt_get_result($st);
    if ($res === false) { $r = array('affected' => mysqli_stmt_affected_rows($st), 'id' => mysqli_insert_id($db)); mysqli_stmt_close($st); return $r; }
    $rows = array();
    while ($row = mysqli_fetch_assoc($res)) $rows[] = $row;
    mysqli_stmt_close($st);
    return $rows;
}
function suda_one($sql, $params = array()) { $r = suda_q($sql, $params); return $r ? $r[0] : null; }

function suda_conf($k, $default = '') {
    static $cache = null;
    if ($cache === null) { $cache = array(); foreach (suda_q("select k, v from suda_config") as $r) $cache[$r['k']] = $r['v']; }
    return isset($cache[$k]) ? $cache[$k] : $default;
}
function suda_conf_set($k, $v) {
    suda_q("insert into suda_config (k, v) values (?, ?) on duplicate key update v = values(v)", array($k, (string)$v));
}

function suda_json($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function suda_fail($msg, $code = 400) { suda_json(array('ok' => false, 'msg' => $msg), $code); }

function suda_input() {
    static $in = null;
    if ($in === null) {
        $raw = file_get_contents('php://input');
        $in = $raw ? json_decode($raw, true) : array();
        if (!is_array($in)) $in = array();
    }
    return $in;
}
function suda_in($k, $default = '') {
    $in = suda_input();
    if (!isset($in[$k])) return $default;
    return is_string($in[$k]) ? trim($in[$k]) : $in[$k];
}

function suda_ip() { return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''; }
function suda_now() { return date('Y-m-d H:i:s'); }

function suda_hp($hp) {
    $hp = preg_replace('/[^0-9]/', '', (string)$hp);
    return preg_match('/^01[016789][0-9]{7,8}$/', $hp) ? $hp : '';
}
function suda_hp_dash($hp) {
    return preg_replace('/^(\d{3})(\d{3,4})(\d{4})$/', '$1-$2-$3', $hp);
}

// 로그인 토큰 (채팅 서버와 같은 비밀키로 검증)
function suda_sign($payload) { return hash_hmac('sha256', $payload, SUDA_SECRET); }
function suda_make_token($mb_id, $days = 365) {
    $exp = time() + 86400 * $days;
    $p = $mb_id.'.'.$exp;
    return $p.'.'.suda_sign($p);
}
function suda_check_token($token) {
    $parts = explode('.', (string)$token);
    if (count($parts) != 3) return '';
    list($mb_id, $exp, $sig) = $parts;
    if (!preg_match('/^[a-zA-Z0-9_]{1,20}$/', $mb_id) || (int)$exp < time()) return '';
    if (!hash_equals(suda_sign($mb_id.'.'.$exp), $sig)) return '';
    return $mb_id;
}
function suda_set_login_cookie($mb_id) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    setcookie('suda_auth', suda_make_token($mb_id), array('expires' => time() + 86400 * 365, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
}
function suda_clear_login_cookie() {
    setcookie('suda_auth', '', array('expires' => time() - 3600, 'path' => '/'));
}

// 현재 로그인한 분양수다 회원 (없으면 null)
function suda_me() {
    static $me = false;
    if ($me !== false) return $me;
    $me = null;
    $mb_id = isset($_COOKIE['suda_auth']) ? suda_check_token($_COOKIE['suda_auth']) : '';
    if (!$mb_id) return null;
    $row = suda_one("select s.*, m.mb_level from suda_member s join ".G5_TABLE_PREFIX."member m on m.mb_id = s.mb_id where s.mb_id = ? and m.mb_leave_date = '' and m.mb_intercept_date = ''", array($mb_id));
    if (!$row || $row['is_blocked']) return null;
    $row['is_admin'] = ((int)$row['mb_level'] >= 10) ? 1 : 0;
    $me = $row;
    return $me;
}
function suda_need_login() { $me = suda_me(); if (!$me) suda_fail('로그인이 필요해요.', 401); return $me; }

function suda_public_me($me) {
    return array(
        'mb_id' => $me['mb_id'], 'nick' => $me['nick'], 'role' => $me['role'],
        'hp' => suda_hp_dash($me['hp']), 'current_room_id' => (int)$me['current_room_id'],
        'bio' => $me['bio'], 'is_admin' => (int)$me['is_admin'],
        'chat_token' => suda_make_token($me['mb_id'], 2),
    );
}

// 금지어·연락처 검사 (채팅 서버도 같은 규칙을 씀)
function suda_text_problem($text, $is_admin = false) {
    $words = array_filter(array_map('trim', preg_split('/[,\n]/', suda_conf('banned_words'))));
    foreach ($words as $w) if ($w !== '' && mb_stripos($text, $w) !== false) return '사용할 수 없는 단어가 들어 있어요.';
    if (!$is_admin && suda_conf('block_contact', '1') === '1') {
        $t = preg_replace('/[\s\-\.]/', '', $text);
        if (preg_match('/01[016789]\d{7,8}|0\d{1,2}\d{7,8}|1[5-9]\d{6}/', $t)) return '전화번호는 올릴 수 없어요.';
        if (preg_match('/(https?:\/\/|www\.|open\.kakao|카톡\s*아이디|카톡\s*id|오픈채팅)/iu', $text)) return '링크·카톡 아이디는 올릴 수 없어요.';
    }
    return '';
}

// 채팅 서버에 알리기 (블라인드·정보저장 표시 등)
function suda_chat_notify($path, $data) {
    $ch = curl_init('http://127.0.0.1:'.SUDA_CHAT_PORT.$path);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Suda-Secret: '.SUDA_SECRET),
        CURLOPT_POSTFIELDS => json_encode($data),
    ));
    $res = curl_exec($ch);
    curl_close($ch);
    return $res ? json_decode($res, true) : null;
}
function suda_chat_stats() {
    $ch = curl_init('http://127.0.0.1:'.SUDA_CHAT_PORT.'/internal/stats');
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 1, CURLOPT_HTTPHEADER => array('X-Suda-Secret: '.SUDA_SECRET)));
    $res = curl_exec($ch);
    curl_close($ch);
    $j = $res ? json_decode($res, true) : null;
    return is_array($j) ? $j : array();
}

// 솔라피 알림톡 발송
function suda_send_alimtalk($hp, $code) {
    $key = suda_conf('solapi_key'); $secret = suda_conf('solapi_secret');
    $pfid = suda_conf('solapi_pfid'); $tpl = suda_conf('solapi_template');
    if (!$key || !$secret || !$pfid || !$tpl) return '알림톡 설정이 아직 안 되어 있어요. 관리자에게 문의해 주세요.';
    $date = gmdate('Y-m-d\TH:i:s\Z');
    $salt = bin2hex(random_bytes(16));
    $auth = 'HMAC-SHA256 apiKey='.$key.', date='.$date.', salt='.$salt.', signature='.hash_hmac('sha256', $date.$salt, $secret);
    $msg = array('to' => $hp, 'type' => 'ATA', 'kakaoOptions' => array(
        'pfId' => $pfid, 'templateId' => $tpl, 'variables' => array('#{인증번호}' => $code), 'disableSms' => true,
    ));
    if (suda_conf('solapi_from')) $msg['from'] = preg_replace('/[^0-9]/', '', suda_conf('solapi_from'));
    $ch = curl_init('https://api.solapi.com/messages/v4/send');
    curl_setopt_array($ch, array(
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: '.$auth),
        CURLOPT_POSTFIELDS => json_encode(array('message' => $msg), JSON_UNESCAPED_UNICODE),
    ));
    $res = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($http >= 200 && $http < 300) return '';
    @file_put_contents(G5_DATA_PATH.'/suda_alimtalk_error.log', date('c').' '.$http.' '.$res."\n", FILE_APPEND);
    return '인증번호를 보내지 못했어요. 잠시 후 다시 시도해 주세요.';
}

// 파이어베이스 앱 푸시 (서비스 계정 JSON 사용)
function suda_fcm_access_token($sa) {
    $now = time();
    $b64 = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
    $head = $b64(json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
    $claim = $b64(json_encode(array('iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600)));
    $sig = '';
    if (!openssl_sign($head.'.'.$claim, $sig, $sa['private_key'], 'sha256WithRSAEncryption')) return '';
    $jwt = $head.'.'.$claim.'.'.$b64($sig);
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => http_build_query(array('grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt))));
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return isset($res['access_token']) ? $res['access_token'] : '';
}
function suda_push_all($title, $body) {
    $sa = json_decode(suda_conf('fcm_json'), true);
    if (!$sa || empty($sa['project_id'])) return array('error' => '파이어베이스 서비스 계정 JSON을 먼저 설정에 넣어 주세요.');
    $token = suda_fcm_access_token($sa);
    if (!$token) return array('error' => '파이어베이스 인증에 실패했어요. JSON 내용을 확인해 주세요.');
    $sent = 0; $failed = 0;
    foreach (suda_q("select token from suda_push_token") as $r) {
        $ch = curl_init('https://fcm.googleapis.com/v1/projects/'.$sa['project_id'].'/messages:send');
        curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer '.$token),
            CURLOPT_POSTFIELDS => json_encode(array('message' => array('token' => $r['token'],
                'notification' => array('title' => $title, 'body' => $body))), JSON_UNESCAPED_UNICODE)));
        curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($http == 200) $sent++; else { $failed++; if ($http == 404) suda_q("delete from suda_push_token where token = ?", array($r['token'])); }
    }
    suda_q("insert into suda_push_log (title, body, sent, failed, created_at) values (?, ?, ?, ?, ?)", array($title, $body, $sent, $failed, suda_now()));
    return array('sent' => $sent, 'failed' => $failed);
}

function suda_room_key($name) { return mb_strtolower(preg_replace('/\s+/u', '', $name)); }

function suda_upload_image($field) {
    if (empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) return '';
    $info = @getimagesize($_FILES[$field]['tmp_name']);
    $ext = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp');
    if (!$info || !isset($ext[$info[2]])) return '';
    $dir = G5_DATA_PATH.'/suda';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $name = date('Ymd').'_'.bin2hex(random_bytes(6)).'.'.$ext[$info[2]];
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir.'/'.$name)) return '';
    return '/'.G5_DATA_DIR.'/suda/'.$name;
}

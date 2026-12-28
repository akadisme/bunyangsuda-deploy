-- 분양수다 테이블 (여러 번 실행해도 안전)
CREATE TABLE IF NOT EXISTS suda_config (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v MEDIUMTEXT NOT NULL
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_member (
  mb_id VARCHAR(20) NOT NULL PRIMARY KEY,
  nick VARCHAR(20) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT '팀원',
  hp VARCHAR(20) NOT NULL,
  current_room_id INT NOT NULL DEFAULT 0,
  bio VARCHAR(500) NOT NULL DEFAULT '',
  is_blocked TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uk_hp (hp),
  UNIQUE KEY uk_nick (nick)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_verify (
  id INT AUTO_INCREMENT PRIMARY KEY,
  hp VARCHAR(20) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  tries INT NOT NULL DEFAULT 0,
  used TINYINT NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY k_hp (hp, created_at),
  KEY k_ip (ip, created_at)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_room (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(10) NOT NULL DEFAULT 'site',
  name VARCHAR(60) NOT NULL,
  name_key VARCHAR(60) NOT NULL DEFAULT '',
  region VARCHAR(20) NOT NULL DEFAULT '',
  is_hidden TINYINT NOT NULL DEFAULT 0,
  created_by VARCHAR(20) NOT NULL DEFAULT '',
  last_msg_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY k_type (type, is_hidden, last_msg_at),
  KEY k_name (name_key)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_msg (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  mb_id VARCHAR(20) NOT NULL,
  nick VARCHAR(20) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT '',
  is_anon TINYINT NOT NULL DEFAULT 0,
  is_working TINYINT NOT NULL DEFAULT 0,
  body TEXT NOT NULL,
  is_blind TINYINT NOT NULL DEFAULT 0,
  info_saved TINYINT NOT NULL DEFAULT 0,
  report_count INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY k_room (room_id, id),
  FULLTEXT KEY ft_body (body)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_info (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  msg_id BIGINT NOT NULL,
  category VARCHAR(10) NOT NULL DEFAULT '기타',
  body TEXT NOT NULL,
  writer_label VARCHAR(40) NOT NULL DEFAULT '',
  saved_by VARCHAR(20) NOT NULL,
  likes INT NOT NULL DEFAULT 0,
  is_blind TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uk_msg (msg_id),
  KEY k_room (room_id, id)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_info_like (
  info_id INT NOT NULL,
  mb_id VARCHAR(20) NOT NULL,
  PRIMARY KEY (info_id, mb_id)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_report (
  id INT AUTO_INCREMENT PRIMARY KEY,
  target_type VARCHAR(10) NOT NULL,
  target_id BIGINT NOT NULL,
  mb_id VARCHAR(20) NOT NULL,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  handled TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uk_once (target_type, target_id, mb_id)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_job (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  region VARCHAR(20) NOT NULL DEFAULT '',
  kind VARCHAR(20) NOT NULL DEFAULT '아파트',
  room_id INT NOT NULL DEFAULT 0,
  image VARCHAR(255) NOT NULL DEFAULT '',
  fee_member VARCHAR(30) NOT NULL DEFAULT '',
  fee_leader VARCHAR(30) NOT NULL DEFAULT '',
  fee_head VARCHAR(30) NOT NULL DEFAULT '',
  pay_when VARCHAR(30) NOT NULL DEFAULT '',
  daily VARCHAR(30) NOT NULL DEFAULT '',
  ad_support VARCHAR(30) NOT NULL DEFAULT '',
  lodging VARCHAR(30) NOT NULL DEFAULT '',
  phone VARCHAR(20) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  start_at DATETIME NOT NULL,
  end_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY k_end (end_at)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_banner (
  id INT AUTO_INCREMENT PRIMARY KEY,
  image VARCHAR(255) NOT NULL,
  link VARCHAR(255) NOT NULL DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_push_token (
  token VARCHAR(255) NOT NULL PRIMARY KEY,
  mb_id VARCHAR(20) NOT NULL,
  platform VARCHAR(10) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  KEY k_mb (mb_id)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suda_push_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(300) NOT NULL,
  sent INT NOT NULL DEFAULT 0,
  failed INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO suda_room (id, type, name, name_key, region, created_at) VALUES
 (1, 'all', '전체방', '전체방', '', NOW()),
 (2, 'anon', '익명방', '익명방', '', NOW());

INSERT IGNORE INTO suda_config (k, v) VALUES
 ('jobs_public', '0'),
 ('test_mode', '1'),
 ('test_phones', ''),
 ('block_contact', '1'),
 ('report_blind', '3'),
 ('banned_words', ''),
 ('solapi_key', ''),
 ('solapi_secret', ''),
 ('solapi_pfid', ''),
 ('solapi_template', ''),
 ('solapi_from', ''),
 ('fcm_json', '');

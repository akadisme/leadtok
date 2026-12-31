CREATE TABLE IF NOT EXISTS `lt_setting` (
  `k` varchar(64) NOT NULL,
  `v` mediumtext,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_member` (
  `mb_id` varchar(20) NOT NULL,
  `plan` varchar(10) NOT NULL DEFAULT 'trial',
  `expire_date` date DEFAULT NULL,
  `solapi_key` varchar(100) NOT NULL DEFAULT '',
  `solapi_secret` text,
  `sender_from` varchar(20) NOT NULL DEFAULT '',
  `auto_renew` tinyint NOT NULL DEFAULT 1,
  `hidden_tpls` text,
  `tpl_recent` text,
  `show_key` tinyint NOT NULL DEFAULT 0,
  `all_platform` tinyint NOT NULL DEFAULT 0,
  `memo` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_fb_page` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `page_id` varchar(40) NOT NULL,
  `page_name` varchar(255) NOT NULL DEFAULT '',
  `page_token` text,
  `active` tinyint NOT NULL DEFAULT 1,
  `subscribed` tinyint NOT NULL DEFAULT 0,
  `last_error` varchar(500) NOT NULL DEFAULT '',
  `broken_at` datetime DEFAULT NULL,
  `broken_msg` varchar(300) NOT NULL DEFAULT '',
  `broken_sms_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mb_page` (`mb_id`, `page_id`),
  KEY `page_id` (`page_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_source` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `type` varchar(10) NOT NULL,
  `name` varchar(255) NOT NULL DEFAULT '',
  `page_id` varchar(40) NOT NULL DEFAULT '',
  `page_name` varchar(255) NOT NULL DEFAULT '',
  `form_id` varchar(40) NOT NULL DEFAULT '',
  `form_status` varchar(20) NOT NULL DEFAULT '',
  `form_created` datetime DEFAULT NULL,
  `sheet_id` varchar(100) NOT NULL DEFAULT '',
  `sheet_tab` varchar(255) NOT NULL DEFAULT '',
  `questions` mediumtext,
  `active` tinyint NOT NULL DEFAULT 0,
  `box` tinyint NOT NULL DEFAULT 0,
  `pf_id` varchar(100) NOT NULL DEFAULT '',
  `template_id` varchar(100) NOT NULL DEFAULT '',
  `template_name` varchar(255) NOT NULL DEFAULT '',
  `var_map` text,
  `admins` text,
  `staff` text,
  `rr_last` int NOT NULL DEFAULT -1,
  `last_row` int NOT NULL DEFAULT 0,
  `last_checked` datetime DEFAULT NULL,
  `last_error` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mb_id` (`mb_id`),
  KEY `form_id` (`form_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_lead` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `source_id` int NOT NULL,
  `ext_id` varchar(100) NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT '',
  `phone` varchar(20) NOT NULL DEFAULT '',
  `answers` mediumtext,
  `lead_time` datetime DEFAULT NULL,
  `received_at` datetime NOT NULL,
  `send_status` varchar(10) NOT NULL DEFAULT 'none',
  `send_msg` varchar(500) NOT NULL DEFAULT '',
  `assigned` varchar(100) NOT NULL DEFAULT '',
  `campaign_name` varchar(255) NOT NULL DEFAULT '',
  `adset_name` varchar(255) NOT NULL DEFAULT '',
  `platform` varchar(20) NOT NULL DEFAULT '',
  `sent_at` datetime DEFAULT NULL,
  `memo` varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `src_ext` (`source_id`, `ext_id`),
  KEY `mb_time` (`mb_id`, `received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_send_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `lead_id` int NOT NULL DEFAULT 0,
  `to_phone` varchar(20) NOT NULL DEFAULT '',
  `who` varchar(100) NOT NULL DEFAULT '',
  `ok` tinyint NOT NULL DEFAULT 0,
  `message` varchar(300) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mb_id` (`mb_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_order` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `plan` varchar(10) NOT NULL,
  `months` int NOT NULL DEFAULT 1,
  `amount` int NOT NULL DEFAULT 0,
  `depositor` varchar(50) NOT NULL DEFAULT '',
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_error` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `kind` varchar(30) NOT NULL DEFAULT '',
  `message` varchar(1000) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_app_device` (
  `id` int NOT NULL AUTO_INCREMENT,
  `token` varchar(255) NOT NULL,
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `platform` varchar(10) NOT NULL DEFAULT '',
  `app_version` varchar(20) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `seen_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_push_type` (
  `code` varchar(30) NOT NULL,
  `title` varchar(100) NOT NULL DEFAULT '',
  `descr` varchar(255) NOT NULL DEFAULT '',
  `grp` varchar(20) NOT NULL DEFAULT '',
  `default_on` tinyint NOT NULL DEFAULT 1,
  `admin_only` tinyint NOT NULL DEFAULT 0,
  `active` tinyint NOT NULL DEFAULT 1,
  `sort` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_push_pref` (
  `mb_id` varchar(20) NOT NULL,
  `code` varchar(30) NOT NULL,
  `on` tinyint NOT NULL DEFAULT 1,
  PRIMARY KEY (`mb_id`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_push_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `code` varchar(30) NOT NULL DEFAULT '',
  `title` varchar(200) NOT NULL DEFAULT '',
  `body` varchar(1000) NOT NULL DEFAULT '',
  `link` varchar(500) NOT NULL DEFAULT '',
  `sent` int NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mb_time` (`mb_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 앱에서 바깥 인터넷(크롬)으로 잠깐 나갔다 돌아올 때 쓰는 일회용 표 (페이스북 연결 등 · 20분)
CREATE TABLE IF NOT EXISTS `lt_app_ticket` (
  `id` varchar(64) NOT NULL,
  `kind` varchar(20) NOT NULL DEFAULT '',
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `data` mediumtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 카드 정기결제(이니시스) 결제 내역 — 첫 결제(first) · 매달 자동 결제(renew)
CREATE TABLE IF NOT EXISTS `lt_bill` (
  `id` int NOT NULL AUTO_INCREMENT,
  `oid` varchar(64) NOT NULL,
  `mb_id` varchar(20) NOT NULL,
  `plan` varchar(10) NOT NULL DEFAULT '',
  `price` int NOT NULL DEFAULT 0,
  `kind` varchar(10) NOT NULL DEFAULT 'first',
  `status` varchar(10) NOT NULL DEFAULT 'ready',
  `tid` varchar(64) NOT NULL DEFAULT '',
  `card` varchar(60) NOT NULL DEFAULT '',
  `msg` varchar(255) NOT NULL DEFAULT '',
  `test` tinyint NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `oid` (`oid`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== 알림톡 딜러사(엠앤와이즈) 발송 · 충전금 =====
-- 충전금 지갑 (회원당 1줄) · 충전용 카드(빌키)는 구독 카드와 따로
CREATE TABLE IF NOT EXISTS `lt_wallet` (
  `mb_id` varchar(20) NOT NULL,
  `balance` int NOT NULL DEFAULT 0,
  `card_key` text,
  `card_name` varchar(60) NOT NULL DEFAULT '',
  `auto_on` tinyint NOT NULL DEFAULT 0,
  `auto_below` int NOT NULL DEFAULT 3000,
  `auto_amount` int NOT NULL DEFAULT 10000,
  `auto_fail` tinyint NOT NULL DEFAULT 0,
  `auto_try` datetime DEFAULT NULL,
  `warn_on` tinyint NOT NULL DEFAULT 1,
  `warn_below` int NOT NULL DEFAULT 1000,
  `warned_at` datetime DEFAULT NULL,
  `empty_at` datetime DEFAULT NULL,
  `biz_info` text,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 충전금 내역 (+충전 / -사용 / +실패 환급 / -환불)
CREATE TABLE IF NOT EXISTS `lt_wallet_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `kind` varchar(12) NOT NULL DEFAULT 'use',
  `amount` int NOT NULL DEFAULT 0,
  `balance` int NOT NULL DEFAULT 0,
  `ref` varchar(64) NOT NULL DEFAULT '',
  `memo` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mb_time` (`mb_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 충전 결제 (카드 등록 · 충전 · 자동충전)
CREATE TABLE IF NOT EXISTS `lt_charge` (
  `id` int NOT NULL AUTO_INCREMENT,
  `oid` varchar(64) NOT NULL,
  `mb_id` varchar(20) NOT NULL,
  `amount` int NOT NULL DEFAULT 0,
  `kind` varchar(10) NOT NULL DEFAULT 'charge',
  `status` varchar(10) NOT NULL DEFAULT 'ready',
  `tid` varchar(64) NOT NULL DEFAULT '',
  `card` varchar(60) NOT NULL DEFAULT '',
  `msg` varchar(255) NOT NULL DEFAULT '',
  `test` tinyint NOT NULL DEFAULT 0,
  `tax` tinyint NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `oid` (`oid`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 세금계산서 신청 · 환불 신청 (관리자가 처리)
CREATE TABLE IF NOT EXISTS `lt_wallet_req` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `kind` varchar(10) NOT NULL DEFAULT 'tax',
  `amount` int NOT NULL DEFAULT 0,
  `ref` varchar(64) NOT NULL DEFAULT '',
  `data` text,
  `status` varchar(10) NOT NULL DEFAULT 'req',
  `memo` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kind_status` (`kind`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 회원 카카오 채널 (발신프로필) · mb_id='' 는 리드톡 기본 채널
CREATE TABLE IF NOT EXISTS `lt_channel` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `sender_key` varchar(60) NOT NULL,
  `yellow_id` varchar(60) NOT NULL DEFAULT '',
  `name` varchar(100) NOT NULL DEFAULT '',
  `phone` varchar(20) NOT NULL DEFAULT '',
  `category` varchar(20) NOT NULL DEFAULT '',
  `status` varchar(10) NOT NULL DEFAULT 'A',
  `in_group` tinyint NOT NULL DEFAULT 0,
  `info` text,
  `created_at` datetime NOT NULL,
  `checked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sender_key` (`sender_key`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 알림톡 템플릿 (딜러사에 등록한 것의 사본) · mb_id='' + key_type G 는 리드톡 공용(그룹) 템플릿
CREATE TABLE IF NOT EXISTS `lt_tpl` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `sender_key` varchar(60) NOT NULL DEFAULT '',
  `key_type` char(1) NOT NULL DEFAULT 'S',
  `code` varchar(30) NOT NULL,
  `name` varchar(200) NOT NULL DEFAULT '',
  `msg_type` varchar(2) NOT NULL DEFAULT 'BA',
  `emph_type` varchar(10) NOT NULL DEFAULT 'NONE',
  `title` varchar(100) NOT NULL DEFAULT '',
  `subtitle` varchar(100) NOT NULL DEFAULT '',
  `content` text,
  `extra` text,
  `buttons` text,
  `category` varchar(10) NOT NULL DEFAULT '',
  `insp` varchar(4) NOT NULL DEFAULT 'REG',
  `status` varchar(2) NOT NULL DEFAULT 'R',
  `block` tinyint NOT NULL DEFAULT 0,
  `dormant` tinyint NOT NULL DEFAULT 0,
  `comments` text,
  `image_name` varchar(200) NOT NULL DEFAULT '',
  `image_url` varchar(500) NOT NULL DEFAULT '',
  `header` varchar(50) NOT NULL DEFAULT '',
  `highlight` text,
  `item` text,
  `security` tinyint NOT NULL DEFAULT 0,
  `hidden` tinyint NOT NULL DEFAULT 0,
  `deleted` tinyint NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sk_code` (`sender_key`, `code`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 발송 묶음 (리드 알림 1건 · 웹에서 보내기 1번 · API 요청 1번)
CREATE TABLE IF NOT EXISTS `lt_msg_group` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `mb_id` varchar(20) NOT NULL,
  `src` varchar(8) NOT NULL DEFAULT 'web',
  `title` varchar(255) NOT NULL DEFAULT '',
  `channel_name` varchar(100) NOT NULL DEFAULT '',
  `tpl_name` varchar(200) NOT NULL DEFAULT '',
  `total` int NOT NULL DEFAULT 0,
  `ok` int NOT NULL DEFAULT 0,
  `fail` int NOT NULL DEFAULT 0,
  `wait` int NOT NULL DEFAULT 0,
  `cost` int NOT NULL DEFAULT 0,
  `status` varchar(8) NOT NULL DEFAULT 'wait',
  `sched_at` datetime DEFAULT NULL,
  `req_ip` varchar(45) NOT NULL DEFAULT '',
  `log` text,
  `created_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gid` (`gid`),
  KEY `mb_time` (`mb_id`, `created_at`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 메시지 1건
CREATE TABLE IF NOT EXISTS `lt_msg` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `mb_id` varchar(20) NOT NULL,
  `cust_sn` varchar(64) NOT NULL,
  `sn` varchar(40) NOT NULL DEFAULT '',
  `sender_key` varchar(60) NOT NULL DEFAULT '',
  `tpl_code` varchar(30) NOT NULL DEFAULT '',
  `phone` varchar(20) NOT NULL DEFAULT '',
  `who` varchar(60) NOT NULL DEFAULT '',
  `content` text,
  `title` varchar(100) NOT NULL DEFAULT '',
  `buttons` text,
  `xtra` text,
  `status` varchar(6) NOT NULL DEFAULT 'wait',
  `code` varchar(4) NOT NULL DEFAULT '',
  `alt` varchar(6) NOT NULL DEFAULT '',
  `alt_msg` varchar(255) NOT NULL DEFAULT '',
  `cost` int NOT NULL DEFAULT 0,
  `lead_id` int NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cust_sn` (`cust_sn`),
  KEY `gid` (`gid`),
  KEY `mb_time` (`mb_id`, `created_at`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 외부 API 키 (솔라피처럼 키 + 비밀키)
CREATE TABLE IF NOT EXISTS `lt_api_key` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `api_key` varchar(40) NOT NULL,
  `api_secret` text,
  `name` varchar(60) NOT NULL DEFAULT '',
  `active` tinyint NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `last_used` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `api_key` (`api_key`),
  KEY `mb_id` (`mb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 로그인 기록 (새 기기 로그인 알림) · 2단계 인증 번호
CREATE TABLE IF NOT EXISTS `lt_login_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mb_id` varchar(20) NOT NULL,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `ua` varchar(255) NOT NULL DEFAULT '',
  `fp` varchar(40) NOT NULL DEFAULT '',
  `ok` tinyint NOT NULL DEFAULT 1,
  `alerted` tinyint NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `mb_fp` (`mb_id`, `fp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 외부 API salt 다시 쓰기 막기 (15분 보관)
CREATE TABLE IF NOT EXISTS `lt_api_nonce` (
  `k` char(40) NOT NULL,
  `t` int NOT NULL,
  PRIMARY KEY (`k`),
  KEY `t` (`t`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lt_mail_code` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`,`created_at`),
  KEY `email` (`email`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

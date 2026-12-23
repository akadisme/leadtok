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

-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- 主机： localhost
-- 生成日期： 2025-10-06 21:48:08
-- 服务器版本： 8.0.36
-- PHP 版本： 8.1.32

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+08:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;


-- --------------------------------------------------------

--
-- 表的结构 `app_tokens`
--

CREATE TABLE `app_tokens` (
  `id` int NOT NULL,
  `token` varchar(255) NOT NULL COMMENT '用于访问接口的唯一 Token',
  `description` varchar(255) DEFAULT NULL COMMENT '备注信息（如设备名、用途等）',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `expires_at` datetime DEFAULT NULL COMMENT '可选的过期时间',
  `last_used_at` datetime DEFAULT NULL COMMENT '最后使用时间',
  `usage_count` int DEFAULT '0' COMMENT '被使用的次数',
  `is_active` tinyint(1) DEFAULT '1' COMMENT '是否启用，1为启用，0为禁用'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COMMENT='接口访问 Token 表';

-- --------------------------------------------------------

--
-- 表的结构 `budgets`
--

CREATE TABLE `budgets` (
  `id` tinyint UNSIGNED NOT NULL DEFAULT '1',
  `total_budget` decimal(10,2) NOT NULL DEFAULT '0.00',
  `drink_budget` decimal(10,2) NOT NULL DEFAULT '0.00',
  `takeout_budget` decimal(10,2) NOT NULL DEFAULT '0.00',
  `daily_budget` decimal(10,2) NOT NULL DEFAULT '0.00',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ;

-- --------------------------------------------------------

--
-- 表的结构 `daily_channels`
--

CREATE TABLE `daily_channels` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `daily_methods`
--

CREATE TABLE `daily_methods` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_credit_card` tinyint(1) NOT NULL DEFAULT '0',
  `billing_day` tinyint DEFAULT NULL,
  `due_day` tinyint DEFAULT NULL,
  `credit_limit` decimal(12,2) DEFAULT NULL,
  `last4` varchar(8) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `daily_platforms`
--

CREATE TABLE `daily_platforms` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `daily_records`
--

CREATE TABLE `daily_records` (
  `id` int NOT NULL,
  `channel_id` int NOT NULL,
  `platform_id` int NOT NULL,
  `method_id` int NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `remark` text,
  `purchase_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tag_id` int DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `daily_tags`
--

CREATE TABLE `daily_tags` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `visible` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `drink_brands`
--

CREATE TABLE `drink_brands` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 表的结构 `drink_records`
--

CREATE TABLE `drink_records` (
  `id` int NOT NULL,
  `brand_id` int NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `purchase_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 表的结构 `email_settings`
--

CREATE TABLE `email_settings` (
  `id` int NOT NULL,
  `smtp_host` varchar(255) NOT NULL,
  `smtp_port` int NOT NULL DEFAULT '465',
  `smtp_user` varchar(255) NOT NULL,
  `smtp_password` varchar(255) NOT NULL,
  `smtp_secure` enum('ssl','tls') DEFAULT 'ssl',
  `from_name` varchar(255) DEFAULT NULL,
  `from_email` varchar(255) NOT NULL,
  `to_email` varchar(255) NOT NULL,
  `attachment_password` varchar(255) DEFAULT NULL COMMENT '附件压缩密码'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `ip_cache`
--

CREATE TABLE `ip_cache` (
  `ip` varchar(45) NOT NULL,
  `meituan` text,
  `ipsb` text,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `monthly_budgets`
--

CREATE TABLE `monthly_budgets` (
  `id` int NOT NULL,
  `yyyymm` char(7) NOT NULL,
  `category` varchar(20) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT '0.00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 表的结构 `takeout_channels`
--

CREATE TABLE `takeout_channels` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `takeout_records`
--

CREATE TABLE `takeout_records` (
  `id` int NOT NULL,
  `shop_id` int NOT NULL,
  `channel_id` int NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `purchase_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `takeout_shops`
--

CREATE TABLE `takeout_shops` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `trusted_devices`
--

CREATE TABLE `trusted_devices` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `device_token` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `remark` varchar(100) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 表的结构 `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `remember_token` varchar(64) DEFAULT NULL,
  `ga_secret` varchar(32) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `user_tokens`
--

CREATE TABLE `user_tokens` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `user_agent` text,
  `ip_address` varchar(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;

-- --------------------------------------------------------

--
-- 表的结构 `visitor_log`
--

CREATE TABLE `visitor_log` (
  `id` int NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text,
  `visit_time` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- 转储表的索引
--

--
-- 表的索引 `app_tokens`
--
ALTER TABLE `app_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`);

--
-- 表的索引 `budgets`
--
ALTER TABLE `budgets`
  ADD PRIMARY KEY (`id`);

--
-- 表的索引 `daily_channels`
--
ALTER TABLE `daily_channels`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- 表的索引 `daily_methods`
--
ALTER TABLE `daily_methods`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD KEY `idx_daily_methods_is_cc` (`is_credit_card`,`billing_day`);

--
-- 表的索引 `daily_platforms`
--
ALTER TABLE `daily_platforms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- 表的索引 `daily_records`
--
ALTER TABLE `daily_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `channel_id` (`channel_id`),
  ADD KEY `platform_id` (`platform_id`),
  ADD KEY `method_id` (`method_id`);

--
-- 表的索引 `daily_tags`
--
ALTER TABLE `daily_tags`
  ADD PRIMARY KEY (`id`);

--
-- 表的索引 `drink_brands`
--
ALTER TABLE `drink_brands`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- 表的索引 `drink_records`
--
ALTER TABLE `drink_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `brand_id` (`brand_id`);

--
-- 表的索引 `email_settings`
--
ALTER TABLE `email_settings`
  ADD PRIMARY KEY (`id`);

--
-- 表的索引 `ip_cache`
--
ALTER TABLE `ip_cache`
  ADD PRIMARY KEY (`ip`);

--
-- 表的索引 `monthly_budgets`
--
ALTER TABLE `monthly_budgets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_ym_cat` (`yyyymm`,`category`);

--
-- 表的索引 `takeout_channels`
--
ALTER TABLE `takeout_channels`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- 表的索引 `takeout_records`
--
ALTER TABLE `takeout_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `shop_id` (`shop_id`),
  ADD KEY `channel_id` (`channel_id`);

--
-- 表的索引 `takeout_shops`
--
ALTER TABLE `takeout_shops`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);



--
-- 表的索引 `trusted_devices`
--
ALTER TABLE `trusted_devices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `device_token` (`device_token`),
  ADD KEY `user_id` (`user_id`);

--
-- 表的索引 `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- 表的索引 `user_tokens`
--
ALTER TABLE `user_tokens`
  ADD PRIMARY KEY (`id`);

--
-- 表的索引 `visitor_log`
--
ALTER TABLE `visitor_log`
  ADD PRIMARY KEY (`id`);

--
-- 在导出的表使用AUTO_INCREMENT
--

--
-- 使用表AUTO_INCREMENT `app_tokens`
--
ALTER TABLE `app_tokens`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `daily_channels`
--
ALTER TABLE `daily_channels`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `daily_methods`
--
ALTER TABLE `daily_methods`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `daily_platforms`
--
ALTER TABLE `daily_platforms`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `daily_records`
--
ALTER TABLE `daily_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `daily_tags`
--
ALTER TABLE `daily_tags`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `drink_brands`
--
ALTER TABLE `drink_brands`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `drink_records`
--
ALTER TABLE `drink_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `monthly_budgets`
--
ALTER TABLE `monthly_budgets`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `takeout_channels`
--
ALTER TABLE `takeout_channels`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `takeout_records`
--
ALTER TABLE `takeout_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `takeout_shops`
--
ALTER TABLE `takeout_shops`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;



--
-- 使用表AUTO_INCREMENT `trusted_devices`
--
ALTER TABLE `trusted_devices`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `user_tokens`
--
ALTER TABLE `user_tokens`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 使用表AUTO_INCREMENT `visitor_log`
--
ALTER TABLE `visitor_log`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- 限制导出的表
--

--
-- 限制表 `drink_records`
--
ALTER TABLE `drink_records`
  ADD CONSTRAINT `drink_records_ibfk_1` FOREIGN KEY (`brand_id`) REFERENCES `drink_brands` (`id`) ON DELETE CASCADE;

--
-- 限制表 `trusted_devices`
--
ALTER TABLE `trusted_devices`
  ADD CONSTRAINT `trusted_devices_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

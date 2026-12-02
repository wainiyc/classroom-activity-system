-- ============================================================
-- 课堂活动系统 v2.0 · 建表脚本（可选）
-- ------------------------------------------------------------
-- 正常情况下无需手工执行：访问 init.html 填写数据库信息后，
-- 程序会自动建库建表。本文件用于以下两种场景：
--   1) 学校 MySQL 账号没有 CREATE DATABASE / CREATE TABLE 权限，
--      由管理员在 phpMyAdmin 里先手工建好；
--   2) 需要核对表结构时查阅。
--
-- 表结构以 api/schema.php 为准，两者保持一致。
-- 全部使用 IF NOT EXISTS，重复执行不会清空已有数据。
-- ============================================================

-- 若需手工建库，请先在宝塔面板「数据库」中创建，或执行（替换库名）：
-- CREATE DATABASE IF NOT EXISTS `classroom` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE `classroom`;

CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `grade` VARCHAR(20) NOT NULL COMMENT '年级',
  `class_no` TINYINT UNSIGNED NOT NULL COMMENT '班级',
  `name` VARCHAR(60) NOT NULL COMMENT '姓名',
  `birth` VARCHAR(8) NOT NULL DEFAULT '' COMMENT '同名时补的4位生日',
  `uniq_key` VARCHAR(191) NOT NULL COMMENT '年级|班级|姓名|生日',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_student` (`uniq_key`),
  KEY `idx_grade_class` (`grade`,`class_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='学生档案';

CREATE TABLE IF NOT EXISTS `submissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `activity` VARCHAR(40) NOT NULL DEFAULT 'lesson1',
  `student_id` INT UNSIGNED NOT NULL COMMENT '关联 students.id',
  `elapsed_ms` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '提交界面用时',
  `quiz_json` TEXT NULL COMMENT '本轮知识点检测统计；重测时为 NULL',
  `ip` VARCHAR(64) NOT NULL DEFAULT '',
  `submitted_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_activity_student` (`activity`,`student_id`),
  KEY `idx_submitted` (`submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每次提交一条，只增不改';

CREATE TABLE IF NOT EXISTS `settings` (
  `k` VARCHAR(64) NOT NULL,
  `v` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='系统配置';

INSERT INTO `settings` (`k`,`v`,`updated_at`) VALUES
  ('app_name',       '课堂活动系统', NOW()),
  ('schema_version', '2.0.0',       NOW()),
  ('init_time',      DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'), NOW())
ON DUPLICATE KEY UPDATE `v` = VALUES(`v`), `updated_at` = NOW();

-- 教师看板默认口令 admin123（登录后请在看板右上角修改）
INSERT IGNORE INTO `settings` (`k`,`v`,`updated_at`) VALUES
  ('teacher_password', 'a5f39ea90c222b6aa1e92f28935ebf34514d7018c91601f6ecbf046fba396aec', NOW());

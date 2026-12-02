<?php
/**
 * 建表语句（唯一真实来源）
 * sql/schema.sql 是同一份内容的可读副本，供 phpMyAdmin 手工导入时使用。
 * 全部使用 CREATE TABLE IF NOT EXISTS —— 重复初始化不会清空已有数据。
 */
if (defined('CLASSROOM_SCHEMA')) { return; }
define('CLASSROOM_SCHEMA', true);

function app_schema_sql() {
    $engine = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return array(
        'students' =>
            "CREATE TABLE IF NOT EXISTS `students` (\n"
          . "  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,\n"
          . "  `grade` VARCHAR(20) NOT NULL COMMENT '年级',\n"
          . "  `class_no` TINYINT UNSIGNED NOT NULL COMMENT '班级',\n"
          . "  `name` VARCHAR(60) NOT NULL COMMENT '姓名',\n"
          . "  `birth` VARCHAR(8) NOT NULL DEFAULT '' COMMENT '同名时补的4位生日',\n"
          . "  `uniq_key` VARCHAR(191) NOT NULL COMMENT '年级|班级|姓名|生日',\n"
          . "  `created_at` DATETIME NOT NULL,\n"
          . "  PRIMARY KEY (`id`),\n"
          . "  UNIQUE KEY `uk_student` (`uniq_key`),\n"
          . "  KEY `idx_grade_class` (`grade`,`class_no`)\n"
          . ")" . $engine . " COMMENT='学生档案'",

        'submissions' =>
            "CREATE TABLE IF NOT EXISTS `submissions` (\n"
          . "  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n"
          . "  `activity` VARCHAR(40) NOT NULL DEFAULT 'lesson1',\n"
          . "  `student_id` INT UNSIGNED NOT NULL COMMENT '关联 students.id',\n"
          . "  `elapsed_ms` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '提交界面用时',\n"
          . "  `quiz_json` TEXT NULL COMMENT '本轮知识点检测统计；重测时为 NULL',\n"
          . "  `ip` VARCHAR(64) NOT NULL DEFAULT '',\n"
          . "  `submitted_at` DATETIME NOT NULL,\n"
          . "  PRIMARY KEY (`id`),\n"
          . "  KEY `idx_activity_student` (`activity`,`student_id`),\n"
          . "  KEY `idx_submitted` (`submitted_at`)\n"
          . ")" . $engine . " COMMENT='每次提交一条，只增不改'",

        'settings' =>
            "CREATE TABLE IF NOT EXISTS `settings` (\n"
          . "  `k` VARCHAR(64) NOT NULL,\n"
          . "  `v` TEXT NOT NULL,\n"
          . "  `updated_at` DATETIME NOT NULL,\n"
          . "  PRIMARY KEY (`k`)\n"
          . ")" . $engine . " COMMENT='系统配置'"
    );
}

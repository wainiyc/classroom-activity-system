<?php
/** 数据库连接状态：每个页面加载时先调它，连接不成功就不放行操作 */
require __DIR__ . '/config.php';
$s = db_status();
json_out(true, $s['msg'], $s);

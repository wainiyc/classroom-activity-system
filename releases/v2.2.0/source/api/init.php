<?php
/**
 * 系统初始化接口
 * ------------------------------------------------------------
 * GET  ?action=status          查询是否已初始化 / 连接是否正常
 * POST ?action=test   (JSON)   只测试连接，不写任何文件
 * POST ?action=run    (JSON)   建库 → 建表 → 写初始配置 → 生成 config/db.php
 *
 * 约定：只有 config/db.php 不存在时才允许 run，避免误操作覆盖现有配置。
 *       需要重新初始化时，删除 config/db.php 后重新访问 init.html。
 */
require __DIR__ . '/config.php';
require __DIR__ . '/schema.php';

$action = isset($_GET['action']) ? trim($_GET['action']) : '';
$logs   = array();

function log_line(&$logs, $text, $kind) {
    $logs[] = array('text' => $text, 'kind' => $kind);
}
function fail_with_logs($msg, $logs) {
    json_out(false, $msg, array('logs' => $logs));
}

/** 读取并校验前端提交的连接信息（不回显密码） */
function read_cfg_input(&$err) {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw, true);
    if (!is_array($d)) { $err = '请求数据格式不对'; return null; }
    $cfg = array(
        'host'     => isset($d['host'])     ? trim((string)$d['host'])         : '',
        'port'     => isset($d['port'])     ? (int)$d['port']                  : 3306,
        'name'     => isset($d['name'])     ? trim((string)$d['name'])         : '',
        'charset'  => isset($d['charset'])  ? trim((string)$d['charset'])      : 'utf8mb4',
        'user'     => isset($d['user'])     ? trim((string)$d['user'])         : '',
        'password' => isset($d['password']) ? (string)$d['password']           : ''
    );
    if ($cfg['host'] === '' || strlen($cfg['host']) > 255 || !preg_match('/^[A-Za-z0-9._\-\/:]+$/', $cfg['host'])) {
        $err = '主机地址不合法'; return null;
    }
    if ($cfg['port'] < 1 || $cfg['port'] > 65535) { $err = '端口需为 1～65535 的数字'; return null; }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $cfg['name']) || strlen($cfg['name']) > 64) {
        $err = '数据库名只能包含字母、数字与下划线，且不超过 64 个字符'; return null;
    }
    if ($cfg['charset'] !== 'utf8mb4' && $cfg['charset'] !== 'utf8') {
        $err = '不支持的字符集'; return null;
    }
    if ($cfg['user'] === '' || strlen($cfg['user']) > 64) { $err = '请填写 MySQL 用户名'; return null; }
    $err = '';
    return $cfg;
}

/* ---------------- 状态查询 ---------------- */
if ($action === 'status') {
    $s = db_status();
    json_out(true, $s['msg'], array(
        'initialized' => $s['initialized'],
        'connected'   => $s['connected'],
        'db'          => $s['db'],
        'version'     => $s['version'],
        'tables'      => $s['tables'],
        'init_time'   => $s['init_time'],
        'serverTime'  => $s['serverTime']
    ));
}

/* ---------------- 仅测试连接 ---------------- */
if ($action === 'test') {
    $err = '';
    $cfg = read_cfg_input($err);
    if (!$cfg) { json_out(false, $err); }
    $m = db_link($cfg, '', $err);     // 不选库：此时数据库可能还没创建
    if (!$m) { json_out(false, $err); }
    $v = '';
    $q = @$m->query('SELECT VERSION() AS v');
    if ($q && ($row = $q->fetch_assoc())) { $v = $row['v']; }
    if ($q) { $q->free(); }
    @$m->close();
    json_out(true, '连接测试成功', array('version' => $v));
}

/* ---------------- 执行初始化 ---------------- */
if ($action === 'run') {
    if (cfg_exists()) {
        json_out(false, '系统已完成初始化。如需重新初始化，请先删除服务器上的 config/db.php 文件。');
    }
    $err = '';
    $cfg = read_cfg_input($err);
    if (!$cfg) { json_out(false, $err); }

    log_line($logs, '开始连接 MySQL 服务器 ' . $cfg['host'] . ':' . $cfg['port'] . ' …', 'info');
    $m = db_link($cfg, '', $err);
    if (!$m) { fail_with_logs($err, $logs); }
    log_line($logs, '连接成功，MySQL 版本 ' . $m->server_info, 'ok');

    // ① 建库（无 CREATE 权限但库已存在时，允许直接使用现有库）
    $collation = ($cfg['charset'] === 'utf8') ? 'utf8_unicode_ci' : 'utf8mb4_unicode_ci';
    $sql = 'CREATE DATABASE IF NOT EXISTS `' . $cfg['name'] . '`'
         . ' DEFAULT CHARACTER SET ' . $cfg['charset'] . ' COLLATE ' . $collation;
    if (@$m->query($sql)) {
        log_line($logs, '数据库 ' . $cfg['name'] . ' 已就绪（' . $cfg['charset'] . '）', 'ok');
    } else {
        if (!@$m->select_db($cfg['name'])) {
            $e = $m->error; @$m->close();
            fail_with_logs('无法创建数据库且该库不存在：' . $e . '（请先在宝塔面板中手动创建数据库，或给账号 CREATE 权限）', $logs);
        }
        log_line($logs, '账号无建库权限，但数据库 ' . $cfg['name'] . ' 已存在，直接使用', 'warn');
    }
    if (!@$m->select_db($cfg['name'])) {
        $e = $m->error; @$m->close();
        fail_with_logs('无法切换到数据库 ' . $cfg['name'] . '：' . $e, $logs);
    }

    // ② 建表（IF NOT EXISTS，已有表与数据不会被覆盖 / 清空）
    $schema = app_schema_sql();
    foreach ($schema as $table => $ddl) {
        if (!@$m->query($ddl)) {
            $e = $m->error; @$m->close();
            fail_with_logs('创建数据表 ' . $table . ' 失败：' . $e, $logs);
        }
        log_line($logs, '数据表 ' . $table . ' 已就绪', 'ok');
    }

    // ③ 写入系统配置
    $now = date('Y-m-d H:i:s');
    $initRows = array(
        'app_name'         => '课堂活动系统',
        'schema_version'   => SCHEMA_VERSION,
        'init_time'        => $now,
        'teacher_password' => hash('sha256', 'classroom_v2_salt_' . 'admin123')
    );
    foreach ($initRows as $k => $v) {
        // 教师口令只在首次初始化写入，重新初始化不覆盖老师后来改过的口令
        $tail = ($k === 'teacher_password')
            ? 'ON DUPLICATE KEY UPDATE `k`=`k`'
            : 'ON DUPLICATE KEY UPDATE `v`=VALUES(`v`), `updated_at`=VALUES(`updated_at`)';
        $stmt = @$m->prepare('INSERT INTO `settings` (`k`,`v`,`updated_at`) VALUES (?,?,?) ' . $tail);
        if (!$stmt) {
            $e = $m->error; @$m->close();
            fail_with_logs('写入系统配置失败：' . $e, $logs);
        }
        $stmt->bind_param('sss', $k, $v, $now);
        $stmt->execute();
        $stmt->close();
    }
    log_line($logs, '系统配置已写入（版本号 ' . SCHEMA_VERSION . '）', 'ok');

    // ④ 校验表结构完整性
    foreach (app_tables() as $t) {
        $q = @$m->query("SHOW TABLES LIKE '" . $m->real_escape_string($t) . "'");
        if (!$q || $q->num_rows < 1) {
            if ($q) { $q->free(); }
            @$m->close();
            fail_with_logs('校验失败：数据表 ' . $t . ' 不存在', $logs);
        }
        $q->free();
    }
    @$m->close();
    log_line($logs, '数据表完整性校验通过', 'ok');

    // ⑤ 全部成功后才落配置文件，失败时可以直接重试
    $werr = cfg_save($cfg);
    if ($werr !== '') { fail_with_logs($werr, $logs); }
    log_line($logs, '数据库配置已保存到 config/db.php（权限 600，密码不会返回给页面）', 'ok');

    json_out(true, '初始化完成', array(
        'logs'   => $logs,
        'tables' => array_keys($schema),
        'db'     => array('host' => $cfg['host'], 'port' => $cfg['port'], 'name' => $cfg['name']),
        'init_time' => $now
    ));
}

json_out(false, '未知的初始化操作');

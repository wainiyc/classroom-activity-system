<?php
/**
 * 课堂活动系统 v2.0 —— 公共引导库
 * ------------------------------------------------------------
 * 职责：读取数据库配置、建立 mysqli 连接、探测数据库状态、统一 JSON 输出。
 * 被 receive.php / api/status.php / api/init.php 共同 require。
 * 本文件只定义函数与常量，直接访问不会输出任何内容。
 */
if (defined('CLASSROOM_BOOT')) { return; }
define('CLASSROOM_BOOT', true);

date_default_timezone_set('Asia/Shanghai');
if (function_exists('mb_internal_encoding')) { @mb_internal_encoding('UTF-8'); }

define('APP_ROOT', dirname(__DIR__));              // 网站目录（receive.php 所在层）
define('CONFIG_DIR', APP_ROOT . '/config');
define('CONFIG_FILE', CONFIG_DIR . '/db.php');     // 由初始化程序生成
define('SCHEMA_VERSION', '2.0.0');

/** 本项目用到的三张表，初始化 / 状态检查共用 */
function app_tables() {
    return array('students', 'submissions', 'settings');
}

/** 统一 JSON 输出并结束请求 */
function json_out($ok, $msg, $extra) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $data = array_merge(
        array('ok' => (bool)$ok, 'msg' => (string)$msg),
        is_array($extra) ? $extra : array()
    );
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($json === false) { $json = '{"ok":false,"msg":"服务器返回数据编码失败"}'; }
    echo $json;
    exit;
}

/** 是否已生成过数据库配置 */
function cfg_exists() {
    return is_file(CONFIG_FILE);
}

/** 读取配置，缺失或格式不对返回 null（绝不把密码回传给页面） */
function cfg_load() {
    if (!cfg_exists()) { return null; }
    $c = @include CONFIG_FILE;
    if (!is_array($c)) { return null; }
    $need = array('host', 'port', 'name', 'charset', 'user', 'password');
    foreach ($need as $k) { if (!array_key_exists($k, $c)) { return null; } }
    $c['port'] = (int)$c['port'];
    if ($c['port'] < 1) { $c['port'] = 3306; }
    if ($c['charset'] !== 'utf8' && $c['charset'] !== 'utf8mb4') { $c['charset'] = 'utf8mb4'; }
    return $c;
}

/** 把配置写成 PHP 文件（访问时只会被执行，不会把内容吐给浏览器） */
function cfg_save($cfg) {
    if (!is_dir(CONFIG_DIR)) {
        if (!@mkdir(CONFIG_DIR, 0775, true) && !is_dir(CONFIG_DIR)) {
            return '无法创建 config 目录，请检查网站目录写入权限';
        }
    }
    $body = "<?php\n"
          . "/* 本文件由 init.php 自动生成，请勿手工编辑。\n"
          . "   删除本文件后重新访问 init.html 可再次初始化。 */\n"
          . "return " . var_export(array(
                'host'     => (string)$cfg['host'],
                'port'     => (int)$cfg['port'],
                'name'     => (string)$cfg['name'],
                'charset'  => (string)$cfg['charset'],
                'user'     => (string)$cfg['user'],
                'password' => (string)$cfg['password'],
            ), true) . ";\n";
    if (@file_put_contents(CONFIG_FILE, $body, LOCK_EX) === false) {
        return '配置文件写入失败，请检查 config 目录权限';
    }
    @chmod(CONFIG_FILE, 0600);
    return '';
}

/**
 * 建立 mysqli 连接。$dbName 为空时只连服务器（测试连接 / 建库阶段用）。
 * 失败返回 null，错误文字写入 $err。
 */
function db_link($cfg, $dbName, &$err) {
    $err = '';
    if (!extension_loaded('mysqli')) {
        $err = 'PHP 未启用 mysqli 扩展，请在宝塔「软件商店 → PHP → 安装扩展」中开启';
        return null;
    }
    // PHP 8.1 起 mysqli 默认抛异常，这里关掉以便统一用返回值判断
    if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }
    $m = @new mysqli();
    if (!$m) { $err = '无法初始化 mysqli'; return null; }
    @$m->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $ok = @$m->real_connect(
        $cfg['host'], $cfg['user'], $cfg['password'],
        $dbName, (int)$cfg['port']
    );
    if (!$ok) {
        $err = 'MySQL 连接失败：' . (isset($m->connect_error) ? $m->connect_error : '未知原因')
             . '（' . $cfg['user'] . '@' . $cfg['host'] . ':' . $cfg['port'] . '）';
        @$m->close();
        return null;
    }
    if (!@$m->set_charset($cfg['charset'])) {
        $err = '字符集设置失败：' . $m->error;
        @$m->close();
        return null;
    }
    return $m;
}

/** 用已保存的配置连接业务库；失败直接输出 JSON 并结束 */
function app_db() {
    $cfg = cfg_load();
    if (!$cfg) {
        json_out(false, '系统尚未初始化，请先打开 init.html 完成数据库配置', array(
            'initialized' => false, 'connected' => false
        ));
    }
    $err = '';
    $m = db_link($cfg, $cfg['name'], $err);
    if (!$m) {
        json_out(false, $err, array('initialized' => true, 'connected' => false));
    }
    return $m;
}

/**
 * 探测完整状态，供每个页面顶部的连接状态条使用。
 * 返回字段：initialized / connected / db(不含密码) / version / tables / init_time / msg
 */
function db_status() {
    $r = array(
        'initialized' => cfg_exists(),
        'connected'   => false,
        'db'          => null,
        'version'     => '',
        'tables'      => array(),
        'init_time'   => '',
        'msg'         => '',
        'serverTime'  => date('Y-m-d H:i:s')
    );
    foreach (app_tables() as $t) { $r['tables'][$t] = false; }
    if (!$r['initialized']) {
        $r['msg'] = '系统尚未初始化，请先打开 init.html 完成数据库配置';
        return $r;
    }
    $cfg = cfg_load();
    if (!$cfg) {
        $r['msg'] = '数据库配置文件无法读取，请删除 config/db.php 后重新初始化';
        return $r;
    }
    $r['db'] = array(
        'host' => $cfg['host'], 'port' => $cfg['port'],
        'name' => $cfg['name'], 'charset' => $cfg['charset']
    );
    $err = '';
    $m = db_link($cfg, $cfg['name'], $err);
    if (!$m) { $r['msg'] = $err; return $r; }

    $res = @$m->query('SELECT VERSION() AS v');
    if ($res && ($row = $res->fetch_assoc())) { $r['version'] = $row['v']; }
    if ($res) { $res->free(); }

    $allOk = true;
    foreach (app_tables() as $t) {
        $q = @$m->query("SHOW TABLES LIKE '" . $m->real_escape_string($t) . "'");
        $yes = ($q && $q->num_rows > 0);
        $r['tables'][$t] = $yes;
        if ($q) { $q->free(); }
        if (!$yes) { $allOk = false; }
    }
    if (!$allOk) {
        $r['msg'] = '数据表不齐全，请删除 config/db.php 后重新访问 init.html 初始化';
        @$m->close();
        return $r;
    }

    $q = @$m->query("SELECT `k`, `v` FROM `settings` WHERE `k` IN ('init_time','schema_version')");
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            if ($row['k'] === 'init_time') { $r['init_time'] = $row['v']; }
        }
        $q->free();
    }
    @$m->close();

    $r['connected'] = true;
    $r['msg'] = '数据库连接正常';
    return $r;
}

<?php
/**
 * 教师看板登录接口（仅教师端使用，学生端不调用、不受影响）
 * ------------------------------------------------------------
 * GET  ?action=status      查询登录状态
 * POST ?action=login       JSON {"password":"..."}
 * POST ?action=logout      退出登录
 * POST ?action=password    JSON {"old":"...","new":"..."} 修改口令（需已登录）
 *
 * 口令存 MySQL settings 表的 teacher_password 键（sha256+salt）。
 * 初始化页会写入默认口令 admin123；若手工导入 schema.sql 没写这一项，
 * 则回退到同一个默认口令，保证看板始终能登录。
 */
require __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) { @session_start(); }

$defaultHash = hash('sha256', 'classroom_v2_salt_' . 'admin123');

function pw_hash($pw) {
    return hash('sha256', 'classroom_v2_salt_' . (string)$pw);
}
function body_json() {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw, true);
    return is_array($d) ? $d : array();
}
function stored_hash($m, $fallback) {
    $q = @$m->query("SELECT `v` FROM `settings` WHERE `k`='teacher_password' LIMIT 1");
    if ($q) {
        $row = $q->fetch_assoc();
        $q->free();
        if ($row && isset($row['v']) && $row['v'] !== '') { return $row['v']; }
    }
    return $fallback;
}

$action = isset($_GET['action']) ? trim($_GET['action']) : '';

/* 状态查询不需要连库，避免数据库故障时连登录框都出不来 */
if ($action === 'status') {
    json_out(true, 'ok', array('logged' => !empty($_SESSION['teacher'])));
}

$m = app_db();

if ($action === 'logout') {
    unset($_SESSION['teacher']);
    json_out(true, '已退出登录', array('logged' => false));
}

if ($action === 'login') {
    $d = body_json();
    $pw = isset($d['password']) ? (string)$d['password'] : '';
    if ($pw === '') { json_out(false, '请输入口令'); }
    if (pw_hash($pw) !== stored_hash($m, $defaultHash)) {
        json_out(false, '口令不对，请重试');
    }
    $_SESSION['teacher'] = true;
    @$m->close();
    json_out(true, '登录成功', array('logged' => true));
}

if ($action === 'password') {
    if (empty($_SESSION['teacher'])) { json_out(false, '请先登录'); }
    $d = body_json();
    $old = isset($d['old']) ? (string)$d['old'] : '';
    $new = isset($d['new']) ? (string)$d['new'] : '';
    if (pw_hash($old) !== stored_hash($m, $defaultHash)) { json_out(false, '原口令不对'); }
    if (strlen($new) < 4 || strlen($new) > 64) { json_out(false, '新口令需为 4～64 位'); }
    $h = pw_hash($new);
    $now = date('Y-m-d H:i:s');
    $stmt = $m->prepare('INSERT INTO `settings` (`k`,`v`,`updated_at`) VALUES (\'teacher_password\',?,?) '
                      . 'ON DUPLICATE KEY UPDATE `v`=VALUES(`v`), `updated_at`=VALUES(`updated_at`)');
    if (!$stmt) { json_out(false, '保存失败：' . $m->error); }
    $stmt->bind_param('ss', $h, $now);
    $ok = $stmt->execute();
    $stmt->close();
    @$m->close();
    if (!$ok) { json_out(false, '保存失败，请检查数据库权限'); }
    json_out(true, '口令已修改');
}

json_out(false, '未知的登录操作');

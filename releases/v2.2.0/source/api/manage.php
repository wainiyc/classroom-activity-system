<?php
/**
 * 教师看板 · 学生管理（删除学生）
 * ------------------------------------------------------------
 * POST ?action=delete   JSON {"id":"S0001"}
 *
 * 需已登录教师看板（PHP 会话）。只接受 S+数字 的显示学号，内部换算成
 * students.id；在一个事务里删除该生的全部提交记录与档案，失败回滚。
 * 删除不可恢复，前端必须做二次确认。
 */
require __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) { @session_start(); }

$action = isset($_GET['action']) ? trim($_GET['action']) : '';
if ($action !== 'delete') { json_out(false, '未知的学生管理操作'); }
if (empty($_SESSION['teacher'])) { json_out(false, '请先登录教师看板'); }

$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) { json_out(false, '数据格式不对'); }
$no = isset($d['id']) ? trim((string)$d['id']) : '';
if (!preg_match('/^S(\d{1,10})$/', $no, $matches)) { json_out(false, '学号格式不对'); }
$sid = (int)$matches[1];
if ($sid < 1) { json_out(false, '学号格式不对'); }

$db = app_db();

// ① 确认学生存在，回显姓名供前端核对
$stmt = $db->prepare('SELECT `grade`,`class_no`,`name`,`birth` FROM `students` WHERE `id` = ? LIMIT 1');
if (!$stmt) { json_out(false, '查询失败：' . $db->error); }
$stmt->bind_param('i', $sid);
$stmt->execute();
$stmt->bind_result($grade, $classNo, $name, $birth);
if (!$stmt->fetch()) {
    $stmt->close();
    json_out(false, '找不到这个学生，可能已被删除，请刷新看板');
}
$stmt->close();

// ② 统计将被一并删除的提交记录数
$cnt = 0;
$stmt = $db->prepare('SELECT COUNT(*) FROM `submissions` WHERE `student_id` = ?');
if ($stmt) {
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    $stmt->bind_result($cnt);
    $stmt->fetch();
    $stmt->close();
}

if (!@$db->query('START TRANSACTION')) { json_out(false, '服务器忙，请再试一次'); }

// ③ 删除提交记录（含检测数据与逐题统计）
$stmt = $db->prepare('DELETE FROM `submissions` WHERE `student_id` = ?');
if (!$stmt) { @$db->query('ROLLBACK'); json_out(false, '删除失败：' . $db->error); }
$stmt->bind_param('i', $sid);
if (!$stmt->execute()) {
    $e = $stmt->error; $stmt->close(); @$db->query('ROLLBACK');
    json_out(false, '删除提交记录失败：' . $e);
}
$stmt->close();

// ④ 删除学生档案
$stmt = $db->prepare('DELETE FROM `students` WHERE `id` = ?');
if (!$stmt) { @$db->query('ROLLBACK'); json_out(false, '删除失败：' . $db->error); }
$stmt->bind_param('i', $sid);
if (!$stmt->execute()) {
    $e = $stmt->error; $stmt->close(); @$db->query('ROLLBACK');
    json_out(false, '删除学生档案失败：' . $e);
}
$affected = $stmt->affected_rows;
$stmt->close();

if (!@$db->query('COMMIT')) { json_out(false, '删除未完成，请再试一次'); }
@$db->close();

json_out(true, '已删除', array(
    'studentId'          => $no,
    'name'               => $name,
    'grade'              => $grade,
    'cls'                => $classNo,
    'birth'              => $birth,
    'deletedSubmissions' => (int)$cnt,
    'deletedStudent'     => $affected
));

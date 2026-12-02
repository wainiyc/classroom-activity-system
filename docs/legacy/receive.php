<?php
date_default_timezone_set('Asia/Shanghai');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$DIR = __DIR__ . '/data';
if (!is_dir($DIR)) { @mkdir($DIR, 0775, true); }
$STU = $DIR . '/students.txt';
$LOG = $DIR . '/data.txt';

function out($ok, $msg, $extra = array()) {
    echo json_encode(array_merge(array('ok' => $ok, 'msg' => $msg), $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

// 共享锁读取，避免读到写了一半的行
function readLines($file) {
    $rows = array();
    if (!file_exists($file)) return $rows;
    $fp = @fopen($file, 'r');
    if (!$fp) return $rows;
    if (flock($fp, LOCK_SH)) {
        while (($line = fgets($fp)) !== false) {
            $line = trim($line);
            if ($line === '') continue;
            $r = json_decode($line, true);
            if (is_array($r)) $rows[] = $r;
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $rows;
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

/* ---------- GET: 姓名校验 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'check') {
    $grade = isset($_GET['grade']) ? trim($_GET['grade']) : '';
    $cls   = isset($_GET['cls']) ? trim($_GET['cls']) : '';
    $name  = isset($_GET['name']) ? trim($_GET['name']) : '';
    $birth = isset($_GET['birth']) ? trim($_GET['birth']) : '';
    $key = $grade . '|' . $cls . '|' . $name . '|' . $birth;
    $exists = false;
    foreach (readLines($STU) as $r) {
        if (isset($r['key']) && $r['key'] === $key) { $exists = true; break; }
    }
    out(true, 'ok', array('exists' => $exists));
}

/* ---------- GET: 看板 / 排行榜数据 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'board') {
    $activity = isset($_GET['activity']) && trim($_GET['activity']) !== '' ? trim($_GET['activity']) : 'lesson1';
    $map = array();
    foreach (readLines($STU) as $s) {
        if (!isset($s['id'])) continue;
        $map[$s['id']] = array(
            'id' => $s['id'], 'grade' => $s['grade'], 'cls' => $s['cls'],
            'name' => $s['name'], 'birth' => $s['birth'],
            'bestMs' => null, 'attempts' => 0, 'lastAt' => '', 'records' => array()
        );
    }
    $quizLast = array();
    foreach (readLines($LOG) as $r) {
        if (!isset($r['studentId'], $r['submittedAt'])) continue;
        if (isset($r['activity']) && $r['activity'] !== $activity) continue;
        $id = $r['studentId'];
        if (!isset($map[$id])) continue;
        $ms = isset($r['elapsedMs']) ? (int)$r['elapsedMs'] : 0;
        $map[$id]['attempts']++;
        $map[$id]['records'][] = array('at' => $r['submittedAt'], 'ms' => $ms);
        if ($map[$id]['bestMs'] === null || $ms < $map[$id]['bestMs']) $map[$id]['bestMs'] = $ms;
        $map[$id]['lastAt'] = $r['submittedAt'];
        // 只保留该生最后一次「真正做过检测」的记录：空数组说明这次只是重新提交成绩，
        // 不能覆盖已有的检测统计，否则会重复累加或把统计清零
        if (isset($r['quiz']) && is_array($r['quiz']) && count($r['quiz']) > 0) {
            $quizLast[$id] = $r['quiz'];
        }
    }
    $list = array();
    foreach ($map as $m) { if ($m['attempts'] > 0) $list[] = $m; }

    // 知识点掌握度：按学生汇总（每生只算一次）
    $kpMap = array();
    foreach ($quizLast as $sid => $arr) {
        foreach ($arr as $q) {
            if (!is_array($q) || !isset($q['kp'])) continue;
            $k = (int)$q['kp'];
            if (!isset($kpMap[$k])) {
                $kpMap[$k] = array('kp' => $k, 'title' => '', 'students' => 0,
                                   'roundsSum' => 0, 'firstPass' => 0, 'wrongSum' => 0);
            }
            $rounds = isset($q['rounds']) ? max(0, (int)$q['rounds']) : 0;
            $kpMap[$k]['students']++;
            $kpMap[$k]['roundsSum'] += $rounds;
            if ($rounds <= 1) $kpMap[$k]['firstPass']++;
            $kpMap[$k]['wrongSum'] += isset($q['wrong']) ? max(0, (int)$q['wrong']) : 0;
            if ($kpMap[$k]['title'] === '' && !empty($q['title'])) $kpMap[$k]['title'] = $q['title'];
        }
    }
    ksort($kpMap);

    out(true, 'ok', array(
        'list' => $list,
        'kp'   => array_values($kpMap),
        'serverTime' => date('Y-m-d H:i:s')
    ));
}

/* ---------- POST: 提交 ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, '请用 POST 提交，或带 action 参数查询');

$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) out(false, '数据格式不对');

$activity = isset($d['activity']) ? trim($d['activity']) : 'lesson1';
$grade    = isset($d['grade']) ? trim($d['grade']) : '';
$cls      = isset($d['cls']) ? trim($d['cls']) : '';
$name     = isset($d['name']) ? trim($d['name']) : '';
$same     = !empty($d['sameName']);
$birth    = isset($d['birth']) ? trim($d['birth']) : '';
$elapsed  = isset($d['elapsedMs']) ? (int)$d['elapsedMs'] : 0;

// 各知识点的检测情况（新版页面才带，旧记录没有也照常工作）
$quiz = array();
if (isset($d['quiz']) && is_array($d['quiz'])) {
    foreach (array_slice($d['quiz'], 0, 20) as $q) {
        if (!is_array($q)) continue;
        $t = isset($q['title']) ? trim((string)$q['title']) : '';
        if (strlen($t) > 200) { $t = function_exists('mb_substr') ? mb_substr($t, 0, 60, 'UTF-8') : ''; }
        $quiz[] = array(
            'kp'     => isset($q['kp'])     ? max(0, min(99, (int)$q['kp']))     : 0,
            'title'  => $t,
            'rounds' => isset($q['rounds']) ? max(0, min(50, (int)$q['rounds'])) : 0,
            'wrong'  => isset($q['wrong'])  ? max(0, min(99, (int)$q['wrong']))  : 0,
            'qs'     => isset($q['qs'])     ? max(0, min(99, (int)$q['qs']))     : 0
        );
    }
}

// 校验年级、班级、姓名、计时
$allow = array('四年级' => 6, '五年级' => 8);
if ($activity === '') out(false, '缺少活动标识');
if (!isset($allow[$grade])) out(false, '年级不对');
if (!ctype_digit($cls) || (int)$cls < 1 || (int)$cls > $allow[$grade]) out(false, '班级不对');
if ($name === '' || strlen($name) > 60) out(false, '名字没填或太长');
if ($same && !preg_match('/^\d{4}$/', $birth)) out(false, '请填写 4 位生日，例如 1001');
if (!$same) $birth = '';
if ($elapsed < 0 || $elapsed > 3600000) out(false, '计时数据不对，请重新进入提交界面');

// 学生表：独占锁，防止同时分配出重复 ID
$fp = @fopen($STU, 'c+');
if (!$fp) out(false, '服务器无法打开学生文件，请检查 data 目录权限');
if (!flock($fp, LOCK_EX)) { fclose($fp); out(false, '服务器忙，请再试一次'); }

$rows = array();
$maxId = 0;
while (($line = fgets($fp)) !== false) {
    $line = trim($line);
    if ($line === '') continue;
    $r = json_decode($line, true);
    if (!is_array($r)) continue;
    $rows[] = $r;
    $n = isset($r['id']) ? (int)substr($r['id'], 1) : 0;
    if ($n > $maxId) $maxId = $n;
}

// 同名规则：同一「年级+班级+姓名」下，只要有人带过生日，该姓名下所有人都必须带
$peers = array();
foreach ($rows as $r) {
    if ($r['grade'] === $grade && $r['cls'] === $cls && $r['name'] === $name) $peers[] = $r;
}
$hasBirthPeer = false;
foreach ($peers as $r) { if (!empty($r['birth'])) { $hasBirthPeer = true; break; } }

if ($hasBirthPeer && $birth === '') {
    flock($fp, LOCK_UN); fclose($fp);
    out(false, '班里有和你同名的同学，请在名字后面补上 4 位生日，例如 1001');
}
if (!$hasBirthPeer && $birth !== '' && count($peers) > 0) {
    flock($fp, LOCK_UN); fclose($fp);
    out(false, '这个姓名之前有人没带生日提交过，请告诉老师处理一下');
}

// 匹配已有学生，或分配新 ID（学生不填、不命名）
$key = $grade . '|' . $cls . '|' . $name . '|' . $birth;
$id = null;
foreach ($rows as $r) { if ($r['key'] === $key) { $id = $r['id']; break; } }

$isNew = false;
if ($id === null) {
    $isNew = true;
    $id = 'S' . str_pad($maxId + 1, 4, '0', STR_PAD_LEFT);
    $stu = array(
        'id' => $id, 'key' => $key,
        'grade' => $grade, 'cls' => $cls, 'name' => $name, 'birth' => $birth,
        'created' => date('Y-m-d H:i:s')
    );
    $stuJson = json_encode($stu, JSON_UNESCAPED_UNICODE);
    if ($stuJson === false) { flock($fp, LOCK_UN); fclose($fp); out(false, '名字里有无法识别的字符，请重新输入后再提交'); }
    fseek($fp, 0, SEEK_END);
    fwrite($fp, $stuJson . "\n");
    fflush($fp);
}
flock($fp, LOCK_UN);
fclose($fp);

// 提交记录：一行一条 JSON，追加写，全部历史都保留
$rec = array(
    'activity'    => $activity,
    'studentId'   => $id,
    'grade'       => $grade,
    'cls'         => $cls,
    'name'        => $name,
    'birth'       => $birth,
    'submittedAt' => date('Y-m-d H:i:s'),
    'elapsedMs'   => $elapsed,
    'quiz'        => $quiz,
    'ip'          => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''
);
$recJson = json_encode($rec, JSON_UNESCAPED_UNICODE);
if ($recJson === false) out(false, '名字里有无法识别的字符，请重新输入后再提交');
if (file_put_contents($LOG, $recJson . "\n", FILE_APPEND | LOCK_EX) === false) {
    out(false, '服务器写入失败，请检查 data 目录权限');
}

out(true, '提交成功', array(
    'studentId'   => $id,
    'isNew'       => $isNew,
    'submittedAt' => $rec['submittedAt'],
    'elapsedMs'   => $elapsed
));

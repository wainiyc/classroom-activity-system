<?php
/**
 * 课堂活动系统 v2.0 —— 业务接口（MySQL 版）
 * ------------------------------------------------------------
 * GET  ?action=status                       数据库连接状态
 * GET  ?action=check&grade&cls&name&birth   校验姓名是否已存在
 * GET  ?action=board&activity=lesson1       排行榜 / 教师看板 / 知识点统计
 * POST (JSON)                              提交一次成绩
 *
 * RECEIVE_V21 · RECEIVE_DEDUP
 * 与 V1.0 的请求参数、返回字段保持完全一致，前端页面无需改动接口约定。
 * 全部使用 mysqli 预处理语句；只用 bind_result，不依赖 mysqlnd 的 get_result。
 */
require __DIR__ . '/api/config.php';

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$action = isset($_GET['action']) ? trim($_GET['action']) : '';

if ($method === 'GET' && $action === 'status') {
    $s = db_status();
    json_out(true, $s['msg'], $s);
}

$m = app_db();

/** 表结构缺失时给出可读提示，而不是让 SQL 报错变成一堆英文 */
$q = @$m->query("SHOW TABLES LIKE 'students'");
if (!$q || $q->num_rows < 1) {
    json_out(false, '数据表尚未创建，请先访问 init.html 完成系统初始化', array('connected' => true));
}
$q->free();

function tx_fail($m, $msg) {
    @$m->query('ROLLBACK');
    json_out(false, $msg);
}

/* ---------------- GET: 姓名校验 ---------------- */
if ($method === 'GET' && $action === 'check') {
    $grade = isset($_GET['grade']) ? trim($_GET['grade']) : '';
    $cls   = isset($_GET['cls'])   ? trim($_GET['cls'])   : '';
    $name  = isset($_GET['name'])  ? trim($_GET['name'])  : '';
    $birth = isset($_GET['birth']) ? trim($_GET['birth']) : '';
    $key = $grade . '|' . $cls . '|' . $name . '|' . $birth;

    $stmt = $m->prepare('SELECT COUNT(*) FROM `students` WHERE `uniq_key` = ?');
    if (!$stmt) { json_out(false, '查询失败：' . $m->error); }
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $stmt->bind_result($cnt);
    $stmt->fetch();
    $stmt->close();
    json_out(true, 'ok', array('exists' => ((int)$cnt > 0)));
}

/* ---------------- GET: 排行榜 / 看板 ---------------- */
if ($method === 'GET' && $action === 'board') {
    $activity = (isset($_GET['activity']) && trim($_GET['activity']) !== '')
        ? trim($_GET['activity']) : 'lesson1';

    $list = array();
    $map  = array();

    // ① 汇总：每个学生的最好成绩 / 提交次数 / 最近提交
    $sql = "SELECT s.id, CONCAT('S', LPAD(s.id, 4, '0')) AS sid, s.grade,"
         . " CAST(s.class_no AS CHAR) AS cls, s.name, s.birth,"
         . " COUNT(b.id) AS attempts, MIN(b.elapsed_ms) AS best_ms, MAX(b.submitted_at) AS last_at"
         . " FROM `students` s"
         . " INNER JOIN `submissions` b ON b.student_id = s.id AND b.activity = ?"
         . " GROUP BY s.id, s.grade, s.class_no, s.name, s.birth";
    $stmt = $m->prepare($sql);
    if (!$stmt) { json_out(false, '排行榜查询失败：' . $m->error); }
    $stmt->bind_param('s', $activity);
    if (!$stmt->execute()) { json_out(false, '排行榜查询失败：' . $stmt->error); }
    $stmt->bind_result($pid, $sid, $grade, $cls, $name, $birth, $attempts, $bestMs, $lastAt);
    while ($stmt->fetch()) {
        $row = array(
            'id'       => $sid,                 // 显示用学号，也是前端识别「我」的键
            'grade'    => $grade,
            'cls'      => $cls,
            'name'     => $name,
            'birth'    => $birth,
            'bestMs'   => ($bestMs === null) ? null : (int)$bestMs,
            'attempts' => (int)$attempts,
            'lastAt'   => $lastAt,
            'records'  => array(),
            'quiz'     => array()      // 该生首次检测明细，供教师端按筛选重算
        );
        $list[] = $row;
        $map[(int)$pid] = count($list) - 1;
    }
    $stmt->close();

    // ② 历次提交明细（点开学生行时展示）
    $sql = "SELECT student_id, submitted_at, elapsed_ms FROM `submissions`"
         . " WHERE `activity` = ? ORDER BY `id` ASC";
    $stmt = $m->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $activity);
        $stmt->execute();
        $stmt->bind_result($rid, $rat, $rms);
        while ($stmt->fetch()) {
            if (isset($map[(int)$rid])) {
                $list[$map[(int)$rid]]['records'][] = array('at' => $rat, 'ms' => (int)$rms);
            }
        }
        $stmt->close();
    }

    // ③ 知识点 / 逐题统计口径：每个学生只采用「第一次带检测数据」的提交。
    //    再次测试产生的新数据仍写入 submissions 留档，但既不顶替也不累加。
    //    明细挂到 list[].quiz，由教师端按年级 / 班级筛选后本地重算，
    //    这样统计卡、知识点卡片、逐题数据都会随筛选实时变化。
    $sql = "SELECT t.student_id, t.quiz_json FROM `submissions` t"
         . " INNER JOIN ("
         . "   SELECT student_id, MIN(id) AS mid FROM `submissions`"
         . "   WHERE `activity` = ? AND `quiz_json` IS NOT NULL AND `quiz_json` <> '[]'"
         . "   GROUP BY student_id"
         . " ) x ON t.id = x.mid";
    $stmt = $m->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $activity);
        $stmt->execute();
        $stmt->bind_result($qid, $qjson);
        $quizRows = array();
        while ($stmt->fetch()) { $quizRows[] = array('id' => (int)$qid, 'json' => $qjson); }
        $stmt->close();
        foreach ($quizRows as $qr) {
            if (!isset($map[$qr['id']])) { continue; }
            $arr = json_decode($qr['json'], true);
            if (is_array($arr)) { $list[$map[$qr['id']]]['quiz'] = $arr; }
        }
    }
    @$m->close();

    json_out(true, 'ok', array(
        'list'       => $list,
        'serverTime' => date('Y-m-d H:i:s')
    ));
}

if ($method !== 'POST') {
    json_out(false, '请用 POST 提交，或带 action 参数查询');
}

/* ---------------- POST: 提交成绩 ---------------- */
$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) { json_out(false, '数据格式不对'); }

$activity = isset($d['activity']) ? trim($d['activity']) : 'lesson1';
$grade    = isset($d['grade'])    ? trim($d['grade'])    : '';
$cls      = isset($d['cls'])      ? trim($d['cls'])      : '';
$name     = isset($d['name'])     ? trim($d['name'])     : '';
$same     = !empty($d['sameName']);
$birth    = isset($d['birth'])    ? trim($d['birth'])    : '';
$elapsed  = isset($d['elapsedMs']) ? (int)$d['elapsedMs'] : 0;

// 各知识点检测统计（旧版页面不带此字段，照常工作）
$quiz = array();
if (isset($d['quiz']) && is_array($d['quiz'])) {
    foreach (array_slice($d['quiz'], 0, 20) as $q) {
        if (!is_array($q)) { continue; }
        $t = isset($q['title']) ? trim((string)$q['title']) : '';
        if (strlen($t) > 200) { $t = function_exists('mb_substr') ? mb_substr($t, 0, 60, 'UTF-8') : ''; }
        // 每题明细：tries=累计作答次数, wrong=累计答错, firstRight=首次作答是否答对
        $qstats = array();
        if (isset($q['qstats']) && is_array($q['qstats'])) {
            foreach (array_slice($q['qstats'], 0, 20) as $qs) {
                if (!is_array($qs)) { continue; }
                $tries = isset($qs['tries']) ? max(0, min(999, (int)$qs['tries'])) : 0;
                $wrong = isset($qs['wrong']) ? max(0, min(999, (int)$qs['wrong'])) : 0;
                $qstats[] = array(
                    'tries'      => $tries,
                    'wrong'      => min($wrong, $tries),
                    'firstRight' => !empty($qs['firstRight']) ? 1 : 0
                );
            }
        }
        $quiz[] = array(
            'kp'     => isset($q['kp'])     ? max(0, min(99, (int)$q['kp']))     : 0,
            'title'  => $t,
            'rounds' => isset($q['rounds']) ? max(0, min(50, (int)$q['rounds'])) : 0,
            'wrong'  => isset($q['wrong'])  ? max(0, min(99, (int)$q['wrong']))  : 0,
            'qs'     => isset($q['qs'])     ? max(0, min(99, (int)$q['qs']))     : 0,
            'qstats' => $qstats
        );
    }
}
$quizJson = count($quiz) > 0 ? json_encode($quiz, JSON_UNESCAPED_UNICODE) : null;
if ($quizJson === false) { $quizJson = null; }

// 与 V1.0 相同的服务端校验（前端校验过的，这里原样再校一遍）
$allow = array('四年级' => 6, '五年级' => 8);
if ($activity === '')                       { json_out(false, '缺少活动标识'); }
if (!isset($allow[$grade]))                 { json_out(false, '年级不对'); }
if (!ctype_digit($cls) || (int)$cls < 1 || (int)$cls > $allow[$grade]) { json_out(false, '班级不对'); }
if ($name === '' || strlen($name) > 60)    { json_out(false, '名字没填或太长'); }
if ($same && !preg_match('/^\d{4}$/', $birth)) { json_out(false, '请填写 4 位生日，例如 1001'); }
if (!$same) { $birth = ''; }
if ($elapsed < 0 || $elapsed > 3600000)    { json_out(false, '计时数据不对，请重新进入提交界面'); }

$key = $grade . '|' . $cls . '|' . $name . '|' . $birth;
$now = date('Y-m-d H:i:s');
$ip  = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$classNo = (int)$cls;

if (!@$m->query('START TRANSACTION')) { tx_fail($m, '服务器忙，请再试一次'); }

// ① 同名规则：同一「年级+班级+姓名」下，只要有人带过生日，所有人都必须带
$hasBirthPeer = false;
$peerCount = 0;
$stmt = $m->prepare('SELECT `birth` FROM `students` WHERE `grade` = ? AND `class_no` = ? AND `name` = ?');
if (!$stmt) { tx_fail($m, '查询失败：' . $m->error); }
$stmt->bind_param('sis', $grade, $classNo, $name);
$stmt->execute();
$stmt->bind_result($peerBirth);
while ($stmt->fetch()) {
    $peerCount++;
    if ($peerBirth !== '') { $hasBirthPeer = true; }
}
$stmt->close();
if ($hasBirthPeer && $birth === '') {
    tx_fail($m, '班里有和你同名的同学，请在名字后面补上 4 位生日，例如 1001');
}
if (!$hasBirthPeer && $birth !== '' && $peerCount > 0) {
    tx_fail($m, '这个姓名之前有人没带生日提交过，请告诉老师处理一下');
}

// ② 找到或新建学生
$studentId = 0;
$isNew = false;
$stmt = $m->prepare('SELECT `id` FROM `students` WHERE `uniq_key` = ? LIMIT 1');
if (!$stmt) { tx_fail($m, '查询失败：' . $m->error); }
$stmt->bind_param('s', $key);
$stmt->execute();
$stmt->bind_result($foundId);
if ($stmt->fetch()) { $studentId = (int)$foundId; }
$stmt->close();

if ($studentId === 0) {
    $stmt = $m->prepare('INSERT INTO `students` (`grade`,`class_no`,`name`,`birth`,`uniq_key`,`created_at`) VALUES (?,?,?,?,?,?)');
    if (!$stmt) { tx_fail($m, '写入学生档案失败：' . $m->error); }
    $stmt->bind_param('sissss', $grade, $classNo, $name, $birth, $key, $now);
    if (!$stmt->execute()) {
        $stmt->close();
        // 并发下可能已被另一个请求插入，回查一次即可，不必让学生重填
        $stmt2 = $m->prepare('SELECT `id` FROM `students` WHERE `uniq_key` = ? LIMIT 1');
        $stmt2->bind_param('s', $key);
        $stmt2->execute();
        $stmt2->bind_result($againId);
        if ($stmt2->fetch()) { $studentId = (int)$againId; }
        $stmt2->close();
        if ($studentId === 0) { tx_fail($m, '写入学生档案失败，请再试一次'); }
    } else {
        $studentId = (int)$stmt->insert_id;
        $isNew = true;
        $stmt->close();
    }
}

// ③ 防重复提交：同一学生 15 秒内的提交视为同一轮。
//    网络卡顿导致前端重发、或学生连点时，避免写出多条几乎相同的记录。
//    正常「再次测试」需重走学习与检测，不可能在 15 秒内完成，故不会误伤。
//    时间由 PHP 计算后作参数传入，避免 MySQL NOW() 与 PHP 时区不一致。
$since = date('Y-m-d H:i:s', time() - 15);
$dupStmt = $m->prepare('SELECT `elapsed_ms`, `submitted_at` FROM `submissions`'
                     . ' WHERE `student_id` = ? AND `submitted_at` >= ?'
                     . ' ORDER BY `id` DESC LIMIT 1');
if ($dupStmt) {
    $dupStmt->bind_param('is', $studentId, $since);
    $dupStmt->execute();
    $dupStmt->bind_result($dupMs, $dupAt);
    if ($dupStmt->fetch()) {
        $dupStmt->close();
        if (!@$m->query('COMMIT')) { tx_fail($m, '提交未完成，请再试一次'); }
        @$m->close();
        json_out(true, '提交成功', array(
            'studentId'   => 'S' . str_pad($studentId, 4, '0', STR_PAD_LEFT),
            'isNew'       => false,
            'submittedAt' => $dupAt,
            'elapsedMs'   => (int)$dupMs,
            'dedup'       => true
        ));
    }
    $dupStmt->close();
}

// ④ 写入本次提交
$stmt = $m->prepare('INSERT INTO `submissions` (`activity`,`student_id`,`elapsed_ms`,`quiz_json`,`ip`,`submitted_at`) VALUES (?,?,?,?,?,?)');
if (!$stmt) { tx_fail($m, '写入成绩失败：' . $m->error); }
$stmt->bind_param('siisss', $activity, $studentId, $elapsed, $quizJson, $ip, $now);
if (!$stmt->execute()) { $stmt->close(); tx_fail($m, '写入成绩失败，请点「确认提交」再试一次'); }
$stmt->close();

if (!@$m->query('COMMIT')) { tx_fail($m, '提交未完成，请再试一次'); }
@$m->close();

json_out(true, '提交成功', array(
    'studentId'   => 'S' . str_pad($studentId, 4, '0', STR_PAD_LEFT),
    'isNew'       => $isNew,
    'submittedAt' => $now,
    'elapsedMs'   => $elapsed
));

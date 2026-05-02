<?php
// ============================================
// Progress API
// Time Management and Pomodoro Tracker
// ============================================

require_once __DIR__ . '/config.php';

setJsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.');
}

$userId = requireAuth();
$conn   = getConnection();

$period  = $_GET['period'] ?? 'weekly';
$days    = intval($_GET['days'] ?? 7);
$filter  = $_GET['filter']  ?? 'all';
$page    = intval($_GET['page'] ?? 1);
$perPage = 10;
$offset  = ($page - 1) * $perPage;

$customStart = $_GET['startDate'] ?? null;
$customEnd   = $_GET['endDate']   ?? null;

if ($customStart && $customEnd &&
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $customStart) &&
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $customEnd)) {
    $dateFrom = $customStart;
    $dateTo   = $customEnd;
} else {
    $dateTo = date('Y-m-d');
    if ($period === 'daily') {
        $dateFrom = date('Y-m-d');
    } elseif ($period === 'monthly') {
        $dateFrom = date('Y-m-d', strtotime('-30 days'));
    } else {
        $dateFrom = date('Y-m-d', strtotime('-7 days'));
    }
}

// ---- 1. Summary Stats ----

$statsStmt = $conn->prepare(
    'SELECT
        COUNT(CASE WHEN type = "work" THEN 1 END) as totalSessions,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as focusMinutes,
        COUNT(DISTINCT DATE(startTime)) as activeDays
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?'
);
$statsStmt->bind_param('iss', $userId, $dateFrom, $dateTo);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc();
$statsStmt->close();

$taskStmt = $conn->prepare(
    'SELECT COUNT(*) as completedTasks
     FROM `task`
     WHERE userID = ? AND status = "completed"
     AND DATE(completedAt) BETWEEN ? AND ?'
);
$taskStmt->bind_param('iss', $userId, $dateFrom, $dateTo);
$taskStmt->execute();
$taskStats = $taskStmt->get_result()->fetch_assoc();
$taskStmt->close();

$activeDays   = max(1, intval($stats['activeDays']));
$dailyAverage = round($stats['focusMinutes'] / $activeDays);

// ---- 2. Pie Chart Data ----

$pieStmt = $conn->prepare(
    'SELECT
        type,
        COUNT(*) as sessionCount,
        COALESCE(SUM(duration), 0) as totalMinutes
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?
     GROUP BY type'
);
$pieStmt->bind_param('iss', $userId, $dateFrom, $dateTo);
$pieStmt->execute();
$pieResult = $pieStmt->get_result();

$pieRaw = ['work' => 0, 'shortBreak' => 0, 'longBreak' => 0];
while ($row = $pieResult->fetch_assoc()) {
    $pieRaw[$row['type']] = intval($row['totalMinutes']);
}
$pieStmt->close();

$pieTotal = array_sum($pieRaw);
$pieData  = [];
if ($pieTotal > 0) {
    foreach ($pieRaw as $type => $minutes) {
        $pieData[] = [
            'type'       => $type,
            'minutes'    => $minutes,
            'percentage' => round(($minutes / $pieTotal) * 100, 1)
        ];
    }
} else {
    $pieData = [
        ['type' => 'work',       'minutes' => 0, 'percentage' => 0],
        ['type' => 'shortBreak', 'minutes' => 0, 'percentage' => 0],
        ['type' => 'longBreak',  'minutes' => 0, 'percentage' => 0],
    ];
}

// ---- 3. Line Chart Data ----

$chartStmt = $conn->prepare(
    'SELECT
        DATE(startTime) as date,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as focusMinutes,
        COUNT(CASE WHEN type = "work" THEN 1 END) as sessions
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?
     GROUP BY DATE(startTime)
     ORDER BY DATE(startTime) ASC'
);
$chartStmt->bind_param('iss', $userId, $dateFrom, $dateTo);
$chartStmt->execute();
$chartResult = $chartStmt->get_result();

$chartData = [];
while ($row = $chartResult->fetch_assoc()) {
    $chartData[] = $row;
}
$chartStmt->close();

// ---- 4. Session History ----

if ($filter === 'work') {
    $typeFilter = 'AND type = "work"';
} elseif ($filter === 'break') {
    $typeFilter = 'AND type IN ("shortBreak", "longBreak")';
} else {
    $typeFilter = '';
}

$historySQL = "
    SELECT ps.sessionID, ps.duration, ps.type, ps.startTime, ps.endTime,
           t.title as taskTitle
    FROM `pomodorosession` ps
    LEFT JOIN `task` t ON ps.taskID = t.taskID
    WHERE ps.userID = ? AND DATE(ps.startTime) BETWEEN ? AND ? {$typeFilter}
    ORDER BY ps.startTime DESC
    LIMIT ? OFFSET ?
";

$historyStmt = $conn->prepare($historySQL);
$historyStmt->bind_param('issii', $userId, $dateFrom, $dateTo, $perPage, $offset);
$historyStmt->execute();
$historyResult = $historyStmt->get_result();

$sessions = [];
while ($row = $historyResult->fetch_assoc()) {
    $sessions[] = $row;
}
$historyStmt->close();

$countSQL  = "SELECT COUNT(*) as total FROM `pomodorosession`
              WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ? {$typeFilter}";
$countStmt = $conn->prepare($countSQL);
$countStmt->bind_param('iss', $userId, $dateFrom, $dateTo);
$countStmt->execute();
$totalSessions = $countStmt->get_result()->fetch_assoc()['total'];
$countStmt->close();

// ---- 5. Daily Goals ----

$goalSessions = 10;
$goalMinutes  = 300;
$goalTasks    = 5;

$today     = date('Y-m-d');
$todayStmt = $conn->prepare(
    'SELECT
        COUNT(CASE WHEN type = "work" THEN 1 END) as todaySessions,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as todayMinutes
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) = ?'
);
$todayStmt->bind_param('is', $userId, $today);
$todayStmt->execute();
$todayStats = $todayStmt->get_result()->fetch_assoc();
$todayStmt->close();

$todayTasksStmt = $conn->prepare(
    'SELECT COUNT(*) as todayTasks FROM `task`
     WHERE userID = ? AND status = "completed" AND DATE(completedAt) = ?'
);
$todayTasksStmt->bind_param('is', $userId, $today);
$todayTasksStmt->execute();
$todayTaskCount = $todayTasksStmt->get_result()->fetch_assoc()['todayTasks'];
$todayTasksStmt->close();

$conn->close();

sendResponse(true, 'Progress data fetched successfully.', [
    'dateRange' => ['from' => $dateFrom, 'to' => $dateTo],
    'summary' => [
        'totalSessions'  => intval($stats['totalSessions']),
        'focusMinutes'   => intval($stats['focusMinutes']),
        'completedTasks' => intval($taskStats['completedTasks']),
        'dailyAverage'   => $dailyAverage
    ],
    'pieData'   => $pieData,
    'chartData' => $chartData,
    'sessions'  => [
        'list'  => $sessions,
        'total' => intval($totalSessions),
        'page'  => $page,
        'pages' => ceil($totalSessions / $perPage)
    ],
    'goals' => [
        'sessions' => ['target' => $goalSessions, 'current' => intval($todayStats['todaySessions'])],
        'minutes'  => ['target' => $goalMinutes,  'current' => intval($todayStats['todayMinutes'])],
        'tasks'    => ['target' => $goalTasks,     'current' => intval($todayTaskCount)]
    ]
]);
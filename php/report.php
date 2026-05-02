<?php
// ============================================
// Report API
// Time Management and Pomodoro Tracker
// ============================================

require_once __DIR__ . '/config.php';

setJsonHeaders();

$userId = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];
$conn   = getConnection();

if ($method !== 'GET') {
    $conn->close();
    sendResponse(false, 'Invalid request method.');
}

$endDate   = $_GET['endDate']   ?? date('Y-m-d');
$startDate = $_GET['startDate'] ?? date('Y-m-d', strtotime('-30 days'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $conn->close();
    sendResponse(false, 'Invalid date format. Use YYYY-MM-DD.');
}

if (strtotime($startDate) > strtotime($endDate)) {
    $conn->close();
    sendResponse(false, 'Start date cannot be after end date.');
}

// Previous period of same length for comparison
$periodDays    = (strtotime($endDate) - strtotime($startDate)) / 86400 + 1;
$prevEndDate   = date('Y-m-d', strtotime($startDate) - 86400);
$prevStartDate = date('Y-m-d', strtotime($prevEndDate) - ($periodDays - 1) * 86400);

// ---- Current period summary ----
$summaryStmt = $conn->prepare(
    'SELECT
        COUNT(CASE WHEN type = "work" THEN 1 END) as totalSessions,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as totalMinutes,
        COUNT(DISTINCT DATE(startTime)) as activeDays
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?'
);
$summaryStmt->bind_param('iss', $userId, $startDate, $endDate);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc();
$summaryStmt->close();

// Current period tasks
$taskStmt = $conn->prepare(
    'SELECT COUNT(*) as completedTasks FROM `task`
     WHERE userID = ? AND status = "completed"
     AND DATE(completedAt) BETWEEN ? AND ?'
);
$taskStmt->bind_param('iss', $userId, $startDate, $endDate);
$taskStmt->execute();
$taskSummary = $taskStmt->get_result()->fetch_assoc();
$taskStmt->close();

// ---- Previous period summary ----
$prevStmt = $conn->prepare(
    'SELECT
        COUNT(CASE WHEN type = "work" THEN 1 END) as totalSessions,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as totalMinutes,
        COUNT(DISTINCT DATE(startTime)) as activeDays
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?'
);
$prevStmt->bind_param('iss', $userId, $prevStartDate, $prevEndDate);
$prevStmt->execute();
$prevSummary = $prevStmt->get_result()->fetch_assoc();
$prevStmt->close();

$prevTaskStmt = $conn->prepare(
    'SELECT COUNT(*) as completedTasks FROM `task`
     WHERE userID = ? AND status = "completed"
     AND DATE(completedAt) BETWEEN ? AND ?'
);
$prevTaskStmt->bind_param('iss', $userId, $prevStartDate, $prevEndDate);
$prevTaskStmt->execute();
$prevTaskSummary = $prevTaskStmt->get_result()->fetch_assoc();
$prevTaskStmt->close();

// ---- % changes ----
function calcChange($current, $previous) {
    if ($previous == 0) return $current > 0 ? 100 : 0;
    return round((($current - $previous) / $previous) * 100);
}

$sessionChange = calcChange($summary['totalSessions'],       $prevSummary['totalSessions']);
$minutesChange = calcChange($summary['totalMinutes'],        $prevSummary['totalMinutes']);
$taskChange    = calcChange($taskSummary['completedTasks'],  $prevTaskSummary['completedTasks']);

$totalDays      = max(1, $periodDays);
$activeDays     = intval($summary['activeDays']);
$prodScore      = round(($activeDays / $totalDays) * 100);
$prevActiveDays = intval($prevSummary['activeDays']);
$prevProdScore  = round(($prevActiveDays / $totalDays) * 100);
$scoreChange    = calcChange($prodScore, $prevProdScore);

// ---- Current week productivity by day ----
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('sunday this week'));

$weekStmt = $conn->prepare(
    'SELECT
        DAYNAME(startTime) as dayName,
        DAYOFWEEK(startTime) as dayNum,
        COALESCE(SUM(CASE WHEN type = "work" THEN duration END), 0) as focusMinutes,
        COUNT(CASE WHEN type = "work" THEN 1 END) as sessions
     FROM `pomodorosession`
     WHERE userID = ? AND DATE(startTime) BETWEEN ? AND ?
     GROUP BY DAYNAME(startTime), DAYOFWEEK(startTime)
     ORDER BY DAYOFWEEK(startTime)'
);
$weekStmt->bind_param('iss', $userId, $weekStart, $weekEnd);
$weekStmt->execute();
$weekResult = $weekStmt->get_result();

$currentWeekData = [];
while ($row = $weekResult->fetch_assoc()) {
    $currentWeekData[] = $row;
}
$weekStmt->close();

// ---- Task performance ----
$taskPerfStmt = $conn->prepare(
    'SELECT t.taskID, t.title, t.priority, t.status,
            COUNT(ps.sessionID) as sessions,
            COALESCE(SUM(ps.duration), 0) as totalMinutes
     FROM `task` t
     LEFT JOIN `pomodorosession` ps ON t.taskID = ps.taskID
         AND DATE(ps.startTime) BETWEEN ? AND ?
     WHERE t.userID = ?
     GROUP BY t.taskID, t.title, t.priority, t.status
     HAVING sessions > 0
     ORDER BY totalMinutes DESC
     LIMIT 10'
);
$taskPerfStmt->bind_param('ssi', $startDate, $endDate, $userId);
$taskPerfStmt->execute();
$taskPerfResult = $taskPerfStmt->get_result();

$taskPerformance = [];
while ($row = $taskPerfResult->fetch_assoc()) {
    $taskPerformance[] = $row;
}
$taskPerfStmt->close();

// Save report record
$totalSessions = intval($summary['totalSessions']);
$totalMinutes  = intval($summary['totalMinutes']);
$saveStmt = $conn->prepare(
    'INSERT INTO `report` (userID, totalSessions, totalMinutes, reportPeriodStart, reportPeriodEnd)
     VALUES (?, ?, ?, ?, ?)'
);
$saveStmt->bind_param('iiiss', $userId, $totalSessions, $totalMinutes, $startDate, $endDate);
$saveStmt->execute();
$saveStmt->close();

$conn->close();

sendResponse(true, 'Report generated successfully.', [
    'period' => [
        'startDate'     => $startDate,
        'endDate'       => $endDate,
        'prevStartDate' => $prevStartDate,
        'prevEndDate'   => $prevEndDate
    ],
    'summary' => [
        'totalSessions'     => $totalSessions,
        'totalMinutes'      => $totalMinutes,
        'completedTasks'    => intval($taskSummary['completedTasks']),
        'productivityScore' => $prodScore
    ],
    'comparison' => [
        'sessionChange' => $sessionChange,
        'minutesChange' => $minutesChange,
        'taskChange'    => $taskChange,
        'scoreChange'   => $scoreChange,
        'hasPrevData'   => ($prevSummary['totalSessions'] > 0 || $prevSummary['totalMinutes'] > 0)
    ],
    'currentWeek'     => $currentWeekData,
    'weekRange'       => ['start' => $weekStart, 'end' => $weekEnd],
    'taskPerformance' => $taskPerformance
]);
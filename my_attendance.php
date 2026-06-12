<?php
// ============================================
//   MY ATTENDANCE - Employee Calendar View
//   File: pages/my_attendance.php
//   Access: Employee + Admin
// ============================================
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../index.php");
    exit();
}

require_once '../config/db_connect.php';

$isAdmin      = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
$sessionEmpId = $_SESSION['emp_id'] ?? null;

// Admin can view any employee; employee sees only their own
if ($isAdmin && isset($_GET['emp_id']) && !empty($_GET['emp_id'])) {
    $viewEmpId = (int)$_GET['emp_id'];
} elseif (!$isAdmin) {
    $viewEmpId = $sessionEmpId;
} else {
    $viewEmpId = null;
}

// Selected month/year (default = current month)
$selYear  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
$selMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

if ($selMonth < 1)  { $selMonth = 12; $selYear--; }
if ($selMonth > 12) { $selMonth = 1;  $selYear++; }

$monthName      = date('F', mktime(0,0,0,$selMonth,1,$selYear));
$daysInMonth    = cal_days_in_month(CAL_GREGORIAN, $selMonth, $selYear);
$firstDayOfWeek = (int)date('w', mktime(0,0,0,$selMonth,1,$selYear)); // 0=Sun

// Prev / Next
$prevMonth = $selMonth - 1; $prevYear = $selYear;
if ($prevMonth < 1)  { $prevMonth = 12; $prevYear--; }
$nextMonth = $selMonth + 1; $nextYear = $selYear;
if ($nextMonth > 12) { $nextMonth = 1;  $nextYear++; }

// ── Fetch employees for admin dropdown ───────────────────────
$employees = [];
if ($isAdmin) {
    $es = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE
                             WHERE emp_status = 'Active' ORDER BY emp_name");
    oci_execute($es);
    while ($r = oci_fetch_assoc($es)) $employees[] = $r;
}

// ── Fetch this employee's attendance record for selected month ─
$attRecord = null;
$empInfo   = null;

if ($viewEmpId) {
    // Attendance summary for the month
    $attSql = oci_parse($conn,
        "SELECT a.days_present, a.days_absent, a.overtime_hrs,
                TO_CHAR(a.att_month,'Mon-YYYY') AS att_month_str
         FROM ATTENDANCE a
         WHERE a.emp_id = :emp_id
           AND EXTRACT(MONTH FROM a.att_month) = :mon
           AND EXTRACT(YEAR  FROM a.att_month) = :yr");
    oci_bind_by_name($attSql, ':emp_id', $viewEmpId);
    oci_bind_by_name($attSql, ':mon',    $selMonth);
    oci_bind_by_name($attSql, ':yr',     $selYear);
    oci_execute($attSql);
    $attRecord = oci_fetch_assoc($attSql);

    // Employee info
    $empSql = oci_parse($conn,
        "SELECT e.emp_name, e.designation, d.dept_name
         FROM EMPLOYEE e
         JOIN DEPARTMENT d ON e.dept_id = d.dept_id
         WHERE e.emp_id = :emp_id");
    oci_bind_by_name($empSql, ':emp_id', $viewEmpId);
    oci_execute($empSql);
    $empInfo = oci_fetch_assoc($empSql);
}

// ── Fetch this employee's exact daily records ─────────
$dailyRecords = [];
if ($viewEmpId) {
    // Check if there are daily records
    $dailySql = oci_parse($conn,
        "SELECT EXTRACT(DAY FROM att_date) as att_day, att_status
         FROM DAILY_ATTENDANCE
         WHERE emp_id = :emp_id
           AND EXTRACT(MONTH FROM att_date) = :mon
           AND EXTRACT(YEAR FROM att_date) = :yr");
    oci_bind_by_name($dailySql, ':emp_id', $viewEmpId);
    oci_bind_by_name($dailySql, ':mon',    $selMonth);
    oci_bind_by_name($dailySql, ':yr',     $selYear);
    oci_execute($dailySql);
    while ($r = oci_fetch_assoc($dailySql)) {
        $dailyRecords[(int)$r['ATT_DAY']] = $r['ATT_STATUS'];
    }
}

// ── Build calendar day statuses ─────────
$dayStatus = []; // 1-indexed
$today = (int)date('j');
$curMon = (int)date('n');
$curYr  = (int)date('Y');

// 1. Initialize all days with their base status (Weekend, Future, or No-Record)
for ($d = 1; $d <= $daysInMonth; $d++) {
    $dow = (int)date('w', mktime(0,0,0,$selMonth,$d,$selYear));
    $isFuture = ($selYear > $curYr || ($selYear == $curYr && $selMonth > $curMon) || ($selYear == $curYr && $selMonth == $curMon && $d > $today));

    if ($isFuture) {
        $dayStatus[$d] = 'future';
    } elseif ($dow == 0 || $dow == 6) {
        $dayStatus[$d] = 'weekend'; // Holiday color (Sat/Sun)
    } else {
        $dayStatus[$d] = 'no-record'; // Base for weekdays
    }
}

// 2. Map attendance data (Daily takes precedence over Monthly dist)
if (!empty($dailyRecords)) {
    // Exact Daily Records exist!
    $p_count = 0;
    $a_count = 0;
    foreach ($dailyRecords as $d => $status) {
        if ($status === 'Present' || $status === 'Half Day') {
            $dayStatus[$d] = 'present';
            $p_count++;
        } elseif ($status === 'Absent' || $status === 'Leave') {
            $dayStatus[$d] = 'absent';
            $a_count++;
        }
    }
    
    // Automatically mock the monthly record if it was deleted/not synced, 
    // so the summary boxes still show the live counts from daily tracking!
    if (!$attRecord) {
        $attRecord = [
            'DAYS_PRESENT' => $p_count,
            'DAYS_ABSENT'  => $a_count,
            'OVERTIME_HRS' => 0
        ];
    }
} elseif ($attRecord) {
    // Fallback: historical Monthly attendance without Daily exact logs
    $present = (int)$attRecord['DAYS_PRESENT'];
    $absent  = (int)$attRecord['DAYS_ABSENT'];

    $absentCount  = 0;
    $presentCount = 0;
    for ($d = 1; $d <= $daysInMonth; $d++) {
        if ($dayStatus[$d] === 'no-record') {
            if ($absentCount < $absent) {
                $dayStatus[$d] = 'absent';
                $absentCount++;
            } elseif ($presentCount < $present) {
                $dayStatus[$d] = 'present';
                $presentCount++;
            }
        }
    }
}

// Today's day for highlight
$isCurrentMonth = ($selYear == (int)date('Y') && $selMonth == (int)date('n'));
$todayDay       = $isCurrentMonth ? (int)date('j') : -1;

// ── Attendance history (last 6 months) ───────────────────────
$history = [];
if ($viewEmpId) {
    $hisSql = oci_parse($conn,
        "SELECT TO_CHAR(att_month,'Mon-YYYY') AS mon,
                days_present, days_absent, overtime_hrs
         FROM ATTENDANCE
         WHERE emp_id = :emp_id
         ORDER BY att_month DESC
         FETCH FIRST 6 ROWS ONLY");
    oci_bind_by_name($hisSql, ':emp_id', $viewEmpId);
    oci_execute($hisSql);
    while ($r = oci_fetch_assoc($hisSql)) $history[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        /* ── Calendar ─────────────────────────────────── */
        .cal-nav {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }
        .cal-nav h3 {
            font-size: 18px;
            font-weight: 600;
            color: #1a237e;
        }
        .cal-nav .nav-btns { display: flex; gap: 8px; }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 6px;
        }
        .cal-header {
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            color: #1a237e;
            padding: 8px 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .cal-header.weekend-hdr { color: #c62828; }

        .cal-day {
            aspect-ratio: 1;
            border-radius: 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 600;
            position: relative;
            cursor: default;
            transition: transform 0.15s;
            min-height: 52px;
        }
        .cal-day:hover { transform: scale(1.07); }

        .cal-day.empty    { background: transparent; }
        .cal-day.present  { background: #e8f5e9; color: #2e7d32; border: 2px solid #a5d6a7; }
        .cal-day.absent   { background: #ffebee; color: #c62828; border: 2px solid #ef9a9a; }
        .cal-day.weekend  { background: #f5f5f5; color: #bbb;    border: 2px solid #eeeeee; }
        .cal-day.future   { background: #f9f9f9; color: #ccc;    border: 2px dashed #e0e0e0; }
        .cal-day.no-record{ background: #fff8e1; color: #f9a825;  border: 2px dashed #ffe082; }
        .cal-day.today    { box-shadow: 0 0 0 3px #1a237e; }

        .cal-day .day-num  { font-size: 15px; font-weight: 700; line-height: 1; }
        .cal-day .day-icon { font-size: 13px; margin-top: 2px; }

        /* ── Summary boxes ────────────────────────────── */
        .att-summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
            margin-bottom: 24px;
        }
        .att-sum-box {
            background: #fff;
            border-radius: 12px;
            padding: 18px 14px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .att-sum-box .big {
            font-size: 30px;
            font-weight: 700;
            line-height: 1;
        }
        .att-sum-box .lbl {
            font-size: 11px;
            color: #888;
            margin-top: 5px;
            font-weight: 500;
        }

        /* ── History table ────────────────────────────── */
        .history-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-top: 4px;
        }
        .history-box {
            background: #f5f7ff;
            border-radius: 10px;
            padding: 14px 16px;
            border-left: 4px solid #1a237e;
        }
        .history-box .h-month {
            font-size: 12px;
            font-weight: 600;
            color: #1a237e;
            margin-bottom: 8px;
        }
        .history-box .h-row {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #555;
            padding: 2px 0;
        }
        .history-box .h-row span:last-child { font-weight: 600; }

        /* ── Legend ───────────────────────────────────── */
        .legend {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #555;
        }
        .legend-dot {
            width: 14px;
            height: 14px;
            border-radius: 4px;
        }

        .emp-select-bar {
            background: #fff;
            border-radius: 12px;
            padding: 16px 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .emp-select-bar label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
            white-space: nowrap;
        }
        .emp-select-bar select {
            flex: 1;
            padding: 8px 12px;
            border: 1.5px solid #ddd;
            border-radius: 8px;
            font-size: 13px;
            font-family: 'Poppins', sans-serif;
            color: #333;
        }

        @media (max-width: 768px) {
            .att-summary    { grid-template-columns: repeat(2,1fr); }
            .history-grid   { grid-template-columns: 1fr 1fr; }
            .calendar-grid  { gap: 3px; }
            .cal-day        { min-height: 38px; font-size: 12px; }
        }
    </style>
</head>
<body>
<div class="wrapper">

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="sidebar-header">
            <div style="font-size:28px;">💼</div>
            <h2>Payroll System</h2>
            <p>Management Portal</p>
        </div>
        <ul class="sidebar-menu">
            <li><a href="../dashboard.php"><span class="menu-icon">🏠</span> Dashboard</a></li>
            <?php if ($isAdmin): ?>
            <li><a href="../modules/employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="../modules/departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="../modules/attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="../modules/daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="../modules/salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="../modules/payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="../modules/reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            <?php endif; ?>
            <li><a href="../modules/payslip.php"><span class="menu-icon">🧾</span>
                <?php echo $isAdmin ? 'Payslip' : 'My Payslip'; ?>
            </a></li>
            <li><a href="my_attendance.php" class="active"><span class="menu-icon">📆</span>
                <?php echo $isAdmin ? 'Attendance View' : 'My Attendance'; ?>
            </a></li>
            <li><a href="my_payslip_tracker.php"><span class="menu-icon">📊</span>
                <?php echo $isAdmin ? 'Pay Tracker' : 'Live Pay Tracker'; ?>
            </a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <h3>📆 <?php echo $isAdmin ? 'Attendance Calendar View' : 'My Attendance Calendar'; ?></h3>
            <div class="topbar-right">
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($_SESSION['user']); ?></div>
                        <div style="font-size:11px;color:#888;">
                            <?php echo $isAdmin ? '🔑 Admin' : '👤 Employee'; ?>
                        </div>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>

        <div class="content">

            <!-- Admin: employee selector -->
            <?php if ($isAdmin): ?>
            <form method="GET" action="">
                <div class="emp-select-bar">
                    <label>👤 View Employee:</label>
                    <select name="emp_id" onchange="this.form.submit()">
                        <option value="">-- Select Employee --</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['EMP_ID']; ?>"
                                <?php echo ($viewEmpId == $emp['EMP_ID']) ? 'selected' : ''; ?>>
                                #<?php echo $emp['EMP_ID']; ?> —
                                <?php echo htmlspecialchars($emp['EMP_NAME']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="month" value="<?php echo $selMonth; ?>">
                    <input type="hidden" name="year"  value="<?php echo $selYear; ?>">
                </div>
            </form>
            <?php endif; ?>

            <?php if (!$viewEmpId): ?>
                <div class="alert alert-info">ℹ️ Please select an employee to view attendance.</div>
            <?php else: ?>

            <!-- Employee Info Strip -->
            <?php if ($empInfo): ?>
            <div style="background:#fff;border-radius:12px;padding:16px 22px;
                        box-shadow:0 2px 12px rgba(0,0,0,0.07);margin-bottom:20px;
                        display:flex;align-items:center;gap:20px;">
                <div style="width:44px;height:44px;background:#1a237e;color:#fff;
                             border-radius:50%;display:flex;align-items:center;
                             justify-content:center;font-size:18px;font-weight:700;">
                    <?php echo strtoupper(substr($empInfo['EMP_NAME'],0,1)); ?>
                </div>
                <div>
                    <div style="font-weight:600;font-size:15px;color:#1a237e;">
                        <?php echo htmlspecialchars($empInfo['EMP_NAME']); ?>
                    </div>
                    <div style="font-size:12px;color:#888;">
                        <?php echo htmlspecialchars($empInfo['DESIGNATION']); ?> &bull;
                        <?php echo htmlspecialchars($empInfo['DEPT_NAME']); ?>
                    </div>
                </div>
                <div style="margin-left:auto;font-size:13px;color:#555;">
                    Viewing: <strong style="color:#1a237e;">
                        <?php echo $monthName . ' ' . $selYear; ?>
                    </strong>
                </div>
            </div>
            <?php endif; ?>

            <!-- Summary Boxes -->
            <?php
            $present  = $attRecord ? (int)$attRecord['DAYS_PRESENT']  : 0;
            $absent   = $attRecord ? (int)$attRecord['DAYS_ABSENT']   : 0;
            $overtime = $attRecord ? (float)$attRecord['OVERTIME_HRS'] : 0;
            
            $totalDays = $present + $absent;
            $attendancePct = $totalDays > 0 ? round(($present / $totalDays) * 100) : 0;
            ?>
            <div class="att-summary">
                <div class="att-sum-box">
                    <div class="big" style="color:#2e7d32;">
                        <?php echo $present; ?>
                    </div>
                    <div class="lbl">✅ Days Present</div>
                </div>
                <div class="att-sum-box">
                    <div class="big" style="color:#c62828;">
                        <?php echo $absent; ?>
                    </div>
                    <div class="lbl">❌ Days Absent</div>
                </div>
                <div class="att-sum-box">
                    <div class="big" style="color:#e65100;">
                        <?php echo $overtime; ?>
                    </div>
                    <div class="lbl">⏱️ Overtime Hours</div>
                </div>
                <div class="att-sum-box">
                    <div class="big" style="color:#1a237e;">
                        <?php echo $attendancePct; ?>%
                    </div>
                    <div class="lbl">📊 Attendance Rate</div>
                </div>
            </div>

            <!-- Calendar Card -->
            <div class="form-card" style="margin-bottom:24px;">

                <!-- Month Navigation -->
                <div class="cal-nav">
                    <h3>📅 <?php echo $monthName . ' ' . $selYear; ?></h3>
                    <div class="nav-btns">
                        <a href="?emp_id=<?php echo $viewEmpId; ?>&month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>"
                           class="btn btn-secondary btn-sm">← Prev</a>
                        <a href="?emp_id=<?php echo $viewEmpId; ?>&month=<?php echo (int)date('n'); ?>&year=<?php echo (int)date('Y'); ?>"
                           class="btn btn-primary btn-sm">Today</a>
                        <a href="?emp_id=<?php echo $viewEmpId; ?>&month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>"
                           class="btn btn-secondary btn-sm">Next →</a>
                    </div>
                </div>

                <!-- Legend -->
                <div class="legend">
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#e8f5e9;border:2px solid #a5d6a7;"></div>
                        Present
                    </div>
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#ffebee;border:2px solid #ef9a9a;"></div>
                        Absent
                    </div>
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#f5f5f5;border:2px solid #eee;"></div>
                        Weekend
                    </div>
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#f9f9f9;border:2px dashed #e0e0e0;"></div>
                        Upcoming
                    </div>
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#fff8e1;border:2px dashed #ffe082;"></div>
                        No Record
                    </div>
                    <div class="legend-item">
                        <div class="legend-dot" style="background:#fff;border:3px solid #1a237e;"></div>
                        Today
                    </div>
                </div>

                <!-- Calendar Grid -->
                <div class="calendar-grid">
                    <!-- Day headers -->
                    <?php
                    $dayNames = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
                    foreach ($dayNames as $i => $dn):
                    ?>
                    <div class="cal-header <?php echo ($i==0||$i==6) ? 'weekend-hdr' : ''; ?>">
                        <?php echo $dn; ?>
                    </div>
                    <?php endforeach; ?>

                    <!-- Empty cells before 1st -->
                    <?php for ($e = 0; $e < $firstDayOfWeek; $e++): ?>
                    <div class="cal-day empty"></div>
                    <?php endfor; ?>

                    <!-- Day cells -->
                    <?php for ($d = 1; $d <= $daysInMonth; $d++):
                        $status  = $dayStatus[$d] ?? 'no-record';
                        $isToday = ($d == $todayDay);
                        $icons   = [
                            'present'   => '✅',
                            'absent'    => '❌',
                            'weekend'   => '🏖️',
                            'future'    => '·',
                            'no-record' => '?',
                        ];
                        $icon = $icons[$status] ?? '';
                    ?>
                    <div class="cal-day <?php echo $status; ?> <?php echo $isToday ? 'today' : ''; ?>"
                         title="<?php echo $monthName . ' ' . $d . ' — ' . ucfirst($status); ?>">
                        <span class="day-num"><?php echo $d; ?></span>
                        <span class="day-icon"><?php echo $icon; ?></span>
                    </div>
                    <?php endfor; ?>
                </div>

                <?php if (!$attRecord): ?>
                <div class="alert alert-warning" style="margin-top:18px;">
                    ⚠️ No attendance record found for
                    <?php echo $monthName . ' ' . $selYear; ?>.
                    <?php if ($isAdmin): ?>
                        <a href="../modules/attendance.php" style="color:#e65100;font-weight:600;">
                            Mark attendance →
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- 6-Month History -->
            <?php if (!empty($history)): ?>
            <div class="table-card">
                <div class="table-header">
                    <h4>📈 Last 6 Months History</h4>
                </div>
                <div style="padding:18px 22px;">
                    <div class="history-grid">
                        <?php foreach ($history as $h):
                            $total = $h['DAYS_PRESENT'] + $h['DAYS_ABSENT'];
                            $pct   = $total > 0
                                ? round(($h['DAYS_PRESENT']/$total)*100) : 0;
                            $barColor = $pct >= 90 ? '#2e7d32'
                                      : ($pct >= 75 ? '#f57f17' : '#c62828');
                        ?>
                        <div class="history-box">
                            <div class="h-month">
                                📅 <?php echo $h['MON']; ?>
                            </div>
                            <div class="h-row">
                                <span>✅ Present</span>
                                <span style="color:#2e7d32;">
                                    <?php echo $h['DAYS_PRESENT']; ?> days
                                </span>
                            </div>
                            <div class="h-row">
                                <span>❌ Absent</span>
                                <span style="color:#c62828;">
                                    <?php echo $h['DAYS_ABSENT']; ?> days
                                </span>
                            </div>
                            <div class="h-row">
                                <span>⏱️ OT Hrs</span>
                                <span><?php echo $h['OVERTIME_HRS']; ?></span>
                            </div>
                            <!-- Mini progress bar -->
                            <div style="margin-top:10px;">
                                <div style="height:5px;background:#eee;border-radius:4px;overflow:hidden;">
                                    <div style="height:100%;width:<?php echo $pct; ?>%;
                                                background:<?php echo $barColor; ?>;
                                                border-radius:4px;transition:width 0.4s;">
                                    </div>
                                </div>
                                <div style="font-size:11px;color:<?php echo $barColor; ?>;
                                            margin-top:4px;font-weight:600;">
                                    <?php echo $pct; ?>% attendance
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php endif; // end viewEmpId check ?>

        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
<?php
// ============================================
//   LIVE PAYSLIP TRACKER
//   File: pages/my_payslip_tracker.php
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

// Admin can pick any employee
if ($isAdmin && isset($_GET['emp_id']) && !empty($_GET['emp_id'])) {
    $viewEmpId = (int)$_GET['emp_id'];
} elseif (!$isAdmin) {
    $viewEmpId = $sessionEmpId;
} else {
    $viewEmpId = null;
}

// ── Fetch employees for admin dropdown ───────────────────────
$employees = [];
if ($isAdmin) {
    $es = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE
                             WHERE emp_status = 'Active' ORDER BY emp_name");
    oci_execute($es);
    while ($r = oci_fetch_assoc($es)) $employees[] = $r;
}

// ── Fetch employee + salary info ─────────────────────────────
$empData = null;
if ($viewEmpId) {
    $sql = oci_parse($conn,
        "SELECT e.emp_id, e.emp_name, e.designation,
                d.dept_name,
                s.basic_salary, s.hra_pct, s.da_pct, s.ta_fixed,
                ROUND(s.basic_salary * s.hra_pct / 100) AS hra_amt,
                ROUND(s.basic_salary * s.da_pct  / 100) AS da_amt
         FROM EMPLOYEE e
         JOIN DEPARTMENT d       ON e.dept_id = d.dept_id
         JOIN SALARY_STRUCTURE s ON e.emp_id  = s.emp_id
         WHERE e.emp_id = :emp_id");
    oci_bind_by_name($sql, ':emp_id', $viewEmpId);
    oci_execute($sql);
    $empData = oci_fetch_assoc($sql);
}

// ── Fetch latest deductions for this employee ─────────────────
$dedData = null;
if ($viewEmpId) {
    $dedSql = oci_parse($conn,
        "SELECT pf_pct, tax_pct, other_deductions
         FROM DEDUCTIONS
         WHERE emp_id = :emp_id
         ORDER BY ded_month DESC
         FETCH FIRST 1 ROWS ONLY");
    oci_bind_by_name($dedSql, ':emp_id', $viewEmpId);
    oci_execute($dedSql);
    $dedData = oci_fetch_assoc($dedSql);
}

// ── Fetch current month attendance (if already marked) ────────
$curMonth = (int)date('n');
$curYear  = (int)date('Y');
$attData  = null;
if ($viewEmpId) {
    $attSql = oci_parse($conn,
        "SELECT days_present, days_absent, overtime_hrs
         FROM ATTENDANCE
         WHERE emp_id = :emp_id
           AND EXTRACT(MONTH FROM att_month) = :mon
           AND EXTRACT(YEAR  FROM att_month) = :yr");
    oci_bind_by_name($attSql, ':emp_id', $viewEmpId);
    oci_bind_by_name($attSql, ':mon',    $curMonth);
    oci_bind_by_name($attSql, ':yr',     $curYear);
    oci_execute($attSql);
    $attData = oci_fetch_assoc($attSql);
}

// ── Compute working days elapsed this month ───────────────────
$daysInMonth  = cal_days_in_month(CAL_GREGORIAN, $curMonth, $curYear);
$todayDay     = (int)date('j');
$totalWorkDays = 0;
$elapsedWorkDays = 0;
for ($d = 1; $d <= $daysInMonth; $d++) {
    $dow = (int)date('w', mktime(0,0,0,$curMonth,$d,$curYear));
    if ($dow != 0 && $dow != 6) {
        $totalWorkDays++;
        if ($d <= $todayDay) $elapsedWorkDays++;
    }
}

// ── Estimation logic ──────────────────────────────────────────
$estimate = null;
if ($empData) {
    $basic    = (float)$empData['BASIC_SALARY'];
    $hra      = (float)$empData['HRA_AMT'];
    $da       = (float)$empData['DA_AMT'];
    $ta       = (float)$empData['TA_FIXED'];
    $grossFull = $basic + $hra + $da + $ta;

    // Per-day rate (based on 26 working days standard)
    $perDay   = $grossFull / 26;

    // Days attended (from DB if available, else estimate from elapsed days)
    if ($attData) {
        $daysPresent = (int)$attData['DAYS_PRESENT'];
        $otHrs       = (float)$attData['OVERTIME_HRS'];
        $source      = 'actual';
    } else {
        // Estimate: assume full attendance so far
        $daysPresent = $elapsedWorkDays;
        $otHrs       = 0;
        $source      = 'estimated';
    }

    // Overtime pay
    $otPay = round($otHrs * ($basic / 26 / 8));

    // Earned gross so far
    $earnedGross = round($daysPresent * $perDay) + $otPay;

    // Projected full month gross
    $projectedGross = $grossFull + $otPay;

    // Deductions (on projected gross)
    $pfPct    = $dedData ? (float)$dedData['PF_PCT']    : 12;
    $taxPct   = $dedData ? (float)$dedData['TAX_PCT']   : 10;
    $otherDed = $dedData ? (float)$dedData['OTHER_DEDUCTIONS'] : 0;

    $pfAmt    = round($basic * $pfPct / 100);
    $taxAmt   = round($projectedGross * $taxPct / 100);
    $totalDed = $pfAmt + $taxAmt + $otherDed;

    $netEstimate = $earnedGross - $totalDed;

    // Progress %
    $progressPct = $totalWorkDays > 0
        ? min(100, round(($daysPresent / $totalWorkDays) * 100)) : 0;

    $estimate = compact(
        'basic','hra','da','ta','grossFull','perDay',
        'daysPresent','otHrs','otPay','earnedGross',
        'projectedGross','pfPct','taxPct','otherDed',
        'pfAmt','taxAmt','totalDed','netEstimate',
        'progressPct','source'
    );
}

// ── Last 3 months payroll history ────────────────────────────
$payHistory = [];
if ($viewEmpId) {
    $paySql = oci_parse($conn,
        "SELECT TO_CHAR(pay_month,'Mon-YYYY') AS mon,
                gross_salary, total_deductions, net_pay, pay_status
         FROM PAYROLL
         WHERE emp_id = :emp_id
         ORDER BY pay_month DESC
         FETCH FIRST 3 ROWS ONLY");
    oci_bind_by_name($paySql, ':emp_id', $viewEmpId);
    oci_execute($paySql);
    while ($r = oci_fetch_assoc($paySql)) $payHistory[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Pay Tracker - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        /* ── Tracker card ─────────────────────────────── */
        .tracker-hero {
            background: linear-gradient(135deg, #1a237e, #283593);
            color: #fff;
            border-radius: 16px;
            padding: 32px 36px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 20px rgba(26,35,126,0.25);
        }
        .tracker-hero .label {
            font-size: 13px;
            opacity: 0.75;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .tracker-hero .amount {
            font-size: 44px;
            font-weight: 700;
            letter-spacing: 1px;
            line-height: 1;
        }
        .tracker-hero .sub {
            font-size: 12px;
            opacity: 0.65;
            margin-top: 6px;
        }
        .tracker-hero .right-info {
            text-align: right;
        }
        .tracker-hero .right-info .month-badge {
            background: rgba(255,255,255,0.15);
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
            display: inline-block;
        }
        .source-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .source-actual   { background:#e8f5e9; color:#2e7d32; }
        .source-estimated{ background:#fff8e1; color:#e65100; }

        /* ── Progress bar ─────────────────────────────── */
        .progress-section {
            background: #fff;
            border-radius: 12px;
            padding: 22px 26px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
            margin-bottom: 24px;
        }
        .progress-section h4 {
            font-size: 14px;
            font-weight: 600;
            color: #1a237e;
            margin-bottom: 14px;
        }
        .progress-bar-wrap {
            background: #f0f2f5;
            border-radius: 30px;
            height: 14px;
            overflow: hidden;
            margin-bottom: 8px;
        }
        .progress-bar-fill {
            height: 100%;
            border-radius: 30px;
            background: linear-gradient(90deg, #1a237e, #42a5f5);
            transition: width 0.8s ease;
        }
        .progress-labels {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #888;
        }

        /* ── Breakdown grid ───────────────────────────── */
        .breakdown-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        .breakdown-card {
            background: #fff;
            border-radius: 12px;
            padding: 22px 24px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .breakdown-card h5 {
            font-size: 13px;
            font-weight: 600;
            color: #1a237e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e8ecff;
        }
        .b-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 13px;
            border-bottom: 1px dashed #f0f0f0;
        }
        .b-row span:first-child { color: #666; }
        .b-row span:last-child  { font-weight: 600; }
        .b-row.total-row {
            border-top: 2px solid #e8ecff;
            border-bottom: none;
            padding-top: 12px;
            margin-top: 6px;
        }
        .b-row.total-row span { font-weight: 700; color: #1a237e; font-size: 14px; }

        /* ── Days stats ───────────────────────────────── */
        .days-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-bottom: 24px;
        }
        .day-box {
            background: #fff;
            border-radius: 12px;
            padding: 16px 12px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .day-box .num {
            font-size: 28px;
            font-weight: 700;
            line-height: 1;
        }
        .day-box .lbl {
            font-size: 11px;
            color: #888;
            margin-top: 4px;
        }

        /* ── Pay history ──────────────────────────────── */
        .pay-history-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
        }
        .pay-hist-box {
            background: #f5f7ff;
            border-radius: 10px;
            padding: 16px;
            border-top: 4px solid #1a237e;
        }
        .pay-hist-box .ph-month {
            font-size: 12px;
            font-weight: 600;
            color: #1a237e;
            margin-bottom: 10px;
        }
        .pay-hist-box .ph-net {
            font-size: 20px;
            font-weight: 700;
            color: #1a237e;
        }
        .pay-hist-box .ph-row {
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: #777;
            margin-top: 4px;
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
        }

        @media (max-width: 768px) {
            .tracker-hero   { flex-direction: column; gap: 20px; text-align: center; }
            .tracker-hero .right-info { text-align: center; }
            .breakdown-grid { grid-template-columns: 1fr; }
            .days-strip     { grid-template-columns: repeat(2,1fr); }
            .pay-history-grid { grid-template-columns: 1fr; }
            .tracker-hero .amount { font-size: 32px; }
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
            <li><a href="my_attendance.php"><span class="menu-icon">📆</span>
                <?php echo $isAdmin ? 'Attendance View' : 'My Attendance'; ?>
            </a></li>
            <li><a href="my_payslip_tracker.php" class="active"><span class="menu-icon">📊</span>
                <?php echo $isAdmin ? 'Pay Tracker' : 'Live Pay Tracker'; ?>
            </a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="topbar">
            <h3>📊 <?php echo $isAdmin ? 'Live Pay Tracker' : 'My Live Pay Tracker'; ?></h3>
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

            <!-- Admin: Employee Selector -->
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
                </div>
            </form>
            <?php endif; ?>

            <?php if (!$viewEmpId): ?>
                <div class="alert alert-info">ℹ️ Please select an employee to view the pay tracker.</div>

            <?php elseif (!$empData): ?>
                <div class="alert alert-warning">
                    ⚠️ No salary structure found for this employee.
                    <?php if ($isAdmin): ?>
                        <a href="../modules/salary.php" style="color:#e65100;font-weight:600;">
                            Add salary structure →
                        </a>
                    <?php endif; ?>
                </div>

            <?php else: ?>

            <!-- Hero: Estimated Net Pay -->
            <div class="tracker-hero">
                <div>
                    <div class="label">📊 Estimated Net Pay — <?php echo date('F Y'); ?></div>
                    <div class="amount">
                        ₹<?php echo number_format($estimate['netEstimate']); ?>
                    </div>
                    <div class="sub">
                        Based on <?php echo $estimate['daysPresent']; ?> days attended
                        &nbsp;|&nbsp;
                        <span class="source-badge source-<?php echo $estimate['source']; ?>">
                            <?php echo $estimate['source'] === 'actual'
                                ? '✅ Actual Data' : '⚡ Projected'; ?>
                        </span>
                    </div>
                </div>
                <div class="right-info">
                    <div class="month-badge">📅 <?php echo date('F Y'); ?></div>
                    <div style="font-size:13px;opacity:0.8;">
                        <?php echo htmlspecialchars($empData['EMP_NAME']); ?>
                    </div>
                    <div style="font-size:12px;opacity:0.65;margin-top:3px;">
                        <?php echo htmlspecialchars($empData['DESIGNATION']); ?> &bull;
                        <?php echo htmlspecialchars($empData['DEPT_NAME']); ?>
                    </div>
                    <div style="margin-top:10px;font-size:12px;opacity:0.75;">
                        Full Month Gross:
                        <strong>₹<?php echo number_format($estimate['projectedGross']); ?></strong>
                    </div>
                </div>
            </div>

            <!-- Month Progress Bar -->
            <div class="progress-section">
                <h4>📅 Month Progress — Day <?php echo $todayDay; ?> of <?php echo $daysInMonth; ?></h4>
                <div class="progress-bar-wrap">
                    <div class="progress-bar-fill"
                         style="width:<?php echo $estimate['progressPct']; ?>%;">
                    </div>
                </div>
                <div class="progress-labels">
                    <span>🗓️ <?php echo $todayDay; ?> days elapsed</span>
                    <span><?php echo $estimate['progressPct']; ?>% of working days attended</span>
                    <span><?php echo $daysInMonth - $todayDay; ?> days remaining 🏁</span>
                </div>
            </div>

            <!-- Days Stats Strip -->
            <div class="days-strip">
                <div class="day-box">
                    <div class="num" style="color:#1a237e;">
                        <?php echo $totalWorkDays; ?>
                    </div>
                    <div class="lbl">📋 Total Working Days</div>
                </div>
                <div class="day-box">
                    <div class="num" style="color:#2e7d32;">
                        <?php echo $estimate['daysPresent']; ?>
                    </div>
                    <div class="lbl">✅ Days Present</div>
                </div>
                <div class="day-box">
                    <div class="num" style="color:#e65100;">
                        <?php echo $estimate['otHrs']; ?>
                    </div>
                    <div class="lbl">⏱️ OT Hours</div>
                </div>
                <div class="day-box">
                    <div class="num" style="color:#6a1b9a;">
                        ₹<?php echo number_format($estimate['otPay']); ?>
                    </div>
                    <div class="lbl">💜 OT Earnings</div>
                </div>
            </div>

            <!-- Earnings + Deductions Breakdown -->
            <div class="breakdown-grid">

                <!-- Earnings -->
                <div class="breakdown-card">
                    <h5>💰 Earnings Breakdown</h5>
                    <div class="b-row">
                        <span>Basic Salary</span>
                        <span>₹<?php echo number_format($estimate['basic']); ?></span>
                    </div>
                    <div class="b-row">
                        <span>HRA (<?php echo $empData['HRA_PCT']; ?>%)</span>
                        <span>₹<?php echo number_format($estimate['hra']); ?></span>
                    </div>
                    <div class="b-row">
                        <span>DA (<?php echo $empData['DA_PCT']; ?>%)</span>
                        <span>₹<?php echo number_format($estimate['da']); ?></span>
                    </div>
                    <div class="b-row">
                        <span>Transport Allowance</span>
                        <span>₹<?php echo number_format($estimate['ta']); ?></span>
                    </div>
                    <div class="b-row">
                        <span>Overtime Pay</span>
                        <span>₹<?php echo number_format($estimate['otPay']); ?></span>
                    </div>
                    <div class="b-row total-row">
                        <span>Estimated Gross</span>
                        <span>₹<?php echo number_format($estimate['earnedGross']); ?></span>
                    </div>
                </div>

                <!-- Deductions -->
                <div class="breakdown-card">
                    <h5>📉 Deductions Breakdown</h5>
                    <div class="b-row">
                        <span>PF (<?php echo $estimate['pfPct']; ?>%)</span>
                        <span style="color:#c62828;">
                            - ₹<?php echo number_format($estimate['pfAmt']); ?>
                        </span>
                    </div>
                    <div class="b-row">
                        <span>Income Tax (<?php echo $estimate['taxPct']; ?>%)</span>
                        <span style="color:#c62828;">
                            - ₹<?php echo number_format($estimate['taxAmt']); ?>
                        </span>
                    </div>
                    <div class="b-row">
                        <span>Other Deductions</span>
                        <span style="color:#c62828;">
                            - ₹<?php echo number_format($estimate['otherDed']); ?>
                        </span>
                    </div>
                    <div class="b-row total-row">
                        <span>Total Deductions</span>
                        <span style="color:#c62828;">
                            ₹<?php echo number_format($estimate['totalDed']); ?>
                        </span>
                    </div>

                    <!-- Net Pay highlight -->
                    <div style="margin-top:16px;background:#e8eaf6;border-radius:10px;
                                padding:14px 16px;text-align:center;">
                        <div style="font-size:12px;color:#1a237e;font-weight:500;">
                            🏠 Estimated Take-Home
                        </div>
                        <div style="font-size:26px;font-weight:700;color:#1a237e;margin-top:4px;">
                            ₹<?php echo number_format($estimate['netEstimate']); ?>
                        </div>
                        <?php if ($estimate['source'] === 'estimated'): ?>
                        <div style="font-size:11px;color:#888;margin-top:4px;">
                            ⚡ Projection based on current attendance pace
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Past 3 Months -->
            <?php if (!empty($payHistory)): ?>
            <div class="table-card">
                <div class="table-header">
                    <h4>🕐 Recent Payroll History</h4>
                    <a href="../modules/payslip.php" class="btn btn-secondary btn-sm">View All →</a>
                </div>
                <div style="padding:18px 22px;">
                    <div class="pay-history-grid">
                        <?php foreach ($payHistory as $ph): ?>
                        <div class="pay-hist-box">
                            <div class="ph-month">📅 <?php echo $ph['MON']; ?></div>
                            <div class="ph-net">
                                ₹<?php echo number_format($ph['NET_PAY']); ?>
                            </div>
                            <div class="ph-row">
                                <span>Gross</span>
                                <span>₹<?php echo number_format($ph['GROSS_SALARY']); ?></span>
                            </div>
                            <div class="ph-row">
                                <span>Deductions</span>
                                <span style="color:#c62828;">
                                    -₹<?php echo number_format($ph['TOTAL_DEDUCTIONS']); ?>
                                </span>
                            </div>
                            <div style="margin-top:8px;">
                                <span class="badge <?php echo $ph['PAY_STATUS']=='Paid'
                                    ? 'badge-success' : 'badge-warning'; ?>">
                                    <?php echo $ph['PAY_STATUS']; ?>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../index.php");
    exit();
}
require_once '../config/db_connect.php';

// ── Role helpers ──────────────────────────────────────────────
$isAdmin      = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
$sessionEmpId = $_SESSION['emp_id'] ?? null;

$payslip = null;
$error   = "";

// ── Employee dropdown (admin only) ────────────────────────────
$employees = [];
if ($isAdmin) {
    $emp_stmt = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE
                 WHERE emp_status = 'Active' ORDER BY emp_name");
    oci_execute($emp_stmt);
    while ($row = oci_fetch_assoc($emp_stmt)) {
        $employees[] = $row;
    }
}

// ── Payroll months dropdown ───────────────────────────────────
if ($isAdmin) {
    $months_stmt = oci_parse($conn,
        "SELECT TO_CHAR(pay_month,'Mon-YYYY') AS pay_month_str,
                TO_CHAR(pay_month,'YYYY-MM') AS pay_month_val
         FROM PAYROLL
         GROUP BY TO_CHAR(pay_month,'Mon-YYYY'), TO_CHAR(pay_month,'YYYY-MM'), TRUNC(pay_month, 'MM')
         ORDER BY TRUNC(pay_month, 'MM') DESC");
    oci_execute($months_stmt);
} else {
    $months_stmt = oci_parse($conn,
        "SELECT TO_CHAR(pay_month,'Mon-YYYY') AS pay_month_str,
                TO_CHAR(pay_month,'YYYY-MM') AS pay_month_val
         FROM PAYROLL
         WHERE emp_id = :emp_id
         GROUP BY TO_CHAR(pay_month,'Mon-YYYY'), TO_CHAR(pay_month,'YYYY-MM'), TRUNC(pay_month, 'MM')
         ORDER BY TRUNC(pay_month, 'MM') DESC");
    oci_bind_by_name($months_stmt, ':emp_id', $sessionEmpId);
    oci_execute($months_stmt);
}
$months = [];
while ($row = oci_fetch_assoc($months_stmt)) {
    $months[] = [
        'STR' => $row['PAY_MONTH_STR'],
        'VAL' => $row['PAY_MONTH_VAL']
    ];
}

// ── Generate payslip ──────────────────────────────────────────
if (isset($_POST['generate']) || (isset($_GET['emp_id']) && isset($_GET['month']))) {

    if (isset($_GET['emp_id'])) {
        $emp_id = trim($_GET['emp_id']);
        $pay_month = trim($_GET['month']); // Format YYYY-MM

        if (!$isAdmin && $emp_id != $sessionEmpId) {
            $error = "Access denied. You can only view your own payslip.";
            goto render;
        }
    } else {
        if (!$isAdmin) {
            $emp_id = $sessionEmpId;
        } else {
            $emp_id = trim($_POST['emp_id']);
        }
        $pay_month = trim($_POST['pay_month']);
    }

    $sql = "SELECT TO_CHAR(p.pay_month, 'YYYY-MM-DD') AS PAY_MONTH_RAW, 
            p.gross_salary, p.total_deductions, p.net_pay, p.pay_status,
            e.emp_id, e.emp_name, e.designation, e.email,
            TO_CHAR(e.doj,'DD-Mon-YYYY') AS doj,
            d.dept_name, d.location,
            s.basic_salary, s.hra_pct, s.da_pct, s.ta_fixed,
            NVL(ROUND(s.basic_salary * s.hra_pct / 100), 0) AS hra_amt,
            NVL(ROUND(s.basic_salary * s.da_pct  / 100), 0) AS da_amt,
            NVL(ded.pf_pct, 12) AS pf_pct, 
            NVL(ded.tax_pct, 10) AS tax_pct, 
            NVL(ded.other_deductions, 0) AS other_ded_amt,
            NVL(ROUND(s.basic_salary * ded.pf_pct  / 100), 0) AS pf_amt,
            NVL(ROUND(p.gross_salary * ded.tax_pct / 100), 0) AS tax_amt,
            NVL(a.days_present, 0) AS days_present, 
            NVL(a.days_absent, 0) AS days_absent, 
            NVL(a.overtime_hrs, 0) AS overtime_hrs,
            NVL(ROUND(a.overtime_hrs * (s.basic_salary / 26 / 8)), 0) AS overtime_pay
            FROM PAYROLL p
            JOIN EMPLOYEE e         ON p.emp_id  = e.emp_id
            JOIN DEPARTMENT d       ON e.dept_id = d.dept_id
            JOIN SALARY_STRUCTURE s ON p.emp_id  = s.emp_id
            LEFT JOIN DEDUCTIONS ded ON ded.emp_id = e.emp_id
                AND TRUNC(ded.ded_month,'MM') = TRUNC(p.pay_month,'MM')
            LEFT JOIN ATTENDANCE a   ON a.emp_id  = e.emp_id
                AND TRUNC(a.att_month,'MM') = TRUNC(p.pay_month,'MM')
            WHERE p.emp_id = :emp_id AND TO_CHAR(p.pay_month,'YYYY-MM') = :pay_month";

    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':emp_id',    $emp_id);
    oci_bind_by_name($stmt, ':pay_month', $pay_month);
    oci_execute($stmt);
    $payslip = oci_fetch_assoc($stmt);

    if (!$payslip) {
        $error = "No payroll record found for the selected month ($pay_month).";
    }
}

render:
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payslip - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .payslip-wrap {
            max-width: 820px;
            margin: 0 auto;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.12);
            overflow: hidden;
            border: 1px solid #e0e6ed;
        }
        .ps-header {
            background: linear-gradient(135deg, #1a237e, #283593);
            color: #fff;
            padding: 40px 45px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }
        .ps-header::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0; right: 0;
            height: 4px;
            background: rgba(255,255,255,0.1);
        }
        .ps-company h2 { font-size: 26px; font-weight: 800; letter-spacing: -0.5px; }
        .ps-company p { font-size: 14px; opacity: 0.8; margin-top: 5px; }
        .ps-title { text-align: right; }
        .ps-title h3 { font-size: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; }
        .ps-title p { font-size: 14px; opacity: 0.8; margin-top: 4px; }

        .ps-emp-info {
            background: #f8f9fc;
            padding: 25px 45px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            border-bottom: 2px solid #edf2f7;
        }
        .info-item label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        .info-item p { font-size: 14px; font-weight: 600; color: #2d3748; }

        .ps-body {
            padding: 35px 45px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
        }
        .ps-section h5 {
            font-size: 14px;
            font-weight: 700;
            color: #1a237e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
        }
        .ps-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            font-size: 14px;
            color: #4a5568;
            border-bottom: 1px dashed #e2e8f0;
        }
        .ps-row span:last-child { font-weight: 600; color: #2d3748; }
        .ps-row.total {
            border-top: 2px solid #edf2f7;
            border-bottom: none;
            margin-top: 10px;
            padding-top: 15px;
            color: #1a237e;
        }
        .ps-row.total span { font-weight: 800; font-size: 16px; }

        .ps-attendance {
            margin: 0 45px 30px;
            background: #f1f5f9;
            border-radius: 12px;
            padding: 20px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        .att-box { text-align: center; }
        .att-box .num { font-size: 24px; font-weight: 800; color: #1a237e; }
        .att-box .lbl { font-size: 12px; color: #718096; font-weight: 600; margin-top: 2px; }

        .ps-footer {
            background: #1a237e;
            color: #fff;
            padding: 30px 45px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .ps-footer .net-label { font-size: 14px; opacity: 0.8; }
        .ps-footer .net-amount { font-size: 32px; font-weight: 800; letter-spacing: -0.5px; }
        .status-badge {
            background: rgba(255,255,255,0.2);
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .search-card {
            background: #fff;
            border-radius: 12px;
            padding: 25px 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 30px;
            border: 1px solid #edf2f7;
        }

        @media print {
            .sidebar, .topbar, .search-card, .no-print, .btn { display: none !important; }
            .main-content { margin-left: 0 !important; width: 100% !important; }
            .content { padding: 0 !important; }
            .payslip-wrap { box-shadow: none; border: 1px solid #eee; margin: 0; width: 100%; }
            body { background: #fff; }
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="sidebar">
        <div class="sidebar-header">
            <div style="font-size:28px;">💼</div>
            <h2>Payroll System</h2>
            <p>Management Portal</p>
        </div>
        <ul class="sidebar-menu">
            <li><a href="<?php echo $isAdmin ? '../dashboard.php' : '../employee_dashboard.php'; ?>"><span class="menu-icon">🏠</span> Dashboard</a></li>
            <?php if ($isAdmin): ?>
            <li><a href="employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="../pages/dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            <?php endif; ?>
            <li><a href="payslip.php" class="active"><span class="menu-icon">🧾</span>
                <?php echo $isAdmin ? 'Payslip' : 'My Payslip'; ?>
            </a></li>
            <li><a href="../pages/my_attendance.php"><span class="menu-icon">📆</span>
                <?php echo $isAdmin ? 'Attendance View' : 'My Attendance'; ?>
            </a></li>
            <li><a href="../pages/my_payslip_tracker.php"><span class="menu-icon">📊</span>
                <?php echo $isAdmin ? 'Pay Tracker' : 'Live Pay Tracker'; ?>
            </a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>
    <div class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <h3>🧾 <?php echo $isAdmin ? 'Payslip' : 'My Payslip'; ?></h3>
            <div class="topbar-right">
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'] ?? 'U', 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;">
                            <?php echo htmlspecialchars($_SESSION['user'] ?? 'User'); ?>
                        </div>
                        <span class="badge <?php echo $isAdmin ? 'badge-info' : 'badge-success'; ?>" style="font-size:10px; padding:2px 8px;">
                            <?php echo $isAdmin ? '🔑 Admin' : '👤 Employee'; ?>
                        </span>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>
        <div class="content">
            <?php if ($error): ?><div class="alert alert-danger">❌ <?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <div class="search-card no-print">
                <form method="POST" action="">
                    <div class="form-row">
                        <?php if ($isAdmin): ?>
                        <div class="form-group">
                            <label>Employee</label>
                            <select name="emp_id" required>
                                <option value="">-- Select --</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?php echo $emp['EMP_ID']; ?>" <?php echo (isset($emp_id) && $emp_id == $emp['EMP_ID']) ? 'selected' : ''; ?>>#<?php echo $emp['EMP_ID']; ?> - <?php echo $emp['EMP_NAME']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="form-group">
                            <label>Month</label>
                            <select name="pay_month" required>
                                <option value="">-- Select --</option>
                                <?php foreach ($months as $m): ?>
                                    <option value="<?php echo $m['VAL']; ?>" <?php echo (isset($pay_month) && $pay_month == $m['VAL']) ? 'selected' : ''; ?>><?php echo $m['STR']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="generate" class="btn btn-primary">Generate</button>
                </form>
            </div>

            <?php if ($payslip): ?>
            <div class="no-print" style="margin-bottom:16px;"><button onclick="window.print()" class="btn btn-success">Print Payslip</button></div>
            <div class="payslip-wrap">
                <div class="ps-header">
                    <div><h2>💼 ABC Corp</h2><p>Bangalore, India</p></div>
                    <div class="ps-title"><h3>Salary Slip</h3><p><?php echo date('F Y', strtotime($payslip['PAY_MONTH_RAW'])); ?></p></div>
                </div>
                <div class="ps-emp-info">
                    <div class="info-item"><label>ID</label><p>#<?php echo $payslip['EMP_ID']; ?></p></div>
                    <div class="info-item"><label>Name</label><p><?php echo $payslip['EMP_NAME']; ?></p></div>
                    <div class="info-item"><label>Dept</label><p><?php echo $payslip['DEPT_NAME']; ?></p></div>
                    <div class="info-item"><label>Status</label><p><?php echo $payslip['PAY_STATUS']; ?></p></div>
                </div>
                <div class="ps-attendance">
                    <div class="att-box"><div class="num"><?php echo $payslip['DAYS_PRESENT']; ?></div><div class="lbl">Present</div></div>
                    <div class="att-box"><div class="num"><?php echo $payslip['DAYS_ABSENT']; ?></div><div class="lbl">Absent</div></div>
                </div>
                <div class="ps-body">
                    <div class="ps-section">
                        <h5>Earnings</h5>
                        <div class="ps-row"><span>Basic Salary</span><span>₹<?php echo number_format($payslip['BASIC_SALARY']); ?></span></div>
                        <div class="ps-row"><span>HRA (<?php echo $payslip['HRA_PCT']; ?>%)</span><span>₹<?php echo number_format($payslip['HRA_AMT']); ?></span></div>
                        <div class="ps-row"><span>DA (<?php echo $payslip['DA_PCT']; ?>%)</span><span>₹<?php echo number_format($payslip['DA_AMT']); ?></span></div>
                        <div class="ps-row"><span>TA (Fixed)</span><span>₹<?php echo number_format($payslip['TA_FIXED']); ?></span></div>
                        <div class="ps-row"><span>Overtime Pay</span><span>₹<?php echo number_format($payslip['OVERTIME_PAY']); ?></span></div>
                        <div class="ps-row total"><span>Gross Earnings</span><span>₹<?php echo number_format($payslip['GROSS_SALARY']); ?></span></div>
                    </div>
                    <div class="ps-section">
                        <h5>Deductions</h5>
                        <div class="ps-row"><span>PF (<?php echo $payslip['PF_PCT']; ?>%)</span><span>-₹<?php echo number_format($payslip['PF_AMT']); ?></span></div>
                        <div class="ps-row"><span>Income Tax (<?php echo $payslip['TAX_PCT']; ?>%)</span><span>-₹<?php echo number_format($payslip['TAX_AMT']); ?></span></div>
                        <div class="ps-row"><span>Other Deductions</span><span>-₹<?php echo number_format($payslip['OTHER_DED_AMT']); ?></span></div>
                        <div class="ps-row total"><span>Total Deductions</span><span>₹<?php echo number_format($payslip['TOTAL_DEDUCTIONS']); ?></span></div>
                    </div>
                </div>
                <div class="ps-footer">
                    <div>
                        <div class="net-label">Net Take Home Pay</div>
                        <div class="net-amount">₹<?php echo number_format($payslip['NET_PAY']); ?></div>
                    </div>
                    <div class="status-badge">✅ <?php echo $payslip['PAY_STATUS']; ?></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
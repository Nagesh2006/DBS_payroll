<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../index.php");
    exit();
}

// ── Block employees — admin only page ────────────────────────
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) {
    header("Location: ../pages/payslip.php");
    exit();
}

require_once '../config/db_connect.php';
require_once 'sync_helper.php';

$success = $_SESSION['success'] ?? "";
$error = $_SESSION['error'] ?? "";
unset($_SESSION['success'], $_SESSION['error']);

// =====================
// PROCESS PAYROLL
// =====================
if (isset($_POST['process_payroll'])) {
    $emp_id = trim($_POST['emp_id']);
    $pay_month = trim($_POST['pay_month']) . '-01'; // Ensure proper date format

    // 1. SYNC ATTENDANCE FIRST
    sync_daily_to_monthly($conn, $pay_month, $emp_id);

    // 2. DUPLICATE CHECK
    $check_sql = "SELECT COUNT(*) AS cnt FROM PAYROLL 
                  WHERE emp_id = :eid 
                  AND TRUNC(pay_month, 'MM') = TRUNC(TO_DATE(:pmonth, 'YYYY-MM-DD'), 'MM')";
    $check_stmt = oci_parse($conn, $check_sql);
    oci_bind_by_name($check_stmt, ':eid', $emp_id);
    oci_bind_by_name($check_stmt, ':pmonth', $pay_month);
    oci_execute($check_stmt);
    $check_row = oci_fetch_assoc($check_stmt);

    if ($check_row['CNT'] > 0) {
        $_SESSION['error'] = "❌ Payroll has already been processed for this employee for the selected month!";
    } else {
        // 3. PROCESS VIA PROCEDURE
        $sql = "BEGIN PROC_CALCULATE_PAYROLL(:emp_id, TO_DATE(:pay_month,'YYYY-MM-DD')); END;";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':emp_id', $emp_id);
        oci_bind_by_name($stmt, ':pay_month', $pay_month);

        if (oci_execute($stmt)) {
            $_SESSION['success'] = "✅ Payroll processed successfully!";
        } else {
            $e = oci_error($stmt);
            $_SESSION['error'] = "Failed: " . $e['message'];
        }
    }
    header("Location: payroll.php");
    exit();
}

// =====================
// BULK PROCESS PAYROLL
// =====================
if (isset($_POST['bulk_process'])) {
    $pay_month = trim($_POST['bulk_month']) . '-01';

    // 1. SYNC ALL ATTENDANCE FOR THE MONTH
    sync_daily_to_monthly($conn, $pay_month);

    // 2. RUN BULK
    $sql = "BEGIN PROC_BULK_PAYROLL(TO_DATE(:pay_month,'YYYY-MM-DD')); END;";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':pay_month', $pay_month);

    if (oci_execute($stmt)) {
        $_SESSION['success'] = "🚀 Bulk payroll processing complete!";
    } else {
        $e = oci_error($stmt);
        $_SESSION['error'] = "Bulk processing failed: " . $e['message'];
    }
    header("Location: payroll.php");
    exit();
}

// =====================
// DELETE PAYROLL
// =====================
if (isset($_GET['delete_emp'])) {
    $del_emp = $_GET['delete_emp'];
    $del_month = $_GET['month']; // format: YYYY-MM

    $del_sql = "DELETE FROM PAYROLL 
                WHERE emp_id = :eid 
                AND TO_CHAR(pay_month, 'YYYY-MM') = :mth";

    $del = oci_parse($conn, $del_sql);
    oci_bind_by_name($del, ':eid', $del_emp);
    oci_bind_by_name($del, ':mth', $del_month);

    if (oci_execute($del)) {
        $_SESSION['success'] = "🗑️ Payroll record deleted! You can now re-process it.";
    } else {
        $_SESSION['error'] = "Failed to delete payroll.";
    }
    header("Location: payroll.php");
    exit();
}

// Fetch employees for dropdown
$emp_stmt = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE
             WHERE emp_status = 'Active' ORDER BY emp_name");
oci_execute($emp_stmt);
$employees = [];
while ($row = oci_fetch_assoc($emp_stmt)) {
    $employees[] = $row;
}

// =====================
// FILTERING LOGIC
// =====================
$search_name = isset($_GET['search_name']) ? trim($_GET['search_name']) : "";
$search_dept = isset($_GET['search_dept']) ? trim($_GET['search_dept']) : "";

$sql = "SELECT e.emp_id, e.emp_name,
    d.dept_name, TO_CHAR(p.pay_month,'Mon-YYYY') AS display_month,
    TO_CHAR(p.pay_month,'YYYY-MM') AS link_month,
    p.gross_salary, p.total_deductions, p.net_pay, p.pay_status
    FROM PAYROLL p
    JOIN EMPLOYEE e ON p.emp_id = e.emp_id
    JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    WHERE 1=1";

if (!empty($search_name)) {
    $sql .= " AND UPPER(e.emp_name) LIKE UPPER(:s_name)";
}
if (!empty($search_dept)) {
    $sql .= " AND e.dept_id = :s_dept";
}
$sql .= " ORDER BY p.pay_month DESC, e.emp_name";

$pay_stmt = oci_parse($conn, $sql);
if (!empty($search_name)) {
    $s_name_param = "%$search_name%";
    oci_bind_by_name($pay_stmt, ':s_name', $s_name_param);
}
if (!empty($search_dept)) {
    oci_bind_by_name($pay_stmt, ':s_dept', $search_dept);
}
oci_execute($pay_stmt);

// Summary stats
$stats = oci_parse($conn, "SELECT COUNT(*) AS total,
    NVL(SUM(gross_salary),0) AS total_gross,
    NVL(SUM(total_deductions),0) AS total_ded,
    NVL(SUM(net_pay),0) AS total_net
    FROM PAYROLL");
oci_execute($stats);
$stats_row = oci_fetch_assoc($stats);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .process-card {
            background: linear-gradient(135deg, #1a237e, #283593);
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 24px;
            color: #fff;
        }

        .process-card h4 {
            color: #fff;
            font-size: 16px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .process-card .form-group label {
            color: rgba(255, 255, 255, 0.85);
        }

        .process-card .form-group input,
        .process-card .form-group select {
            background: rgba(255, 255, 255, 0.12);
            border: 1.5px solid rgba(255, 255, 255, 0.25);
            color: #fff;
            border-radius: 8px;
        }

        .process-card select option {
            background: #1a237e;
            color: #fff;
        }

        .btn-process {
            background: #fff;
            color: #1a237e;
            font-weight: 600;
            padding: 12px 28px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-process:hover {
            background: #e8eaf6;
            transform: translateY(-1px);
        }

        .summary-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 28px;
        }

        .summary-box {
            background: #fff;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: transform 0.3s;
        }

        .summary-box:hover {
            transform: translateY(-5px);
        }

        .summary-box .icon-box {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .summary-box .details h3 {
            margin: 0;
            font-size: 24px;
            color: #1a237e;
            font-weight: 700;
            line-height: 1.2;
        }

        .summary-box .details p {
            margin: 2px 0 0;
            font-size: 11px;
            color: #888;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .box-blue {
            background: rgba(26, 35, 126, 0.08);
            color: #1a237e;
        }

        .box-green {
            background: rgba(76, 175, 80, 0.08);
            color: #2e7d32;
        }

        .box-red {
            background: rgba(198, 40, 40, 0.08);
            color: #c62828;
        }

        .box-gold {
            background: rgba(255, 160, 0, 0.08);
            color: #ff8f00;
        }
    </style>
</head>

<body>
    <div class="wrapper">
        <div class="sidebar">
            <div class="sidebar-header">
                <div style="font-size:28px;">💼</div>
                <h2>Payroll System</h2>
            </div>
            <ul class="sidebar-menu">
                <li><a href="../dashboard.php"><span class="menu-icon">🏠</span> Dashboard</a></li>
                <li><a href="employees.php"><span class="menu-icon">👥</span> Employees</a></li>
                <li><a href="departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
                <li><a href="attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
                <li><a href="daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
                <li><a href="salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
                <li><a href="payroll.php" class="active"><span class="menu-icon">📊</span> Payroll</a></li>
                <li><a href="payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
                <li><a href="reports.php"><span class="menu-icon">📈</span> Reports</a></li>
                <li><a href="../pages/my_attendance.php"><span class="menu-icon">📆</span> Attendance View</a></li>
                <li><a href="../pages/dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            </ul>
        </div>

        <div class="main-content">
            <div class="topbar">
                <h3>📊 Payroll Management</h3>
                <div class="topbar-right">
                    <div class="user-info">
                        <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['user'], 0, 1)); ?></div>
                        <div>
                            <div style="font-weight:500;"><?php echo htmlspecialchars($_SESSION['user']); ?></div>
                            <div style="font-size:11px;color:#888;">🔑 Admin</div>
                        </div>
                    </div>
                    <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
                </div>
            </div>

            <div class="content">
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>

                <div class="summary-strip">
                    <div class="summary-box">
                        <div class="icon-box box-blue">📋</div>
                        <div class="details">
                            <h3><?php echo $stats_row['TOTAL']; ?></h3>
                            <p>Total Records</p>
                        </div>
                    </div>
                    <div class="summary-box">
                        <div class="icon-box box-gold">💰</div>
                        <div class="details">
                            <h3>₹<?php echo number_format($stats_row['TOTAL_GROSS'] / 1000, 1); ?>K</h3>
                            <p>Total Gross</p>
                        </div>
                    </div>
                    <div class="summary-box">
                        <div class="icon-box box-red">➖</div>
                        <div class="details">
                            <h3>₹<?php echo number_format($stats_row['TOTAL_DED'] / 1000, 1); ?>K</h3>
                            <p>Total Deductions</p>
                        </div>
                    </div>
                    <div class="summary-box">
                        <div class="icon-box box-green">✅</div>
                        <div class="details">
                            <h3>₹<?php echo number_format($stats_row['TOTAL_NET'] / 1000, 1); ?>K</h3>
                            <p>Net Payout</p>
                        </div>
                    </div>
                </div>

                <div class="process-card" style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
                    <div>
                        <h4>⚙️ Process Single Payroll</h4>
                        <form method="POST" action="">
                            <div class="form-group">
                                <label>Select Employee</label>
                                <select name="emp_id" required>
                                    <option value="">-- Select --</option>
                                    <?php foreach ($employees as $emp): ?>
                                        <option value="<?php echo $emp['EMP_ID']; ?>">#<?php echo $emp['EMP_ID']; ?> -
                                            <?php echo htmlspecialchars($emp['EMP_NAME']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Month</label>
                                <input type="month" name="pay_month" required>
                            </div>
                            <button type="submit" name="process_payroll" class="btn-process"
                                style="width:100%; justify-content:center;">⚙️ Process Single</button>
                        </form>
                    </div>
                    <div style="border-left: 1px solid rgba(255,255,255,0.2); padding-left: 24px;">
                        <h4>🚀 Run Bulk Payroll </h4>
                        <p style="font-size:12px; opacity:0.8; margin-bottom:15px;">Automatically sync attendance and
                            generate payroll for all active employees.</p>
                        <form method="POST" action="">
                            <div class="form-group">
                                <label>Select Month</label>
                                <input type="month" name="bulk_month" required>
                            </div>
                            <button type="submit" name="bulk_process" class="btn-process"
                                style="width:100%; justify-content:center; background:#4caf50; color:#fff;">🚀 Run Bulk
                                Process</button>
                        </form>
                    </div>
                </div>

                <!-- Search & Filter Bar -->
                <div class="table-card"
                    style="margin-bottom:20px; padding:20px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                    <form method="GET" action="" style="display:flex; gap:15px; align-items:flex-end; flex-wrap:wrap;">
                        <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                            <label
                                style="margin-bottom:8px; display:block; font-size:13px; font-weight:600; color:#1a237e;">🔍
                                Search Name</label>
                            <input type="text" name="search_name" value="<?php echo htmlspecialchars($search_name); ?>"
                                placeholder="Enter employee name...">
                        </div>
                        <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                            <label
                                style="margin-bottom:8px; display:block; font-size:13px; font-weight:600; color:#1a237e;">🏢
                                Department</label>
                            <select name="search_dept">
                                <option value="">-- All Departments --</option>
                                <?php
                                $d_stmt = oci_parse($conn, "SELECT dept_id, dept_name FROM DEPARTMENT ORDER BY dept_name");
                                oci_execute($d_stmt);
                                while ($d = oci_fetch_assoc($d_stmt)): ?>
                                    <option value="<?php echo $d['DEPT_ID']; ?>" <?php echo $search_dept == $d['DEPT_ID'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($d['DEPT_NAME']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div style="display:flex; gap:10px;">
                            <button type="submit" class="btn btn-primary" style="padding:10px 25px;">Filter</button>
                            <a href="payroll.php" class="btn btn-secondary"
                                style="text-decoration:none; display:inline-block; padding:10px 15px; line-height:22px;">Clear</a>
                        </div>
                    </form>
                </div>

                <div class="table-card">
                    <div class="table-header">
                        <h4>📋 All Payroll Records</h4>
                    </div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th>Month</th>
                                    <th>Gross Salary</th>
                                    <th>Deductions</th>
                                    <th>Net Pay</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = oci_fetch_assoc($pay_stmt)): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($row['EMP_NAME']); ?></strong><br><small
                                                style="color:#aaa;">#<?php echo $row['EMP_ID']; ?></small></td>
                                        <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                        <td><span class="badge badge-info"><?php echo $row['DISPLAY_MONTH']; ?></span></td>
                                        <td>₹<?php echo number_format($row['GROSS_SALARY']); ?></td>
                                        <td style="color:#c62828;">-₹<?php echo number_format($row['TOTAL_DEDUCTIONS']); ?>
                                        </td>
                                        <td><strong
                                                style="color:#2e7d32;">₹<?php echo number_format($row['NET_PAY']); ?></strong>
                                        </td>
                                        <td><span class="badge badge-success"><?php echo $row['PAY_STATUS']; ?></span></td>
                                        <td style="display:flex;gap:6px;">
                                            <a href="payslip.php?emp_id=<?php echo $row['EMP_ID']; ?>&month=<?php echo $row['LINK_MONTH']; ?>"
                                                class="btn btn-primary btn-sm">🧾 Slip</a>
                                            <a href="?delete_emp=<?php echo $row['EMP_ID']; ?>&month=<?php echo $row['LINK_MONTH']; ?>"
                                                class="btn btn-danger btn-sm"
                                                onclick="return confirm('Delete this payroll?')">🗑️</a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
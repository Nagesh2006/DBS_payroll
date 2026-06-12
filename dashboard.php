<?php
session_start();

// Must be logged in
if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit();
}

// ADMIN ONLY — employees get redirected to their portal
if ($_SESSION['role'] !== 'admin') {
    header("Location: employee_dashboard.php");
    exit();
}

require_once 'config/db_connect.php'; // ✅ removed duplicate

// Total employees
$emp_result = oci_parse($conn, "SELECT COUNT(*) AS total FROM EMPLOYEE");
oci_execute($emp_result);
$emp_row = oci_fetch_assoc($emp_result);
$total_employees = $emp_row['TOTAL'] ?? 0;

// Total departments
$dept_result = oci_parse($conn, "SELECT COUNT(*) AS total FROM DEPARTMENT");
oci_execute($dept_result);
$dept_row = oci_fetch_assoc($dept_result);
$total_departments = $dept_row['TOTAL'] ?? 0;

// Total payroll processed this month
$pay_result = oci_parse($conn, "SELECT COUNT(*) AS total FROM PAYROLL WHERE TRUNC(pay_month, 'MM') = TRUNC(SYSDATE, 'MM')");
oci_execute($pay_result);
$pay_row = oci_fetch_assoc($pay_result);
$total_payroll = $pay_row['TOTAL'] ?? 0;

// Total net pay this month
$netpay_result = oci_parse($conn, "SELECT NVL(SUM(net_pay),0) AS total FROM PAYROLL WHERE TRUNC(pay_month, 'MM') = TRUNC(SYSDATE, 'MM')");
oci_execute($netpay_result);
$netpay_row = oci_fetch_assoc($netpay_result);
$total_netpay = $netpay_row['TOTAL'] ?? 0;

// ✅ Fixed: use subquery so ORDER BY runs before ROWNUM filter
$recent_result = oci_parse($conn,
    "SELECT * FROM (
        SELECT e.emp_id, e.emp_name, e.designation, d.dept_name, e.emp_status
        FROM EMPLOYEE e
        JOIN DEPARTMENT d ON e.dept_id = d.dept_id
        ORDER BY e.emp_id DESC
    ) WHERE ROWNUM <= 5");
oci_execute($recent_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Payroll System</title>
    <link rel="stylesheet" href="css/style.css">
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
            <li><a href="dashboard.php" class="active"><span class="menu-icon">🏠</span> Dashboard</a></li>
            <li><a href="modules/employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="modules/departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="modules/attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="modules/daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="modules/salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="modules/payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="modules/payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
            <li><a href="modules/reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="pages/dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            <li><a href="pages/my_attendance.php"><span class="menu-icon">📆</span> Attendance View</a></li>
            <li><a href="pages/my_payslip_tracker.php"><span class="menu-icon">📊</span> Pay Tracker</a></li>
        </ul>

        <div class="sidebar-footer"></div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">

        <!-- Top Bar -->
        <div class="topbar">
            <h3>Dashboard</h3>
            <div class="topbar-right">
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;">
                            <?php echo htmlspecialchars($_SESSION['user']); ?>
                        </div>
                        <div style="font-size:11px;color:#888;">
                            <?php echo htmlspecialchars($_SESSION['role']); /* ✅ fixed */ ?>
                        </div>
                    </div>
                </div>
                <a href="logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>

        <!-- Page Content -->
        <div class="content">

            <!-- Welcome Message -->
            <div class="alert alert-info" style="margin-bottom:24px;">
                👋 Welcome back, <strong><?php echo htmlspecialchars($_SESSION['user']); ?></strong>!
                Today is <?php echo date('l, d F Y'); ?>
            </div>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">👥</div>
                    <div class="stat-info">
                        <h3><?php echo $total_employees; ?></h3>
                        <p>Total Employees</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">🏢</div>
                    <div class="stat-info">
                        <h3><?php echo $total_departments; ?></h3>
                        <p>Departments</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange">📊</div>
                    <div class="stat-info">
                        <h3><?php echo $total_payroll; ?></h3>
                        <p>Payrolls This Month</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon purple">💰</div>
                    <div class="stat-info">
                        <h3>₹<?php echo number_format($total_netpay, 0); ?></h3>
                        <p>Net Pay This Month</p>
                    </div>
                </div>
            </div>

            <!-- Recent Employees Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>👥 Recent Employees</h4>
                    <a href="modules/employees.php" class="btn btn-primary btn-sm">View All</a>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Emp ID</th>
                                <th>Name</th>
                                <th>Designation</th>
                                <th>Department</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $found = false;
                            while ($row = oci_fetch_assoc($recent_result)):
                                $found = true;
                            ?>
                            <tr>
                                <td>#<?php echo (int)$row['EMP_ID']; ?></td>
                                <td><?php echo htmlspecialchars($row['EMP_NAME']); ?></td>
                                <td><?php echo htmlspecialchars($row['DESIGNATION']); ?></td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                <td>
                                    <span class="badge <?php echo $row['EMP_STATUS'] === 'Active' ? 'badge-success' : 'badge-danger'; ?>">
                                        <?php echo htmlspecialchars($row['EMP_STATUS']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>

                            <?php if (!$found): ?>
                            <tr>
                                <td colspan="5" style="text-align:center;color:#aaa;padding:30px;">
                                    No employees found.
                                    <a href="modules/employees.php">Add your first employee →</a>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="table-card">
                <div class="table-header">
                    <h4>⚡ Quick Actions</h4>
                </div>
                <div style="padding:20px;display:flex;gap:12px;flex-wrap:wrap;">
                    <a href="modules/employees.php" class="btn btn-primary">👥 Add Employee</a>
                    <a href="modules/daily_attendance.php" class="btn btn-success">📅 Mark Attendance</a>
                    <a href="modules/payroll.php" class="btn btn-warning">📊 Process Payroll</a>
                    <a href="modules/payslip.php" class="btn btn-secondary">🧾 View Payslip</a>
                    <a href="modules/reports.php" class="btn btn-secondary">📈 View Reports</a>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="js/main.js"></script>
</body>
</html>
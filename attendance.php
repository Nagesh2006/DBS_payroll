<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../index.php");
    exit();
}

$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) {
    header("Location: ../pages/payslip.php");
    exit();
}

require_once '../config/db_connect.php';
require_once 'sync_helper.php';

$success = "";
$error = "";

// Default filter month: Current month
$filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$filter_date = $filter_month . '-01';

// =====================
// SYNC SINGLE EMPLOYEE
// =====================
if (isset($_POST['sync_single'])) {
    $sync_emp_id = trim($_POST['sync_emp_id']);
    $sync_month_val = trim($_POST['sync_month_val']) . '-01';
    
    $synced = sync_daily_to_monthly($conn, $sync_month_val, $sync_emp_id);
    if ($synced > 0) {
        $success = "Successfully synced attendance for Employee #$sync_emp_id.";
    } else {
        $error = "No daily attendance records found for this employee to sync.";
    }
}

// =====================
// SYNC ALL EMPLOYEES FOR MONTH
// =====================
if (isset($_POST['sync_all'])) {
    $sync_month_val = trim($_POST['sync_month_val']) . '-01';
    
    $synced_count = sync_daily_to_monthly($conn, $sync_month_val);
    if ($synced_count > 0) {
        $success = "Successfully synced attendance for $synced_count employee(s) for the selected month.";
    } else {
        $error = "No daily attendance records found for this month to sync.";
    }
}

// =====================
// FILTERING LOGIC
// =====================
$search_name = isset($_GET['search_name']) ? trim($_GET['search_name']) : "";
$search_dept = isset($_GET['search_dept']) ? trim($_GET['search_dept']) : "";

// Fetch departments for dropdown
$d_stmt = oci_parse($conn, "SELECT dept_id, dept_name FROM DEPARTMENT ORDER BY dept_name");
oci_execute($d_stmt);
$departments = [];
while ($d = oci_fetch_assoc($d_stmt)) $departments[] = $d;

// FETCH DATA : All Active Employees LEFT JOIN Attendance for selected month
$sql = "SELECT 
    e.emp_id, e.emp_name, d.dept_name,
    a.days_present, a.days_absent, a.overtime_hrs
    FROM EMPLOYEE e
    JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    LEFT JOIN ATTENDANCE a ON a.emp_id = e.emp_id AND TRUNC(a.att_month,'MM') = TRUNC(TO_DATE(:filter_date,'YYYY-MM-DD'),'MM')
    WHERE e.emp_status = 'Active'";

if (!empty($search_name)) {
    $sql .= " AND UPPER(e.emp_name) LIKE UPPER(:s_name)";
}
if (!empty($search_dept)) {
    $sql .= " AND e.dept_id = :s_dept";
}
$sql .= " ORDER BY e.emp_name";

$att_stmt = oci_parse($conn, $sql);
oci_bind_by_name($att_stmt, ':filter_date', $filter_date);
if (!empty($search_name)) {
    $name_param = "%$search_name%";
    oci_bind_by_name($att_stmt, ':s_name', $name_param);
}
if (!empty($search_dept)) {
    oci_bind_by_name($att_stmt, ':s_dept', $search_dept);
}
oci_execute($att_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Attendance - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .filter-ribbon {
            background:#fff; padding:16px 20px; border-radius:10px;
            box-shadow:0 2px 10px rgba(0,0,0,0.06); margin-bottom: 24px;
            display: flex; justify-content: space-between; align-items: center;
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
            <li><a href="employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="attendance.php" class="active"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
            <li><a href="reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="../pages/dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            <li><a href="../pages/my_attendance.php"><span class="menu-icon">📆</span> Attendance View</a></li>
            <li><a href="../pages/my_payslip_tracker.php"><span class="menu-icon">📊</span> Pay Tracker</a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <h3>📅 Monthly Attendance Tracker</h3>
            <div class="topbar-right">
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($_SESSION['user']); ?></div>
                        <div style="font-size:11px;color:#888;">
                            🔑 <?php echo htmlspecialchars($_SESSION['role']); ?>
                        </div>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>

        <!-- Content -->
        <div class="content">

            <?php if ($success): ?>
                <div class="alert alert-success">✅ <?php echo $success; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger">❌ <?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Filter Month Ribbon -->
            <div class="filter-ribbon">
                <form method="GET" action="" style="display:flex; align-items:center; gap:16px; flex-wrap:wrap;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <label style="font-weight:600; color:#1a237e; font-size:13px;">Month:</label>
                        <input type="month" name="month" value="<?php echo htmlspecialchars($filter_month); ?>" style="padding:7px; border:1px solid #ccc; border-radius:6px;" onchange="this.form.submit()">
                    </div>
                    
                    <div style="display:flex; align-items:center; gap:8px;">
                        <label style="font-weight:600; color:#1a237e; font-size:13px;">Name:</label>
                        <input type="text" name="search_name" value="<?php echo htmlspecialchars($search_name); ?>" placeholder="Search..." style="padding:7px; border:1px solid #ccc; border-radius:6px; width:150px;">
                    </div>

                    <div style="display:flex; align-items:center; gap:8px;">
                        <label style="font-weight:600; color:#1a237e; font-size:13px;">Dept:</label>
                        <select name="search_dept" style="padding:7px; border:1px solid #ccc; border-radius:6px;">
                            <option value="">-- All --</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['DEPT_ID']; ?>" <?php echo $search_dept == $dept['DEPT_ID'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display:flex; gap:8px;">
                        <button type="submit" class="btn btn-primary btn-sm" style="padding:8px 16px;">Filter</button>
                        <a href="attendance.php" class="btn btn-secondary btn-sm" style="text-decoration:none; display:inline-block; padding:7px 12px; line-height:1;">Clear</a>
                    </div>
                </form>

                <form method="POST" action="">
                    <input type="hidden" name="sync_month_val" value="<?php echo htmlspecialchars($filter_month); ?>">
                    <button type="submit" name="sync_all" class="btn btn-warning" onclick="return confirm('Ensure all employees track has been calculated for this month?')">
                        ⚡ Auto-Calculate All Open Logs
                    </button>
                </form>
            </div>

            <!-- Attendance Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 Status For <?php echo date('F Y', strtotime($filter_date)); ?></h4>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Emp ID</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Presence</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $found = false;
                        while ($row = oci_fetch_assoc($att_stmt)):
                            $found = true;
                            $isLoaded = ($row['DAYS_PRESENT'] !== null);
                        ?>
                            <tr>
                                <td>#<?php echo $row['EMP_ID']; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['EMP_NAME']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                
                                <td>
                                    <?php if ($isLoaded): ?>
                                        <span class="badge badge-success" style="background-color:#e8f5e9; color:#2e7d32;">✅ Loaded</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning" style="background-color:#fff3e0; color:#ef6c00;">✖ Missing Data</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if ($isLoaded): ?>
                                        <div style="font-size:13px;">
                                            <span style="color:green; font-weight:600; padding-right:8px;" title="Days Present"><?php echo $row['DAYS_PRESENT']; ?>P</span> | 
                                            <span style="color:red; padding-left:8px;" title="Days Absent"><?php echo $row['DAYS_ABSENT']; ?>A</span>
                                        </div>
                                    <?php else: ?>
                                        <span style="color:#aaa;">-</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <form method="POST" action="" style="margin:0;">
                                        <input type="hidden" name="sync_emp_id" value="<?php echo $row['EMP_ID']; ?>">
                                        <input type="hidden" name="sync_month_val" value="<?php echo htmlspecialchars($filter_month); ?>">
                                        <!-- Inline Re-sync button for loaded, and Auto-sync for missing! -->
                                        <?php if ($isLoaded): ?>
                                            <button type="submit" name="sync_single" class="btn btn-secondary btn-sm" title="Re-sync data from daily logs if there were changes">
                                                🔄 Sync
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" name="sync_single" class="btn btn-primary btn-sm">
                                                ⚡ Load Form Log
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        
                        <?php if (!$found): ?>
                            <tr>
                                <td colspan="6" style="text-align:center;color:#aaa;padding:30px;">
                                    No active employees found to track.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>
<script src="../js/main.js"></script>
</body>
</html>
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

$success = "";
$error = "";

// ADD NEW DEPARTMENT
if (isset($_POST['add_department'])) {
    $dept_name  = trim($_POST['dept_name']);
    $manager_id = trim($_POST['manager_id']);

    if (empty($dept_name)) {
        $error = "Department name is required!";
    } else {
        // Find next ID
        $s_id = oci_parse($conn, "SELECT MAX(dept_id) AS max_id FROM DEPARTMENT");
        oci_execute($s_id);
        $r_id = oci_fetch_assoc($s_id);
        $next_id = $r_id['MAX_ID'] + 1;

        $sql = "INSERT INTO DEPARTMENT (dept_id, dept_name, manager_id) VALUES (:id, :name, :mid)";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':id',   $next_id);
        oci_bind_by_name($stmt, ':name', $dept_name);
        oci_bind_by_name($stmt, ':mid',  $manager_id);

        if (oci_execute($stmt)) {
            $success = "Department '$dept_name' added successfully!";
        } else {
            $e = oci_error($stmt);
            $error = "Failed to add department: " . $e['message'];
        }
    }
}

// Fetch all employees for manager dropdown
$emp_stmt = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE ORDER BY emp_name");
oci_execute($emp_stmt);
$employees = [];
while ($row = oci_fetch_assoc($emp_stmt)) $employees[] = $row;

// Fetch departments with manager names and employee counts
$dept_sql = "SELECT d.dept_id, d.dept_name, m.emp_name AS manager_name, 
             (SELECT COUNT(*) FROM EMPLOYEE e WHERE e.dept_id = d.dept_id) AS emp_count
             FROM DEPARTMENT d
             LEFT JOIN EMPLOYEE m ON d.manager_id = m.emp_id
             ORDER BY d.dept_id";
$dept_stmt = oci_parse($conn, $dept_sql);
oci_execute($dept_stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departments - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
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
            <li><a href="../dashboard.php"><span class="menu-icon">🏠</span> Dashboard</a></li>
            <li><a href="employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="departments.php" class="active"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
            <li><a href="reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="../pages/dept_analytics.php"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>

    <div class="main-content">
        <div class="topbar">
            <h3>🏢 Department Management</h3>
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
            <?php if ($success): ?><div class="alert alert-success">✅ <?php echo $success; ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger">❌ <?php echo $error; ?></div><?php endif; ?>

            <div class="form-card">
                <h4>➕ Add New Department</h4>
                <form method="POST" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Department Name</label>
                            <input type="text" name="dept_name" placeholder="e.g. Research & Development" required>
                        </div>
                        <div class="form-group">
                            <label>Assign Manager</label>
                            <select name="manager_id">
                                <option value="">-- No Manager Assigned --</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?php echo $emp['EMP_ID']; ?>"><?php echo htmlspecialchars($emp['EMP_NAME']); ?> (#<?php echo $emp['EMP_ID']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_department" class="btn btn-primary">➕ Create Department</button>
                    </div>
                </form>
            </div>

            <div class="table-card">
                <div class="table-header">
                    <h4>📋 Existing Departments</h4>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Dept ID</th>
                                <th>Department Name</th>
                                <th>Manager</th>
                                <th>Employees</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($row = oci_fetch_assoc($dept_stmt)): ?>
                            <tr>
                                <td><strong>#<?php echo $row['DEPT_ID']; ?></strong></td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                <td>
                                    <?php echo $row['MANAGER_NAME'] ? '👤 '.htmlspecialchars($row['MANAGER_NAME']) : '<span style="color:#aaa;">No Manager</span>'; ?>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?php echo $row['EMP_COUNT']; ?> employees</span>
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

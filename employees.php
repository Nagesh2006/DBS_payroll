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

$success = "";
$error = "";

// =====================
// ADD NEW EMPLOYEE
// =====================
if (isset($_POST['add_employee'])) {
    $emp_id      = trim($_POST['emp_id']);
    $emp_name    = trim($_POST['emp_name']);
    $designation = trim($_POST['designation']);
    $doj         = trim($_POST['doj']);
    $email       = trim($_POST['email']);
    $dept_id     = trim($_POST['dept_id']);
    $status      = trim($_POST['status']);

    $check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM EMPLOYEE WHERE emp_id = :emp_id");
    oci_bind_by_name($check, ':emp_id', $emp_id);
    oci_execute($check);
    $check_row = oci_fetch_assoc($check);

    if ($check_row['CNT'] > 0) {
        $error = "Employee ID already exists!";
    } else {
        $sql = "INSERT INTO EMPLOYEE (emp_id, emp_name, designation, doj, email, dept_id, emp_status)
                VALUES (:emp_id, :emp_name, :designation, TO_DATE(:doj,'YYYY-MM-DD'), :email, :dept_id, :emp_status)";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':emp_id',      $emp_id);
        oci_bind_by_name($stmt, ':emp_name',    $emp_name);
        oci_bind_by_name($stmt, ':designation', $designation);
        oci_bind_by_name($stmt, ':doj',         $doj);
        oci_bind_by_name($stmt, ':email',       $email);
        oci_bind_by_name($stmt, ':dept_id',     $dept_id);
        oci_bind_by_name($stmt, ':emp_status',  $status);

        if (oci_execute($stmt)) {
            $success = "Employee added successfully! A login account has been automatically created.";
        } else {
            $error = "Failed to add employee!";
        }
    }
}

// =====================
// DELETE EMPLOYEE
// =====================
if (isset($_GET['delete'])) {
    $del_id = $_GET['delete'];
    
    // 1. Delete associated user account
    $stmtUser = oci_parse($conn, "DELETE FROM USERS WHERE emp_id = :id");
    oci_bind_by_name($stmtUser, ':id', $del_id);
    oci_execute($stmtUser);

    // 2. Delete employee (this will cascade to Attendance, Payroll, etc. via DB constraints)
    $stmtEmp = oci_parse($conn, "DELETE FROM EMPLOYEE WHERE emp_id = :id");
    oci_bind_by_name($stmtEmp, ':id', $del_id);
    
    if (oci_execute($stmtEmp)) {
        $success = "Employee and associated User account deleted successfully!";
    } else {
        $error = "Cannot delete — employee has related records!";
    }
}

// Fetch departments for dropdown
$dept_stmt = oci_parse($conn, "SELECT dept_id, dept_name FROM DEPARTMENT ORDER BY dept_name");
oci_execute($dept_stmt);
$departments = [];
while ($row = oci_fetch_assoc($dept_stmt)) {
    $departments[] = $row;
}

// =====================
// FILTERING LOGIC
// =====================
$search_name = isset($_GET['search_name']) ? trim($_GET['search_name']) : "";
$search_dept = isset($_GET['search_dept']) ? trim($_GET['search_dept']) : "";

// Fetch all employees with filters
$sql = "SELECT e.emp_id, e.emp_name, e.designation, e.email,
    TO_CHAR(e.doj,'DD-Mon-YYYY') AS doj, d.dept_name, e.emp_status
    FROM EMPLOYEE e
    JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    WHERE 1=1";

if (!empty($search_name)) {
    $sql .= " AND UPPER(e.emp_name) LIKE UPPER(:s_name)";
}
if (!empty($search_dept)) {
    $sql .= " AND e.dept_id = :s_dept";
}
$sql .= " ORDER BY e.emp_id";

$emp_stmt = oci_parse($conn, $sql);
if (!empty($search_name)) {
    $s_name_param = "%$search_name%";
    oci_bind_by_name($emp_stmt, ':s_name', $s_name_param);
}
if (!empty($search_dept)) {
    oci_bind_by_name($emp_stmt, ':s_dept', $search_dept);
}
oci_execute($emp_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employees - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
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
            <li><a href="employees.php" class="active"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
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
            <h3>👥 Employee Management</h3>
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
                            🔑 <?php echo htmlspecialchars($_SESSION['role']); ?>
                        </div>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>

        <div class="content">

            <?php if ($success): ?>
                <div class="alert alert-success">✅ <?php echo $success; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger">❌ <?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Search & Filter Bar -->
            <div class="table-card" style="margin-bottom:20px; padding:20px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                <form method="GET" action="" style="display:flex; gap:15px; align-items:flex-end; flex-wrap:wrap;">
                    <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                        <label style="margin-bottom:8px; display:block; font-size:13px; font-weight:600; color:#1a237e;">🔍 Search Name</label>
                        <input type="text" name="search_name" value="<?php echo htmlspecialchars($search_name); ?>" placeholder="Enter employee name...">
                    </div>
                    <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                        <label style="margin-bottom:8px; display:block; font-size:13px; font-weight:600; color:#1a237e;">🏢 Department</label>
                        <select name="search_dept">
                            <option value="">-- All Departments --</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['DEPT_ID']; ?>" <?php echo $search_dept == $dept['DEPT_ID'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <button type="submit" class="btn btn-primary" style="padding:10px 25px;">Filter</button>
                        <a href="employees.php" class="btn btn-secondary" style="text-decoration:none; display:inline-block; padding:10px 15px; line-height:22px;">Clear</a>
                    </div>
                </form>
            </div>

            <!-- Add Employee Form -->
            <div class="form-card">
                <h4>➕ Add New Employee</h4>
                <form method="POST" action="" data-validate="employee">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Employee ID</label>
                            <input type="number" name="emp_id"
                                placeholder="e.g. 121" required>
                        </div>
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="emp_name"
                                placeholder="e.g. Rahul Sharma" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Designation</label>
                            <input type="text" name="designation"
                                placeholder="e.g. Software Engineer" required>
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email"
                                placeholder="e.g. rahul@corp.in" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Date of Joining</label>
                            <input type="date" name="doj" required>
                        </div>
                        <div class="form-group">
                            <label>Department</label>
                            <select name="dept_id" required>
                                <option value="">-- Select Department --</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['DEPT_ID']; ?>">
                                        <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                                <option value="On Leave">On Leave</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_employee" class="btn btn-primary">
                            ➕ Add Employee
                        </button>
                        <button type="reset" class="btn btn-secondary">
                            🔄 Reset
                        </button>
                    </div>
                </form>
            </div>

            <!-- Employees Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 All Employees</h4>
                    <span style="font-size:13px;color:#888;">
                        Total: <?php
                            $count = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM EMPLOYEE");
                            oci_execute($count);
                            $cnt_row = oci_fetch_assoc($count);
                            echo $cnt_row['CNT'];
                        ?> employees
                    </span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Emp ID</th>
                                <th>Name</th>
                                <th>Designation</th>
                                <th>Department</th>
                                <th>Email</th>
                                <th>Joining Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $found = false;
                        while ($row = oci_fetch_assoc($emp_stmt)):
                            $found = true;
                        ?>
                            <tr>
                                <td><strong>#<?php echo $row['EMP_ID']; ?></strong></td>
                                <td><?php echo htmlspecialchars($row['EMP_NAME']); ?></td>
                                <td><?php echo htmlspecialchars($row['DESIGNATION']); ?></td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                <td><?php echo htmlspecialchars($row['EMAIL']); ?></td>
                                <td><?php echo $row['DOJ']; ?></td>
                                <td>
                                    <span class="badge <?php
                                        echo $row['EMP_STATUS'] == 'Active'   ? 'badge-success' :
                                            ($row['EMP_STATUS'] == 'Inactive' ? 'badge-danger'  : 'badge-warning');
                                    ?>">
                                        <?php echo $row['EMP_STATUS']; ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="?delete=<?php echo $row['EMP_ID']; ?>"
                                        class="btn btn-danger btn-sm"
                                        onclick="return confirm('Delete this employee?')">
                                        🗑️ Delete
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if (!$found): ?>
                            <tr>
                                <td colspan="8"
                                    style="text-align:center;color:#aaa;padding:30px;">
                                    No employees found.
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
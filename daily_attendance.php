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
// ADD DAILY ATTENDANCE
// =====================
if (isset($_POST['add_daily_attendance'])) {
    $emp_id   = trim($_POST['emp_id']);
    $att_date = trim($_POST['att_date']);
    $status   = trim($_POST['status']);
    $in_time  = trim($_POST['in_time'])  ?: null;  // ← convert empty to null
    $out_time = trim($_POST['out_time']) ?: null;  // ← convert empty to null

    // Weekend Restriction
    $dayOfWeek = date('N', strtotime($att_date));
    if ($dayOfWeek == 6 || $dayOfWeek == 7) {
        $error = "Cannot add attendance on weekends (Saturday/Sunday)!";
    } else {
        $check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM DAILY_ATTENDANCE 
                  WHERE emp_id = :emp_id 
                  AND TRUNC(att_date) = TRUNC(TO_DATE(:att_date,'YYYY-MM-DD'))");
    oci_bind_by_name($check, ':emp_id',   $emp_id);
    oci_bind_by_name($check, ':att_date', $att_date);
    oci_execute($check);
    $check_row = oci_fetch_assoc($check);

    if ($check_row['CNT'] > 0) {
        $error = "Attendance already marked for this employee on this date!";
    } else {
        $sql = "INSERT INTO DAILY_ATTENDANCE 
                (emp_id, att_date, att_status, in_time, out_time) 
                VALUES 
                (:emp_id, TO_DATE(:att_date,'YYYY-MM-DD'), :att_status, :in_time, :out_time)";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':emp_id',   $emp_id);
        oci_bind_by_name($stmt, ':att_date', $att_date);
        oci_bind_by_name($stmt, ':att_status',   $status);

        // ← Bind null properly for Oracle
        oci_bind_by_name($stmt, ':in_time',  $in_time,  10);
        oci_bind_by_name($stmt, ':out_time', $out_time, 10);

        if (oci_execute($stmt)) {
            $_SESSION['success'] = "Daily Attendance added successfully!";
            sync_daily_to_monthly($conn, $att_date, $emp_id);
            header("Location: daily_attendance.php");
            exit();
        } else {
            $e = oci_error($stmt);
            $error = "Failed: " . $e['message']; 
        }
        }
    }
}

// =====================
// BULK ADD DAILY ATTENDANCE
// =====================
if (isset($_POST['bulk_add_attendance'])) {
    $bulk_date = trim($_POST['bulk_date']);
    $statuses = $_POST['bulk_status'] ?? [];

    $successCount = 0;
    $errorCount = 0;

    // Weekend Restriction for Bulk
    $dayOfWeekBulk = date('N', strtotime($bulk_date));
    if ($dayOfWeekBulk == 6 || $dayOfWeekBulk == 7) {
        $error = "Cannot add bulk attendance on weekends (Saturday/Sunday)!";
    } else {
        foreach ($statuses as $emp_id => $status) {
        $check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM DAILY_ATTENDANCE 
                  WHERE emp_id = :emp_id 
                  AND TRUNC(att_date) = TRUNC(TO_DATE(:att_date,'YYYY-MM-DD'))");
        oci_bind_by_name($check, ':emp_id', $emp_id);
        oci_bind_by_name($check, ':att_date', $bulk_date);
        oci_execute($check);
        $check_row = oci_fetch_assoc($check);

        if ($check_row['CNT'] == 0) {
            $sql = "INSERT INTO DAILY_ATTENDANCE 
                    (emp_id, att_date, att_status) 
                    VALUES 
                    (:emp_id, TO_DATE(:att_date,'YYYY-MM-DD'), :att_status)";
            $stmt = oci_parse($conn, $sql);
            oci_bind_by_name($stmt, ':emp_id',   $emp_id);
            oci_bind_by_name($stmt, ':att_date', $bulk_date);
            oci_bind_by_name($stmt, ':att_status',   $status);

            if (oci_execute($stmt)) {
                $successCount++;
            }
        } else {
            // Already exists
            $errorCount++;
        }
    }
    
    if ($successCount > 0) {
        $msg = "Successfully saved Bulk Attendance for $successCount employee(s) on $bulk_date.";
        if ($errorCount > 0) {
            $msg .= " ($errorCount employee(s) already had records and were skipped.)";
        }
        $_SESSION['success'] = $msg;
        // Auto-sync everyone added
        sync_daily_to_monthly($conn, $bulk_date);
        header("Location: daily_attendance.php");
        exit();
    } elseif ($errorCount > 0) {
        $error = "All selected employees already have attendance marked for this date.";
    } else {
        $error = "No employees were processed.";
    }
    }
}

// =====================
// DELETE DAILY ATTENDANCE
// =====================
if (isset($_GET['del_emp']) && isset($_GET['del_date'])) {
    $del_emp = $_GET['del_emp'];
    $del_date = $_GET['del_date'];
    
    $del = oci_parse($conn, "DELETE FROM DAILY_ATTENDANCE WHERE emp_id = :emp_id AND TRUNC(att_date) = TO_DATE(:att_date,'YYYY-MM-DD')");
    oci_bind_by_name($del, ':emp_id', $del_emp);
    oci_bind_by_name($del, ':att_date', $del_date);
    if (oci_execute($del)) {
        $_SESSION['success'] = "Daily Attendance record deleted!";
        sync_daily_to_monthly($conn, $del_date, $del_emp);
        header("Location: daily_attendance.php");
        exit();
    } else {
        $error = "Failed to delete daily attendance!";
    }
}

// =====================
// FETCH ALL EMPLOYEES (for dropdown)
// =====================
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

// Fetch departments for dropdown
$d_stmt = oci_parse($conn, "SELECT dept_id, dept_name FROM DEPARTMENT ORDER BY dept_name");
oci_execute($d_stmt);
$departments_filter = [];
while ($d_row = oci_fetch_assoc($d_stmt)) $departments_filter[] = $d_row;

// Base SQL
$sql = "SELECT e.emp_name, e.emp_id, 
    TO_CHAR(d.att_date,'DD-Mon-YYYY') AS att_date_str, 
    TO_CHAR(d.att_date,'YYYY-MM-DD') AS att_date_raw,
    d.att_status, d.in_time, d.out_time, dept.dept_name 
    FROM DAILY_ATTENDANCE d 
    JOIN EMPLOYEE e ON d.emp_id = e.emp_id 
    JOIN DEPARTMENT dept ON e.dept_id = dept.dept_id 
    WHERE 1=1";

if (!empty($search_name)) {
    $sql .= " AND UPPER(e.emp_name) LIKE UPPER(:s_name)";
}
if (!empty($search_dept)) {
    $sql .= " AND e.dept_id = :s_dept";
}
$sql .= " ORDER BY d.att_date DESC, e.emp_name
    FETCH FIRST 200 ROWS ONLY";

$att_stmt = oci_parse($conn, $sql);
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
    <title>Daily Attendance - Payroll System</title>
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
            <li><a href="employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="daily_attendance.php" class="active"><span class="menu-icon">📝</span> Daily Track</a></li>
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
            <h3>📝 Daily Attendance Tracking</h3>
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

            <!-- Add Daily Attendance Form -->
            <div class="form-card">
                <h4>➕ Log Daily Attendance</h4>
                <form method="POST" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Employee</label>
                            <select name="emp_id" required>
                                <option value="">-- Select Employee --</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?php echo $emp['EMP_ID']; ?>">
                                        #<?php echo $emp['EMP_ID']; ?> - 
                                        <?php echo htmlspecialchars($emp['EMP_NAME']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Date</label>
                            <input type="date" name="att_date" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" required>
                                <option value="Present">Present</option>
                                <option value="Absent">Absent</option>
                                <option value="Half Day">Half Day</option>
                                <option value="Leave">Leave</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>In Time (Optional)</label>
                            <input type="time" name="in_time">
                        </div>
                        <div class="form-group">
                            <label>Out Time (Optional)</label>
                            <input type="time" name="out_time">
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="add_daily_attendance" class="btn btn-primary">
                            📝 Save Attendance
                        </button>
                        <button type="reset" class="btn btn-secondary">
                            🔄 Reset
                        </button>
                    </div>
                </form>
            </div>

            <!-- Bulk Add Daily Attendance Form -->
            <div class="form-card" style="margin-top: 24px;">
                <div style="display: flex; justify-content: space-between; align-items: center; cursor: pointer;" onclick="document.getElementById('bulk-container').style.display = document.getElementById('bulk-container').style.display === 'none' ? 'block' : 'none';">
                    <h4 style="margin: 0;">👥 Bulk Add Daily Attendance</h4>
                    <span style="font-size: 12px; color: #1a237e; font-weight: 600;">(Click to Expand/Collapse)</span>
                </div>
                <div id="bulk-container" style="display: none; margin-top: 16px; border-top: 1px solid #f0f0f0; padding-top: 16px;">
                    <form method="POST" action="">
                        <div class="form-row">
                            <div class="form-group" style="max-width: 300px;">
                                <label>Date</label>
                                <input type="date" name="bulk_date" max="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>

                        <div class="table-responsive" style="margin-top: 10px; max-height: 400px; overflow-y: auto;">
                            <table style="width: 100%;">
                                <thead style="position: sticky; top: 0; background: #f5f7ff;">
                                    <tr>
                                        <th>Employee ID</th>
                                        <th>Name</th>
                                        <th>Department</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($employees as $emp): ?>
                                    <tr>
                                        <td>#<?php echo $emp['EMP_ID']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($emp['EMP_NAME']); ?></strong></td>
                                        <td>
                                            <?php 
                                            // Fetch dept just for display dynamically or use pre-fetched.
                                            // Since we didn't fetch dept_name in the dropdown query, it might be blank. That's okay, we can just show ID.
                                            echo "-"; 
                                            ?>
                                        </td>
                                        <td>
                                            <select name="bulk_status[<?php echo $emp['EMP_ID']; ?>]" style="padding: 6px; border-radius: 4px; border: 1px solid #ccc;">
                                                <option value="Present">Present</option>
                                                <option value="Absent">Absent</option>
                                                <option value="Half Day">Half Day</option>
                                                <option value="Leave">Leave</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="form-actions" style="margin-top: 16px;">
                            <button type="submit" name="bulk_add_attendance" class="btn btn-primary" onclick="return confirm('Bulk save attendance for all employees on this date?')">
                                🚀 Save Bulk Attendance
                            </button>
                        </div>
                    </form>
                </div>
            </div>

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
                            <?php foreach ($departments_filter as $dept): ?>
                                <option value="<?php echo $dept['DEPT_ID']; ?>" <?php echo $search_dept == $dept['DEPT_ID'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <button type="submit" class="btn btn-primary" style="padding:10px 25px;">Filter</button>
                        <a href="daily_attendance.php" class="btn btn-secondary" style="text-decoration:none; display:inline-block; padding:10px 15px; line-height:22px;">Clear</a>
                    </div>
                </form>
            </div>

            <!-- Attendance Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 Recent Daily Records</h4>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>In Time</th>
                                <th>Out Time</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php 
                        $found = false;
                        while ($row = oci_fetch_assoc($att_stmt)): 
                            $found = true;
                            $statusColor = '#333';
                            if ($row['ATT_STATUS'] === 'Present') $statusColor = 'green';
                            if ($row['ATT_STATUS'] === 'Absent') $statusColor = 'red';
                            if ($row['ATT_STATUS'] === 'Half Day') $statusColor = '#f57f17';
                            if ($row['ATT_STATUS'] === 'Leave') $statusColor = '#1976d2';
                        ?>
                            <tr>
                                <td><span class="badge badge-info"><?php echo $row['ATT_DATE_STR']; ?></span></td>
                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($row['EMP_NAME']); ?>
                                    </strong>
                                    <br>
                                    <small style="color:#aaa;">
                                        #<?php echo $row['EMP_ID']; ?>
                                    </small>
                                </td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                <td>
                                    <span style="color:<?php echo $statusColor; ?>;font-weight:600;">
                                        <?php echo $row['ATT_STATUS']; ?>
                                    </span>
                                </td>
                                <td><?php echo $row['IN_TIME'] ? $row['IN_TIME'] : '-'; ?></td>
                                <td><?php echo $row['OUT_TIME'] ? $row['OUT_TIME'] : '-'; ?></td>
                                <td>
                                    <a href="?del_emp=<?php echo $row['EMP_ID']; ?>&del_date=<?php echo $row['ATT_DATE_RAW']; ?>" 
                                        class="btn btn-danger btn-sm"
                                        onclick="return confirm('Delete this daily record?')">
                                        🗑️ Delete
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if (!$found): ?>
                            <tr>
                                <td colspan="7" 
                                    style="text-align:center;color:#aaa;padding:30px;">
                                    No daily attendance records found.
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
<script>
document.addEventListener('DOMContentLoaded', function() {
    const singleDateInput = document.querySelector('input[name="att_date"]');
    const bulkDateInput = document.querySelector('input[name="bulk_date"]');

    function checkWeekend(input) {
        if (!input.value) return;
        const date = new Date(input.value);
        const day = date.getUTCDay(); // 0 = Sunday, 6 = Saturday
        if (day === 0 || day === 6) {
            alert('Selection Error: Saturdays and Sundays are holidays. Please select a weekday.');
            input.value = '';
        }
    }

    if (singleDateInput) {
        singleDateInput.addEventListener('change', function() {
            checkWeekend(this);
        });
    }

    if (bulkDateInput) {
        bulkDateInput.addEventListener('change', function() {
            checkWeekend(this);
        });
    }
});
</script>
<script src="../js/main.js"></script>
</body>
</html>

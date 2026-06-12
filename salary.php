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

if (isset($_POST['add_salary'])) {
    $emp_id         = trim($_POST['emp_id']);
    $basic_salary   = trim($_POST['basic_salary']);
    $hra_pct        = trim($_POST['hra_pct']);
    $da_pct         = trim($_POST['da_pct']);
    $ta_fixed       = trim($_POST['ta_fixed']);
    $effective_from = trim($_POST['effective_from']);

    $check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM SALARY_STRUCTURE WHERE emp_id = :emp_id");
    oci_bind_by_name($check, ':emp_id', $emp_id);
    oci_execute($check);
    $check_row = oci_fetch_assoc($check);

    if ($check_row['CNT'] > 0) {
        $error = "Salary structure already exists for this employee!";
    } else {
        $sql = "INSERT INTO SALARY_STRUCTURE
                (emp_id, basic_salary, hra_pct, da_pct, ta_fixed, effective_from)
                VALUES (:emp_id, :basic_salary, :hra_pct, :da_pct, :ta_fixed,
                TO_DATE(:effective_from,'YYYY-MM-DD'))";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':emp_id',         $emp_id);
        oci_bind_by_name($stmt, ':basic_salary',   $basic_salary);
        oci_bind_by_name($stmt, ':hra_pct',        $hra_pct);
        oci_bind_by_name($stmt, ':da_pct',         $da_pct);
        oci_bind_by_name($stmt, ':ta_fixed',       $ta_fixed);
        oci_bind_by_name($stmt, ':effective_from', $effective_from);
        if (oci_execute($stmt)) {
            $success = "Salary structure added successfully!";
        } else {
            $e = oci_error($stmt);
            $error = "Failed to add salary structure: " . $e['message'];
        }
    }
}

if (isset($_POST['update_salary'])) {
    $emp_id         = trim($_POST['emp_id']);
    $basic_salary   = trim($_POST['basic_salary']);
    $hra_pct        = trim($_POST['hra_pct']);
    $da_pct         = trim($_POST['da_pct']);
    $ta_fixed       = trim($_POST['ta_fixed']);
    $effective_from = trim($_POST['effective_from']);

    $sql = "UPDATE SALARY_STRUCTURE 
            SET basic_salary = :basic_salary, 
                hra_pct = :hra_pct, 
                da_pct = :da_pct, 
                ta_fixed = :ta_fixed, 
                effective_from = TO_DATE(:effective_from,'YYYY-MM-DD')
            WHERE emp_id = :emp_id";
            
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':emp_id',         $emp_id);
    oci_bind_by_name($stmt, ':basic_salary',   $basic_salary);
    oci_bind_by_name($stmt, ':hra_pct',        $hra_pct);
    oci_bind_by_name($stmt, ':da_pct',         $da_pct);
    oci_bind_by_name($stmt, ':ta_fixed',       $ta_fixed);
    oci_bind_by_name($stmt, ':effective_from', $effective_from);
    
    if (oci_execute($stmt)) {
        $success = "Salary structure updated successfully! (Audit log created)";
    } else {
        $e = oci_error($stmt);
        $error = "Failed to update salary structure: " . $e['message'];
    }
}

if (isset($_GET['delete'])) {
    $del_id = $_GET['delete'];
    $del = oci_parse($conn, "DELETE FROM SALARY_STRUCTURE WHERE emp_id = :emp_id");
    oci_bind_by_name($del, ':emp_id', $del_id);
    if (oci_execute($del)) {
        $success = "Salary structure deleted!";
    } else {
        $error = "Cannot delete — salary has related payroll records!";
    }
}

$emp_stmt = oci_parse($conn, "SELECT emp_id, emp_name FROM EMPLOYEE
             WHERE emp_status = 'Active'
             AND emp_id NOT IN (SELECT emp_id FROM SALARY_STRUCTURE)
             ORDER BY emp_name");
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

$sql = "SELECT e.emp_id, e.emp_name,
    d.dept_name, s.basic_salary, s.hra_pct, s.da_pct, s.ta_fixed,
    ROUND(s.basic_salary * s.hra_pct / 100) AS hra_amt,
    ROUND(s.basic_salary * s.da_pct  / 100) AS da_amt,
    ROUND(s.basic_salary + (s.basic_salary * s.hra_pct / 100)
        + (s.basic_salary * s.da_pct / 100) + s.ta_fixed) AS gross,
    TO_CHAR(s.effective_from,'DD-Mon-YYYY') AS effective_from
    FROM SALARY_STRUCTURE s
    JOIN EMPLOYEE e ON s.emp_id = e.emp_id
    JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    WHERE 1=1";

if (!empty($search_name)) {
    $sql .= " AND UPPER(e.emp_name) LIKE UPPER(:s_name)";
}
if (!empty($search_dept)) {
    $sql .= " AND e.dept_id = :s_dept";
}
$sql .= " ORDER BY e.emp_id";

$sal_stmt = oci_parse($conn, $sql);
if (!empty($search_name)) {
    $name_param = "%$search_name%";
    oci_bind_by_name($sal_stmt, ':s_name', $name_param);
}
if (!empty($search_dept)) {
    oci_bind_by_name($sal_stmt, ':s_dept', $search_dept);
}
oci_execute($sal_stmt);

$cnt  = oci_parse($conn, "SELECT COUNT(*) AS c FROM SALARY_STRUCTURE"); oci_execute($cnt); $c = oci_fetch_assoc($cnt);
$avg  = oci_parse($conn, "SELECT ROUND(AVG(basic_salary)) AS avg FROM SALARY_STRUCTURE"); oci_execute($avg); $a = oci_fetch_assoc($avg);
$max  = oci_parse($conn, "SELECT MAX(basic_salary) AS mx FROM SALARY_STRUCTURE"); oci_execute($max); $m = oci_fetch_assoc($max);
$min  = oci_parse($conn, "SELECT MIN(basic_salary) AS mn FROM SALARY_STRUCTURE"); oci_execute($min); $mn = oci_fetch_assoc($min);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Structure - Payroll System</title>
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
            <li><a href="daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="salary.php" class="active"><span class="menu-icon">💰</span> Salary Structure</a></li>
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
            <h3>💰 Salary Structure</h3>
            <div class="topbar-right">
                <div style="display:flex;align-items:center;gap:10px;">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($_SESSION['user']); ?></div>
                        <div style="font-size:11px;color:#888;">🔑 <?php echo htmlspecialchars($_SESSION['role']); ?></div>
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

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">💰</div>
                    <div class="stat-info">
                        <h3><?php echo $c['C']; ?></h3>
                        <p>Salary Structures</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">📈</div>
                    <div class="stat-info">
                        <h3>₹<?php echo number_format($a['AVG'] ?? 0); ?></h3>
                        <p>Avg Basic Salary</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange">⬆️</div>
                    <div class="stat-info">
                        <h3>₹<?php echo number_format($m['MX'] ?? 0); ?></h3>
                        <p>Highest Basic</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon red">⬇️</div>
                    <div class="stat-info">
                        <h3>₹<?php echo number_format($mn['MN'] ?? 0); ?></h3>
                        <p>Lowest Basic</p>
                    </div>
                </div>
            </div>

            <!-- Add Salary Form -->
            <div class="form-card" id="salaryFormSection">
                <h4 id="formTitle">➕ Add Salary Structure</h4>
                <form method="POST" action="" data-validate="salary" id="salaryForm">
                    <div class="form-row" id="employeeSelectRow">
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label>Employee</label>
                            <select name="emp_id" id="form_emp_id" required>
                                <option value="">-- Select Employee --</option>
                                <?php if (empty($employees)): ?>
                                    <optgroup label="No new employees found">
                                        <option disabled>All active employees already configured</option>
                                    </optgroup>
                                <?php else: ?>
                                    <?php foreach ($employees as $emp): ?>
                                        <option value="<?php echo $emp['EMP_ID']; ?>">
                                            #<?php echo $emp['EMP_ID']; ?> - <?php echo htmlspecialchars($emp['EMP_NAME']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row" id="employeeDisplayRow" style="display:none;">
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label>Updating Salary For:</label>
                            <input type="text" id="display_emp_name" readonly style="background:#f9f9f9; font-weight:bold; color:#1a237e;">
                            <input type="hidden" name="emp_id" id="hidden_emp_id" disabled>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Basic Salary (₹)</label>
                            <input type="number" name="basic_salary" min="0" step="100" placeholder="e.g. 50000" required>
                        </div>
                        <div class="form-group">
                            <label>HRA (%)</label>
                            <input type="number" name="hra_pct" min="0" max="100" step="0.5" value="20" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>DA (%)</label>
                            <input type="number" name="da_pct" min="0" max="100" step="0.5" value="10" required>
                        </div>
                        <div class="form-group">
                            <label>Transport Allowance (₹)</label>
                            <input type="number" name="ta_fixed" min="0" step="100" value="1500" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Effective From</label>
                            <input type="date" name="effective_from" required>
                        </div>
                    </div>
                    
                    <!-- Dynamic Calculation Preview -->
                    <div id="dynamicCalcPreview" style="background: rgba(26, 35, 126, 0.04); border: 1px dashed #1a237e; border-radius: 8px; padding: 16px; margin: 16px 0; display: none;">
                        <h5 style="margin: 0 0 10px 0; color: #1a237e; font-size: 13px;">📊 Estimated Calculation</h5>
                        <div style="display: flex; gap: 20px; font-size: 14px;">
                            <div><strong>HRA:</strong> ₹<span id="prev_hra">0</span></div>
                            <div><strong>DA:</strong> ₹<span id="prev_da">0</span></div>
                            <div style="margin-left: auto;"><strong>Est. Gross Salary:</strong> <span style="font-weight: 700; color: #2e7d32;" id="prev_gross">₹0</span></div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="add_salary" id="submitBtn" class="btn btn-primary">➕ Add Salary Structure</button>
                        <button type="button" id="cancelBtn" class="btn btn-secondary" style="display:none;" onclick="resetForm()">❌ Cancel Edit</button>
                        <button type="reset" id="resetBtn" class="btn btn-secondary">🔄 Reset</button>
                    </div>
                </form>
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
                        <a href="salary.php" class="btn btn-secondary" style="text-decoration:none; display:inline-block; padding:10px 15px; line-height:22px;">Clear</a>
                    </div>
                </form>
            </div>

            <!-- Salary Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 All Salary Structures</h4>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Emp ID</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th>Basic</th>
                                <th>HRA</th>
                                <th>DA</th>
                                <th>TA</th>
                                <th>Gross</th>
                                <th>Effective From</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $found = false;
                        while ($row = oci_fetch_assoc($sal_stmt)):
                            $found = true;
                        ?>
                            <tr>
                                <td><strong>#<?php echo $row['EMP_ID']; ?></strong></td>
                                <td><?php echo htmlspecialchars($row['EMP_NAME']); ?></td>
                                <td><?php echo htmlspecialchars($row['DEPT_NAME']); ?></td>
                                <td>₹<?php echo number_format($row['BASIC_SALARY']); ?></td>
                                <td>₹<?php echo number_format($row['HRA_AMT']); ?> <small style="color:#aaa;">(<?php echo $row['HRA_PCT']; ?>%)</small></td>
                                <td>₹<?php echo number_format($row['DA_AMT']); ?> <small style="color:#aaa;">(<?php echo $row['DA_PCT']; ?>%)</small></td>
                                <td>₹<?php echo number_format($row['TA_FIXED']); ?></td>
                                <td><strong style="color:#1a237e;">₹<?php echo number_format($row['GROSS']); ?></strong></td>
                                <td><?php echo $row['EFFECTIVE_FROM']; ?></td>
                                <td>
                                    <div style="display:flex;gap:5px;">
                                        <button type="button" 
                                            class="btn btn-primary btn-sm"
                                            onclick='editSalary(<?php echo json_encode([
                                                "id" => $row["EMP_ID"],
                                                "name" => $row["EMP_NAME"],
                                                "basic" => $row["BASIC_SALARY"],
                                                "hra" => $row["HRA_PCT"],
                                                "da" => $row["DA_PCT"],
                                                "ta" => $row["TA_FIXED"],
                                                "date" => date("Y-m-d", strtotime($row["EFFECTIVE_FROM"]))
                                            ]); ?>)'>
                                            ✏️ Edit
                                        </button>
                                        <a href="?delete=<?php echo $row['EMP_ID']; ?>"
                                            class="btn btn-danger btn-sm"
                                            onclick="return confirm('Delete salary structure?')">
                                            🗑️ Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if (!$found): ?>
                            <tr>
                                <td colspan="10" style="text-align:center;color:#aaa;padding:30px;">
                                    No salary structures found.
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
function editSalary(data) {
    document.getElementById('formTitle').innerText = '✏️ Edit Salary Structure';
    document.getElementById('submitBtn').innerText = '💾 Update Salary';
    document.getElementById('submitBtn').name = 'update_salary';
    
    // Switch employee selection approach
    document.getElementById('employeeSelectRow').style.display = 'none';
    document.getElementById('form_emp_id').disabled = true;
    
    document.getElementById('employeeDisplayRow').style.display = 'grid';
    document.getElementById('display_emp_name').value = '#' + data.id + ' - ' + data.name;
    document.getElementById('hidden_emp_id').value = data.id;
    document.getElementById('hidden_emp_id').disabled = false;
    
    // Fill values
    const form = document.getElementById('salaryForm');
    form.basic_salary.value = data.basic;
    form.hra_pct.value = data.hra;
    form.da_pct.value = data.da;
    form.ta_fixed.value = data.ta;
    form.effective_from.value = data.date;
    
    // Toggle buttons
    document.getElementById('cancelBtn').style.display = 'inline-block';
    document.getElementById('resetBtn').style.display = 'none';
    
    // Scroll to form
    document.getElementById('salaryFormSection').scrollIntoView({ behavior: 'smooth' });
}

function resetForm() {
    document.getElementById('formTitle').innerText = '➕ Add Salary Structure';
    document.getElementById('submitBtn').innerText = '➕ Add Salary Structure';
    document.getElementById('submitBtn').name = 'add_salary';
    
    document.getElementById('employeeSelectRow').style.display = 'grid';
    document.getElementById('form_emp_id').disabled = false;
    
    document.getElementById('employeeDisplayRow').style.display = 'none';
    document.getElementById('hidden_emp_id').disabled = true;
    
    document.getElementById('salaryForm').reset();
    
    document.getElementById('cancelBtn').style.display = 'none';
    document.getElementById('resetBtn').style.display = 'inline-block';
    
    document.getElementById('dynamicCalcPreview').style.display = 'none';
}

// Dynamic Calculation Logic
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('salaryForm');
    const bInput = form.basic_salary;
    const hInput = form.hra_pct;
    const dInput = form.da_pct;
    const tInput = form.ta_fixed;
    const previewBox = document.getElementById('dynamicCalcPreview');
    
    function calculatePreview() {
        let basic = parseFloat(bInput.value) || 0;
        let hraPct = parseFloat(hInput.value) || 0;
        let daPct = parseFloat(dInput.value) || 0;
        let taFix = parseFloat(tInput.value) || 0;
        
        if (basic > 0) {
            previewBox.style.display = 'block';
            let hraAmt = Math.round(basic * (hraPct / 100));
            let daAmt = Math.round(basic * (daPct / 100));
            let gross = basic + hraAmt + daAmt + taFix;
            
            document.getElementById('prev_hra').innerText = hraAmt.toLocaleString('en-IN');
            document.getElementById('prev_da').innerText = daAmt.toLocaleString('en-IN');
            document.getElementById('prev_gross').innerText = '₹' + gross.toLocaleString('en-IN');
        } else {
            previewBox.style.display = 'none';
        }
    }
    
    bInput.addEventListener('input', calculatePreview);
    hInput.addEventListener('input', calculatePreview);
    dInput.addEventListener('input', calculatePreview);
    tInput.addEventListener('input', calculatePreview);
});
</script>
<script src="../js/main.js"></script>
</body>
</html>

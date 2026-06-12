<?php
session_start();

// ── Auth guard ──────────────────────────────────────────────────────────────
// Must be logged in AND have the employee role.
// We deliberately do NOT trust any emp_id coming from GET/POST/cookie —
// only the value stored server-side in the session is used.
if (!isset($_SESSION['user'], $_SESSION['role'], $_SESSION['emp_id'])
    || $_SESSION['role'] !== 'employee') {
    header("Location: index.php");
    exit();
}

require_once 'config/db_connect.php';

// Always derive emp_id from the session — never from user-supplied input.
$emp_id = (int) $_SESSION['emp_id'];

// ── Employee details ─────────────────────────────────────────────────────────
$emp_stmt = oci_parse($conn,
    "SELECT e.emp_id, e.emp_name, e.designation, e.emp_status, e.email,
            d.dept_name
     FROM   EMPLOYEE   e
     JOIN   DEPARTMENT d ON e.dept_id = d.dept_id
     WHERE  e.emp_id = :emp_id");
oci_bind_by_name($emp_stmt, ':emp_id', $emp_id);
oci_execute($emp_stmt);
$emp = oci_fetch_assoc($emp_stmt);

// Bail out if, for any reason, the record doesn't belong to this session user.
if (!$emp) {
    session_destroy();
    header("Location: index.php");
    exit();
}

// ── Salary structure ─────────────────────────────────────────────────────────
$sal_stmt = oci_parse($conn,
    "SELECT emp_id, basic_salary,
            hra_pct, da_pct, ta_fixed, effective_from,
            ROUND(basic_salary * hra_pct / 100)                              AS hra_amt,
            ROUND(basic_salary * da_pct  / 100)                              AS da_amt,
            ROUND(basic_salary
                  + (basic_salary * hra_pct / 100)
                  + (basic_salary * da_pct  / 100)
                  + ta_fixed)                                                 AS gross
     FROM   SALARY_STRUCTURE
     WHERE  emp_id = :emp_id");
oci_bind_by_name($sal_stmt, ':emp_id', $emp_id);
oci_execute($sal_stmt);
$sal = oci_fetch_assoc($sal_stmt);

// ── Attendance history ───────────────────────────────────────────────────────
$att_stmt = oci_parse($conn,
    "SELECT att_month, days_present, days_absent, overtime_hrs
     FROM   ATTENDANCE
     WHERE  emp_id = :emp_id
     ORDER  BY att_month DESC");
oci_bind_by_name($att_stmt, ':emp_id', $emp_id);
oci_execute($att_stmt);
$att_records = [];
while ($row = oci_fetch_assoc($att_stmt)) {
    $att_records[] = $row;
}

// ── Payroll history ──────────────────────────────────────────────────────────
// Only select the columns the employee needs — never expose other employees' data.
$pay_stmt = oci_parse($conn,
    "SELECT TO_CHAR(pay_month,'YYYY-MM') AS pay_month_val, pay_month, gross_salary, total_deductions, net_pay, pay_status
     FROM   PAYROLL
     WHERE  emp_id = :emp_id
     ORDER  BY pay_month DESC");
oci_bind_by_name($pay_stmt, ':emp_id', $emp_id);
oci_execute($pay_stmt);
$pay_records = [];
while ($row = oci_fetch_assoc($pay_stmt)) {
    $pay_records[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Portal - Payroll System</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .emp-header {
            background: linear-gradient(135deg, #1a237e, #283593);
            border-radius: 16px;
            padding: 28px 32px;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 24px;
        }
        .emp-avatar {
            width: 64px; height: 64px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px; font-weight: 700; flex-shrink: 0;
        }
        .emp-header-info h2 { font-size: 20px; font-weight: 700; }
        .emp-header-info p  { font-size: 13px; opacity: 0.8; margin-top: 4px; }
        .emp-header-right { margin-left: auto; text-align: right; }
        .emp-header-right .net-pay { font-size: 28px; font-weight: 700; }
        .emp-header-right p { font-size: 12px; opacity: 0.75; }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }
        .info-card {
            background: #fff; border-radius: 12px; padding: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .info-card h4 {
            font-size: 13px; font-weight: 600; color: #1a237e;
            margin-bottom: 16px; padding-bottom: 10px;
            border-bottom: 1px solid #f0f0f0;
            display: flex; align-items: center; gap: 6px;
        }
        .info-row {
            display: flex; justify-content: space-between;
            padding: 7px 0; font-size: 13px;
            border-bottom: 1px solid #f9f9f9;
        }
        .info-row:last-child { border-bottom: none; }
        .info-row span:first-child { color: #888; }
        .info-row span:last-child  { font-weight: 500; color: #333; }
        .section-title {
            font-size: 15px; font-weight: 600; color: #1a237e;
            margin-bottom: 14px;
            display: flex; align-items: center; gap: 8px;
        }
        .pay-badge {
            display: inline-block; padding: 3px 10px;
            border-radius: 20px; font-size: 11px; font-weight: 500;
            background: #e8f5e9; color: #2e7d32;
        }
        .topbar-emp {
            background: #fff; padding: 14px 28px;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .topbar-emp h3 { font-size: 16px; font-weight: 600; color: #1a237e; }
    </style>
</head>
<body style="background:#f0f2f5;font-family:'Poppins',Arial,sans-serif;">

<!-- Top bar -->
<div class="topbar-emp">
    <div style="display:flex;align-items:center;gap:10px;">
        <span style="font-size:22px;">💼</span>
        <h3>Payroll System — Employee Portal</h3>
    </div>
    <div style="display:flex;align-items:center;gap:16px;">
        <span style="font-size:13px;color:#888;">
            👤 <?php echo htmlspecialchars($emp['EMP_NAME']); ?>
        </span>
        <a href="logout.php"
           style="background:#c62828;color:#fff;padding:8px 16px;
                  border-radius:8px;text-decoration:none;font-size:13px;">
            🚪 Logout
        </a>
    </div>
</div>

<div style="padding:28px;">

    <!-- Employee Header Card -->
    <div class="emp-header">
        <div class="emp-avatar">
            <?php echo strtoupper(substr($emp['EMP_NAME'], 0, 1)); ?>
        </div>
        <div class="emp-header-info">
            <h2><?php echo htmlspecialchars($emp['EMP_NAME']); ?></h2>
            <p>
                <?php echo htmlspecialchars($emp['DESIGNATION']); ?> &nbsp;•&nbsp;
                <?php echo htmlspecialchars($emp['DEPT_NAME']); ?>
            </p>
            <p style="margin-top:6px;">
                Employee ID: #<?php echo $emp['EMP_ID']; ?> &nbsp;•&nbsp;
                <?php echo htmlspecialchars($emp['EMAIL']); ?>
            </p>
        </div>
        <?php if ($sal): ?>
        <div class="emp-header-right">
            <div class="net-pay">₹<?php echo number_format($sal['GROSS']); ?></div>
            <p>Gross Salary / month</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Quick Apps/Actions -->
    <div style="background:#fff;border-radius:12px;padding:22px 28px;
                box-shadow:0 2px 12px rgba(0,0,0,0.07);margin-bottom:24px;
                display:flex;gap:16px;flex-wrap:wrap;align-items:center;">
        <div class="section-title" style="margin:0;margin-right:12px;">⚡ My Apps:</div>
        <a href="pages/my_payslip_tracker.php"
           style="background:#e8ecff;color:#1a237e;padding:10px 18px;
                  border-radius:10px;text-decoration:none;font-weight:600;font-size:13px;
                  display:flex;align-items:center;gap:6px;border:1px solid #cdd5ff;">
            📊 Live Pay Tracker
        </a>
        <a href="pages/my_attendance.php"
           style="background:#e8f5e9;color:#2e7d32;padding:10px 18px;
                  border-radius:10px;text-decoration:none;font-weight:600;font-size:13px;
                  display:flex;align-items:center;gap:6px;border:1px solid #c8e6c9;">
            📆 Attendance Calendar
        </a>
    </div>

    <!-- Info Grid -->
    <div class="info-grid">

        <!-- Personal Info -->
        <div class="info-card">
            <h4>👤 Personal Info</h4>
            <div class="info-row">
                <span>Employee ID</span>
                <span>#<?php echo $emp['EMP_ID']; ?></span>
            </div>
            <div class="info-row">
                <span>Department</span>
                <span><?php echo htmlspecialchars($emp['DEPT_NAME']); ?></span>
            </div>
            <div class="info-row">
                <span>Designation</span>
                <span><?php echo htmlspecialchars($emp['DESIGNATION']); ?></span>
            </div>
            <div class="info-row">
                <span>Status</span>
                <span style="color:#2e7d32;font-weight:600;">
                    ✅ <?php echo htmlspecialchars($emp['EMP_STATUS']); ?>
                </span>
            </div>
            <div class="info-row">
                <span>Email</span>
                <span><?php echo htmlspecialchars($emp['EMAIL']); ?></span>
            </div>
        </div>

        <!-- Salary Structure -->
        <?php if ($sal): ?>
        <div class="info-card">
            <h4>💰 Salary Structure</h4>
            <div class="info-row">
                <span>Basic Salary</span>
                <span>₹<?php echo number_format($sal['BASIC_SALARY']); ?></span>
            </div>
            <div class="info-row">
                <span>HRA (<?php echo (int)$sal['HRA_PCT']; ?>%)</span>
                <span>₹<?php echo number_format($sal['HRA_AMT']); ?></span>
            </div>
            <div class="info-row">
                <span>DA (<?php echo (int)$sal['DA_PCT']; ?>%)</span>
                <span>₹<?php echo number_format($sal['DA_AMT']); ?></span>
            </div>
            <div class="info-row">
                <span>Transport Allow.</span>
                <span>₹<?php echo number_format($sal['TA_FIXED']); ?></span>
            </div>
            <div class="info-row"
                 style="border-top:2px solid #e8ecff;margin-top:6px;padding-top:10px;">
                <span style="font-weight:600;color:#1a237e;">Gross Salary</span>
                <span style="font-weight:700;color:#1a237e;font-size:15px;">
                    ₹<?php echo number_format($sal['GROSS']); ?>
                </span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Latest Attendance -->
        <div class="info-card">
            <h4>📅 Latest Attendance</h4>
            <?php if (!empty($att_records)):
                $latest = $att_records[0]; ?>
            <div class="info-row">
                <span>Month</span>
                <span><?php echo date('M-Y', strtotime($latest['ATT_MONTH'])); ?></span>
            </div>
            <div class="info-row">
                <span>Days Present</span>
                <span style="color:#2e7d32;font-weight:600;">
                    <?php echo (int)$latest['DAYS_PRESENT']; ?> days
                </span>
            </div>
            <div class="info-row">
                <span>Days Absent</span>
                <span style="color:#c62828;font-weight:600;">
                    <?php echo (int)$latest['DAYS_ABSENT']; ?> days
                </span>
            </div>
            <div class="info-row">
                <span>Overtime Hours</span>
                <span style="color:#e65100;font-weight:600;">
                    <?php echo (int)$latest['OVERTIME_HRS']; ?> hrs
                </span>
            </div>
            <?php else: ?>
            <p style="color:#aaa;font-size:13px;">No attendance records found.</p>
            <?php endif; ?>
        </div>

    </div><!-- /info-grid -->

    <!-- Attendance History Table -->
    <div style="background:#fff;border-radius:12px;
                box-shadow:0 2px 12px rgba(0,0,0,0.07);
                overflow:hidden;margin-bottom:24px;">
        <div style="padding:16px 22px;border-bottom:1px solid #f0f0f0;">
            <div class="section-title" style="margin:0;">📅 Attendance History</div>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr style="background:#f5f7ff;">
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Month</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Days Present</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Days Absent</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Overtime Hrs</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($att_records)):
                    foreach ($att_records as $att): ?>
                    <tr style="border-bottom:1px solid #f5f5f5;">
                        <td style="padding:13px 16px;font-size:13px;">
                            <span style="background:#e3f2fd;color:#1565c0;
                                         padding:3px 10px;border-radius:20px;font-size:12px;">
                                <?php echo date('M-Y', strtotime($att['ATT_MONTH'])); ?>
                            </span>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;color:#2e7d32;font-weight:500;">
                            <?php echo (int)$att['DAYS_PRESENT']; ?> days
                        </td>
                        <td style="padding:13px 16px;font-size:13px;color:#c62828;font-weight:500;">
                            <?php echo (int)$att['DAYS_ABSENT']; ?> days
                        </td>
                        <td style="padding:13px 16px;font-size:13px;color:#e65100;font-weight:500;">
                            <?php echo (int)$att['OVERTIME_HRS']; ?> hrs
                        </td>
                    </tr>
                    <?php endforeach;
                else: ?>
                    <tr>
                        <td colspan="4"
                            style="text-align:center;color:#aaa;padding:30px;">
                            No attendance records found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Payroll History -->
    <div style="background:#fff;border-radius:12px;
                box-shadow:0 2px 12px rgba(0,0,0,0.07);overflow:hidden;">
        <div style="padding:16px 22px;border-bottom:1px solid #f0f0f0;
                    display:flex;justify-content:space-between;align-items:center;">
            <div class="section-title" style="margin:0;">📊 Payroll History</div>
            <a href="modules/payslip.php"
               style="background:#1a237e;color:#fff;padding:8px 16px;
                      border-radius:8px;text-decoration:none;font-size:13px;">
                🧾 View Payslips
            </a>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr style="background:#f5f7ff;">
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Month</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Gross Salary</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Deductions</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Net Pay</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Status</th>
                        <th style="padding:12px 16px;text-align:left;font-size:12px;font-weight:600;color:#1a237e;text-transform:uppercase;border-bottom:1px solid #e8ecff;">Payslip</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($pay_records)):
                    foreach ($pay_records as $pay): ?>
                    <tr style="border-bottom:1px solid #f5f5f5;">
                        <td style="padding:13px 16px;font-size:13px;">
                            <span style="background:#e3f2fd;color:#1565c0;
                                         padding:3px 10px;border-radius:20px;font-size:12px;">
                                <?php echo date('M-Y', strtotime($pay['PAY_MONTH'])); ?>
                            </span>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;">
                            ₹<?php echo number_format($pay['GROSS_SALARY']); ?>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;color:#c62828;">
                            -₹<?php echo number_format($pay['TOTAL_DEDUCTIONS']); ?>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;">
                            <strong style="color:#2e7d32;">
                                ₹<?php echo number_format($pay['NET_PAY']); ?>
                            </strong>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;">
                            <span class="pay-badge">
                                <?php echo htmlspecialchars($pay['PAY_STATUS']); ?>
                            </span>
                        </td>
                        <td style="padding:13px 16px;font-size:13px;">
                            <!--
                                IMPORTANT: modules/payslip.php MUST also verify
                                that the requested record belongs to the
                                session employee before rendering anything.
                                The link below passes emp_id and month;
                                the real access-control check must live server-side.
                            -->
                            <a href="modules/payslip.php?emp_id=<?php echo (int)$emp['EMP_ID']; ?>&month=<?php echo $pay['PAY_MONTH_VAL']; ?>"
                               style="background:#1a237e;color:#fff;
                                      padding:5px 12px;border-radius:6px;
                                      text-decoration:none;font-size:12px;">
                                🧾 View
                            </a>
                        </td>
                    </tr>
                    <?php endforeach;
                else: ?>
                    <tr>
                        <td colspan="6"
                            style="text-align:center;color:#aaa;padding:30px;">
                            No payroll records found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div><!-- /padding wrapper -->
</body>
</html>
<?php
//done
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

// Department wise payroll summary
$dept_stmt = oci_parse($conn, "SELECT d.dept_name,
    COUNT(DISTINCT e.emp_id) AS emp_count,
    NVL(SUM(p.gross_salary),0) AS total_gross,
    NVL(SUM(p.total_deductions),0) AS total_ded,
    NVL(SUM(p.net_pay),0) AS total_net,
    NVL(ROUND(AVG(p.net_pay)),0) AS avg_net
    FROM DEPARTMENT d
    LEFT JOIN EMPLOYEE e ON d.dept_id = e.dept_id
    LEFT JOIN PAYROLL p  ON e.emp_id  = p.emp_id
    GROUP BY d.dept_name
    ORDER BY total_net DESC");
oci_execute($dept_stmt);
$dept_data = [];
while ($row = oci_fetch_assoc($dept_stmt)) {
    $dept_data[] = $row;
}

// Top 5 earners
$top_stmt = oci_parse($conn, "SELECT e.emp_name, e.designation,
    d.dept_name, p.net_pay, p.gross_salary
    FROM PAYROLL p
    JOIN EMPLOYEE e   ON p.emp_id  = e.emp_id
    JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    WHERE ROWNUM <= 5
    ORDER BY p.net_pay DESC");
oci_execute($top_stmt);
$top_earners = [];
while ($row = oci_fetch_assoc($top_stmt)) {
    $top_earners[] = $row;
}

// Monthly payroll trend
$trend_stmt = oci_parse($conn, "SELECT TO_CHAR(pay_month,'Mon-YYYY') AS month,
    COUNT(*) AS emp_count,
    SUM(gross_salary) AS total_gross,
    SUM(net_pay) AS total_net
    FROM PAYROLL
    GROUP BY TO_CHAR(pay_month,'Mon-YYYY'), pay_month
    ORDER BY pay_month");
oci_execute($trend_stmt);
$trend_data = [];
while ($row = oci_fetch_assoc($trend_stmt)) {
    $trend_data[] = $row;
}

// Overall summary
$summary_stmt = oci_parse($conn, "SELECT
    COUNT(DISTINCT e.emp_id)   AS total_emp,
    COUNT(DISTINCT d.dept_id)  AS total_dept,
    NVL(SUM(p.gross_salary),0) AS total_gross,
    NVL(SUM(p.net_pay),0)      AS total_net,
    NVL(MAX(p.net_pay),0)      AS max_net,
    NVL(MIN(p.net_pay),0)      AS min_net
    FROM EMPLOYEE e
    LEFT JOIN DEPARTMENT d ON e.dept_id = d.dept_id
    LEFT JOIN PAYROLL p    ON e.emp_id  = p.emp_id");
oci_execute($summary_stmt);
$summary = oci_fetch_assoc($summary_stmt);

// Status wise count
$status_stmt = oci_parse($conn, "SELECT emp_status, COUNT(*) AS cnt
    FROM EMPLOYEE GROUP BY emp_status");
oci_execute($status_stmt);
$status_data = [];
while ($row = oci_fetch_assoc($status_stmt)) {
    $status_data[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
    <style>
        .report-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }
        .chart-card {
            background: #fff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .chart-card h4 {
            font-size: 15px;
            font-weight: 600;
            color: #1a237e;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .chart-wrap {
            position: relative;
            height: 260px;
        }
        .summary-banner {
            background: linear-gradient(135deg, #1a237e, #283593);
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 24px;
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 16px;
            color: #fff;
        }
        .banner-item { text-align: center; }
        .banner-item h3 { font-size: 20px; font-weight: 700; }
        .banner-item p  { font-size: 11px; opacity: 0.75; margin-top: 4px; }
        .banner-divider { width: 1px; background: rgba(255,255,255,0.2); }
        .top-earner-row {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 0;
            border-bottom: 1px solid #f5f5f5;
        }
        .top-earner-row:last-child { border-bottom: none; }
        .earner-rank {
            width: 32px; height: 32px;
            border-radius: 50%;
            background: #1a237e; color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px; font-weight: 600; flex-shrink: 0;
        }
        .earner-rank.gold   { background: #f9a825; }
        .earner-rank.silver { background: #78909c; }
        .earner-rank.bronze { background: #a1887f; }
        .earner-info { flex: 1; }
        .earner-info .name { font-size: 14px; font-weight: 500; color: #333; }
        .earner-info .role { font-size: 12px; color: #888; margin-top: 2px; }
        .earner-pay { text-align: right; }
        .earner-pay .net   { font-size: 15px; font-weight: 700; color: #1a237e; }
        .earner-pay .gross { font-size: 11px; color: #aaa; margin-top: 2px; }
        .dept-bar { margin-bottom: 14px; }
        .dept-bar-header {
            display: flex; justify-content: space-between;
            font-size: 13px; margin-bottom: 6px;
        }
        .dept-bar-header span:first-child { font-weight: 500; color: #333; }
        .dept-bar-header span:last-child  { color: #1a237e; font-weight: 600; }
        .dept-bar-track {
            height: 8px; background: #f0f0f0;
            border-radius: 4px; overflow: hidden;
        }
        .dept-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #1a237e, #3949ab);
            border-radius: 4px; transition: width 1s ease;
        }
        @media print {
            .sidebar, .topbar, .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; }
        }
    </style>
</head>
<body>
<div class="wrapper">

    <!-- SIDEBAR — admin sees all links -->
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
            <li><a href="salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
            <li><a href="reports.php" class="active"><span class="menu-icon">📈</span> Reports</a></li>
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
            <h3>📈 Payroll Reports</h3>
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
                <button onclick="window.print()"
                    class="btn btn-primary btn-sm no-print">
                    🖨️ Print Report
                </button>
                <a href="../logout.php" class="btn btn-danger btn-sm no-print">
                    🚪 Logout
                </a>
            </div>
        </div>

        <div class="content">

            <!-- Summary Banner -->
            <div class="summary-banner">
                <div class="banner-item">
                    <h3><?php echo $summary['TOTAL_EMP']; ?></h3>
                    <p>Total Employees</p>
                </div>
                <div class="banner-item">
                    <h3><?php echo $summary['TOTAL_DEPT']; ?></h3>
                    <p>Departments</p>
                </div>
                <div class="banner-item">
                    <h3>₹<?php echo number_format($summary['TOTAL_GROSS']/100000, 1); ?>L</h3>
                    <p>Total Gross Paid</p>
                </div>
                <div class="banner-item">
                    <h3>₹<?php echo number_format($summary['TOTAL_NET']/100000, 1); ?>L</h3>
                    <p>Total Net Paid</p>
                </div>
                <div class="banner-item">
                    <h3>₹<?php echo number_format($summary['MAX_NET']); ?></h3>
                    <p>Highest Net Pay</p>
                </div>
                <div class="banner-item">
                    <h3>₹<?php echo number_format($summary['MIN_NET']); ?></h3>
                    <p>Lowest Net Pay</p>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="report-grid">
                <div class="chart-card">
                    <h4>🏢 Department wise Net Pay</h4>
                    <div class="chart-wrap">
                        <canvas id="deptChart"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <h4>👥 Employee Status</h4>
                    <div class="chart-wrap">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Department breakdown bars + Top earners -->
            <div class="report-grid">
                <div class="chart-card">
                    <h4>📊 Department Salary Breakdown</h4>
                    <?php
                    $max_net = max(array_column($dept_data, 'TOTAL_NET')) ?: 1;
                    foreach ($dept_data as $dept):
                        if ($dept['TOTAL_NET'] == 0) continue;
                        $pct = round(($dept['TOTAL_NET'] / $max_net) * 100);
                    ?>
                    <div class="dept-bar">
                        <div class="dept-bar-header">
                            <span>
                                <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                <small style="color:#aaa;">
                                    (<?php echo $dept['EMP_COUNT']; ?> employees)
                                </small>
                            </span>
                            <span>₹<?php echo number_format($dept['TOTAL_NET']); ?></span>
                        </div>
                        <div class="dept-bar-track">
                            <div class="dept-bar-fill" style="width:<?php echo $pct; ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="chart-card">
                    <h4>🏆 Top 5 Earners</h4>
                    <?php
                    $rank_colors = ['gold', 'silver', 'bronze', '', ''];
                    foreach ($top_earners as $i => $earner):
                    ?>
                    <div class="top-earner-row">
                        <div class="earner-rank <?php echo $rank_colors[$i]; ?>">
                            <?php echo $i + 1; ?>
                        </div>
                        <div class="earner-info">
                            <div class="name">
                                <?php echo htmlspecialchars($earner['EMP_NAME']); ?>
                            </div>
                            <div class="role">
                                <?php echo htmlspecialchars($earner['DESIGNATION']); ?> •
                                <?php echo htmlspecialchars($earner['DEPT_NAME']); ?>
                            </div>
                        </div>
                        <div class="earner-pay">
                            <div class="net">
                                ₹<?php echo number_format($earner['NET_PAY']); ?>
                            </div>
                            <div class="gross">
                                Gross: ₹<?php echo number_format($earner['GROSS_SALARY']); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Full Department Table -->
            <div class="table-card">
                <div class="table-header">
                    <h4>📋 Complete Department Report</h4>
                    <span style="font-size:13px;color:#888;">All departments</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Employees</th>
                                <th>Total Gross</th>
                                <th>Total Deductions</th>
                                <th>Total Net Pay</th>
                                <th>Avg Net Pay</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dept_data as $dept): ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($dept['DEPT_NAME']); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span class="badge badge-info">
                                        <?php echo $dept['EMP_COUNT']; ?> employees
                                    </span>
                                </td>
                                <td>₹<?php echo number_format($dept['TOTAL_GROSS']); ?></td>
                                <td style="color:#c62828;">
                                    ₹<?php echo number_format($dept['TOTAL_DED']); ?>
                                </td>
                                <td>
                                    <strong style="color:#2e7d32;">
                                        ₹<?php echo number_format($dept['TOTAL_NET']); ?>
                                    </strong>
                                </td>
                                <td>₹<?php echo number_format($dept['AVG_NET']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
const deptLabels = <?php echo json_encode(array_column($dept_data, 'DEPT_NAME')); ?>;
const deptNets   = <?php echo json_encode(array_map(function($d){ return (int)$d['TOTAL_NET']; }, $dept_data)); ?>;

new Chart(document.getElementById('deptChart'), {
    type: 'bar',
    data: {
        labels: deptLabels,
        datasets: [{
            label: 'Net Pay (₹)',
            data: deptNets,
            backgroundColor: [
                '#1a237e','#283593','#303f9f',
                '#3949ab','#3f51b5','#5c6bc0',
                '#7986cb','#9fa8da'
            ],
            borderRadius: 6,
            borderSkipped: false
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { callback: v => '₹' + (v/1000) + 'K' }
            },
            x: { ticks: { font: { size: 11 } } }
        }
    }
});

const statusLabels = <?php echo json_encode(array_column($status_data, 'EMP_STATUS')); ?>;
const statusCounts = <?php echo json_encode(array_map(function($s){ return (int)$s['CNT']; }, $status_data)); ?>;

new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: statusLabels,
        datasets: [{
            data: statusCounts,
            backgroundColor: ['#2e7d32', '#c62828', '#f57f17'],
            borderWidth: 0,
            hoverOffset: 8
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: { font: { size: 12 }, padding: 16 }
            }
        },
        cutout: '65%'
    }
});
</script>
<script src="../js/main.js"></script>
</body>
</html>
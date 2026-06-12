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

// ── 1. Department wise stats ──────────────────────────────────
$deptSql = oci_parse($conn,
    "SELECT d.dept_name, 
            MAX(m.emp_name)                        AS manager_name,
            COUNT(e.emp_id)                        AS emp_count,
            NVL(MAX(s.basic_salary),0)             AS max_salary,
            NVL(MIN(s.basic_salary),0)             AS min_salary,
            NVL(ROUND(AVG(s.basic_salary)),0)      AS avg_salary,
            NVL(SUM(s.basic_salary),0)             AS total_salary
     FROM DEPARTMENT d
     LEFT JOIN EMPLOYEE m        ON d.manager_id = m.emp_id
     LEFT JOIN EMPLOYEE e        ON e.dept_id    = d.dept_id
                                AND e.emp_status = 'Active'
     LEFT JOIN SALARY_STRUCTURE s ON s.emp_id   = e.emp_id
     GROUP BY d.dept_name
     ORDER BY avg_salary DESC");
oci_execute($deptSql);
$deptStats = [];
while ($r = oci_fetch_assoc($deptSql)) $deptStats[] = $r;

// ── 2. Top earner per department ─────────────────────────────
$topSql = oci_parse($conn,
    "SELECT d.dept_name, e.emp_name, e.designation, s.basic_salary
     FROM EMPLOYEE e
     JOIN DEPARTMENT d        ON e.dept_id = d.dept_id
     JOIN SALARY_STRUCTURE s  ON s.emp_id  = e.emp_id
     WHERE e.emp_status = 'Active'
       AND s.basic_salary = (
           SELECT MAX(s2.basic_salary)
           FROM EMPLOYEE e2
           JOIN SALARY_STRUCTURE s2 ON s2.emp_id = e2.emp_id
           WHERE e2.dept_id = e.dept_id
             AND e2.emp_status  = 'Active'
       )
     ORDER BY s.basic_salary DESC");
oci_execute($topSql);
$topEarners = [];
while ($r = oci_fetch_assoc($topSql)) $topEarners[] = $r;

// ── 3. Overall company stats ─────────────────────────────────
$overallSql = oci_parse($conn,
    "SELECT COUNT(e.emp_id)                   AS total_emp,
            NVL(MAX(s.basic_salary),0)        AS highest_sal,
            NVL(ROUND(AVG(s.basic_salary)),0) AS avg_sal,
            NVL(SUM(s.basic_salary),0)        AS payroll_bill
     FROM EMPLOYEE e
     LEFT JOIN SALARY_STRUCTURE s ON s.emp_id = e.emp_id
     WHERE e.emp_status = 'Active'");
oci_execute($overallSql);
$overall = oci_fetch_assoc($overallSql);

// ── 4. Salary range buckets ───────────────────────────────────
$bucketSql = oci_parse($conn,
    "SELECT
        SUM(CASE WHEN s.basic_salary < 20000                          THEN 1 ELSE 0 END) AS below_20k,
        SUM(CASE WHEN s.basic_salary BETWEEN 20000 AND 39999          THEN 1 ELSE 0 END) AS s20_40k,
        SUM(CASE WHEN s.basic_salary BETWEEN 40000 AND 59999          THEN 1 ELSE 0 END) AS s40_60k,
        SUM(CASE WHEN s.basic_salary BETWEEN 60000 AND 79999          THEN 1 ELSE 0 END) AS s60_80k,
        SUM(CASE WHEN s.basic_salary >= 80000                         THEN 1 ELSE 0 END) AS above_80k
     FROM EMPLOYEE e
     JOIN SALARY_STRUCTURE s ON s.emp_id = e.emp_id
     WHERE e.emp_status = 'Active'");
oci_execute($bucketSql);
$buckets = oci_fetch_assoc($bucketSql);

// ── 5. Highest avg salary department (trophy) ────────────────
$maxAvgDept = !empty($deptStats) ? $deptStats[0]['DEPT_NAME'] : '—';
$maxAvgAmt  = !empty($deptStats) ? $deptStats[0]['AVG_SALARY'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Analytics - Payroll System</title>
    <link rel="stylesheet" href="../css/style.css">
    <!-- Chart.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <style>
        /* ── Hero strip ──────────────────────────────── */
        .hero-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 26px;
        }
        .hero-box {
            background: #fff;
            border-radius: 14px;
            padding: 22px 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
            text-align: center;
            border-top: 4px solid #1a237e;
            transition: transform 0.2s;
        }
        .hero-box:hover { transform: translateY(-3px); }
        .hero-box .icon { font-size: 30px; margin-bottom: 8px; }
        .hero-box .num  {
            font-size: 28px; font-weight: 700;
            color: #1a237e; line-height: 1;
        }
        .hero-box .lbl  { font-size: 12px; color: #888; margin-top: 5px; }

        /* ── Trophy card ─────────────────────────────── */
        .trophy-card {
            background: linear-gradient(135deg, #f57f17, #ff8f00);
            color: #fff;
            border-radius: 14px;
            padding: 22px 28px;
            margin-bottom: 26px;
            display: flex;
            align-items: center;
            gap: 20px;
            box-shadow: 0 4px 20px rgba(245,127,23,0.35);
        }
        .trophy-card .trophy-icon { font-size: 52px; }
        .trophy-card .trophy-label {
            font-size: 12px; opacity: 0.85;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .trophy-card .trophy-dept {
            font-size: 26px; font-weight: 700; line-height: 1.2;
        }
        .trophy-card .trophy-amt {
            font-size: 16px; opacity: 0.9; margin-top: 4px;
        }

        /* ── Charts row ──────────────────────────────── */
        .charts-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 26px;
        }
        .chart-card {
            background: #fff;
            border-radius: 14px;
            padding: 22px 24px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        }
        .chart-card h4 {
            font-size: 14px; font-weight: 600;
            color: #1a237e; margin-bottom: 16px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e8ecff;
        }
        .chart-wrap { position: relative; height: 260px; }

        /* ── Dept table ──────────────────────────────── */
        .rank-badge {
            width: 28px; height: 28px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px; font-weight: 700;
            color: #fff;
        }
        .rank-1 { background: #f9a825; }
        .rank-2 { background: #9e9e9e; }
        .rank-3 { background: #8d6e63; }
        .rank-n { background: #1a237e; }

        /* ── Salary bar in table ─────────────────────── */
        .sal-bar-wrap {
            display: flex; align-items: center; gap: 10px;
        }
        .sal-bar-bg {
            flex: 1; height: 8px;
            background: #f0f2f5; border-radius: 4px;
            overflow: hidden;
        }
        .sal-bar-fill {
            height: 100%; border-radius: 4px;
            background: linear-gradient(90deg, #1a237e, #42a5f5);
        }

        /* ── Top earners ─────────────────────────────── */
        .earner-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            padding: 18px 22px;
        }
        .earner-box {
            background: #f5f7ff;
            border-radius: 12px;
            padding: 16px 18px;
            border-left: 4px solid #1a237e;
        }
        .earner-box .dept-tag {
            font-size: 11px; font-weight: 600;
            color: #1a237e; text-transform: uppercase;
            letter-spacing: 0.4px; margin-bottom: 6px;
        }
        .earner-box .e-name {
            font-size: 14px; font-weight: 600; color: #333;
        }
        .earner-box .e-desig {
            font-size: 11px; color: #888; margin-top: 2px;
        }
        .earner-box .e-sal {
            font-size: 20px; font-weight: 700;
            color: #1a237e; margin-top: 8px;
        }

        /* ── Bucket bars ─────────────────────────────── */
        .bucket-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 12px;
            padding: 18px 22px;
        }
        .bucket-box {
            text-align: center;
            background: #f5f7ff;
            border-radius: 12px;
            padding: 16px 10px;
        }
        .bucket-box .b-num {
            font-size: 32px; font-weight: 700; color: #1a237e;
        }
        .bucket-box .b-range {
            font-size: 11px; color: #888; margin-top: 4px;
        }
        .bucket-box .b-bar-wrap {
            height: 6px; background: #e0e0e0;
            border-radius: 4px; margin-top: 10px; overflow: hidden;
        }
        .bucket-box .b-bar-fill {
            height: 100%; border-radius: 4px;
            background: linear-gradient(90deg, #1a237e, #42a5f5);
        }

        @media (max-width: 900px) {
            .hero-strip    { grid-template-columns: repeat(2,1fr); }
            .charts-row    { grid-template-columns: 1fr; }
            .earner-grid   { grid-template-columns: 1fr 1fr; }
            .bucket-grid   { grid-template-columns: repeat(3,1fr); }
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
            <li><a href="../modules/employees.php"><span class="menu-icon">👥</span> Employees</a></li>
            <li><a href="../modules/departments.php"><span class="menu-icon">🏢</span> Departments</a></li>
            <li><a href="../modules/attendance.php"><span class="menu-icon">📅</span> Attendance</a></li>
            <li><a href="../modules/daily_attendance.php"><span class="menu-icon">📝</span> Daily Track</a></li>
            <li><a href="../modules/salary.php"><span class="menu-icon">💰</span> Salary Structure</a></li>
            <li><a href="../modules/payroll.php"><span class="menu-icon">📊</span> Payroll</a></li>
            <li><a href="../modules/payslip.php"><span class="menu-icon">🧾</span> Payslip</a></li>
            <li><a href="../modules/reports.php"><span class="menu-icon">📈</span> Reports</a></li>
            <li><a href="dept_analytics.php" class="active"><span class="menu-icon">🏢</span> Dept Analytics</a></li>
            <li><a href="my_attendance.php"><span class="menu-icon">📆</span> Attendance View</a></li>
            <li><a href="my_payslip_tracker.php"><span class="menu-icon">📊</span> Pay Tracker</a></li>
        </ul>
        <div class="sidebar-footer">© 2026 Payroll System</div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="topbar">
            <h3>🏢 Department Analytics</h3>
            <div class="topbar-right">
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['user'],0,1)); ?>
                    </div>
                    <div>
                        <div style="font-weight:500;">
                            <?php echo htmlspecialchars($_SESSION['user']); ?>
                        </div>
                        <div style="font-size:11px;color:#888;">🔑 Admin</div>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-danger btn-sm">🚪 Logout</a>
            </div>
        </div>

        <div class="content">

            <!-- ── Hero Stats ── -->
            <div class="hero-strip">
                <div class="hero-box">
                    <div class="icon">👥</div>
                    <div class="num"><?php echo number_format($overall['TOTAL_EMP']); ?></div>
                    <div class="lbl">Total Active Employees</div>
                </div>
                <div class="hero-box">
                    <div class="icon">🏢</div>
                    <div class="num"><?php echo count($deptStats); ?></div>
                    <div class="lbl">Departments</div>
                </div>
                <div class="hero-box">
                    <div class="icon">💰</div>
                    <div class="num">₹<?php echo number_format($overall['HIGHEST_SAL']); ?></div>
                    <div class="lbl">Highest Salary</div>
                </div>
                <div class="hero-box">
                    <div class="icon">📊</div>
                    <div class="num">₹<?php echo number_format($overall['AVG_SAL']); ?></div>
                    <div class="lbl">Company Avg Salary</div>
                </div>
            </div>

            <!-- ── Trophy: Highest Avg Salary Dept ── -->
            <div class="trophy-card">
                <div class="trophy-icon">🏆</div>
                <div>
                    <div class="trophy-label">Highest Average Salary Department</div>
                    <div class="trophy-dept"><?php echo htmlspecialchars($maxAvgDept); ?></div>
                    <div class="trophy-amt">
                        Avg ₹<?php echo number_format($maxAvgAmt); ?> / month
                    </div>
                </div>
                <div style="margin-left:auto;text-align:right;opacity:0.85;">
                    <div style="font-size:13px;">Total Monthly Payroll Bill</div>
                    <div style="font-size:28px;font-weight:700;">
                        ₹<?php echo number_format($overall['PAYROLL_BILL']); ?>
                    </div>
                </div>
            </div>

            <!-- ── Charts ── -->
            <?php
            // Prepare JS data from PHP
            $chartLabels  = [];
            $chartAvg     = [];
            $chartMax     = [];
            $chartCount   = [];
            $chartTotal   = [];
            foreach ($deptStats as $ds) {
                $chartLabels[] = $ds['DEPT_NAME'];
                $chartAvg[]    = (int)$ds['AVG_SALARY'];
                $chartMax[]    = (int)$ds['MAX_SALARY'];
                $chartCount[]  = (int)$ds['EMP_COUNT'];
                $chartTotal[]  = (int)$ds['TOTAL_SALARY'];
            }
            $labelsJson = json_encode($chartLabels);
            $avgJson    = json_encode($chartAvg);
            $maxJson    = json_encode($chartMax);
            $countJson  = json_encode($chartCount);
            ?>
            <div class="charts-row">
                <!-- Avg vs Max salary bar chart -->
                <div class="chart-card">
                    <h4>📊 Avg vs Max Salary by Department</h4>
                    <div class="chart-wrap">
                        <canvas id="salaryChart"></canvas>
                    </div>
                </div>
                <!-- Employee count pie chart -->
                <div class="chart-card">
                    <h4>👥 Employee Distribution by Department</h4>
                    <div class="chart-wrap">
                        <canvas id="empChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- ── Department Table ── -->
            <div class="table-card" style="margin-bottom:26px;">
                <div class="table-header">
                    <h4>📋 Department-wise Salary Summary</h4>
                    <span style="font-size:12px;color:#888;">Ranked by Average Salary</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Department</th>
                                <th>Manager</th>
                                <th>Employees</th>
                                <th>Min Salary</th>
                                <th>Max Salary</th>
                                <th>Avg Salary</th>
                                <th>Avg vs Company</th>
                                <th>Monthly Bill</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $companyAvg = (int)$overall['AVG_SAL'];
                        $maxBill    = max(array_column($deptStats, 'TOTAL_SALARY') ?: [1]);
                        foreach ($deptStats as $i => $ds):
                            $rank     = $i + 1;
                            $rankCls  = $rank == 1 ? 'rank-1' : ($rank == 2 ? 'rank-2' : ($rank == 3 ? 'rank-3' : 'rank-n'));
                            $rankIcon = $rank == 1 ? '🥇' : ($rank == 2 ? '🥈' : ($rank == 3 ? '🥉' : $rank));
                            $billPct  = $maxBill > 0 ? round(($ds['TOTAL_SALARY'] / $maxBill) * 100) : 0;
                            $vsAvg    = $companyAvg > 0
                                ? round((($ds['AVG_SALARY'] - $companyAvg) / $companyAvg) * 100) : 0;
                            $vsColor  = $vsAvg >= 0 ? '#2e7d32' : '#c62828';
                            $vsSign   = $vsAvg >= 0 ? '+' : '';
                        ?>
                        <tr>
                            <td>
                                <span class="rank-badge <?php echo $rankCls; ?>">
                                    <?php echo $rankIcon; ?>
                                </span>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($ds['DEPT_NAME']); ?></strong>
                            </td>
                            <td>
                                <span style="font-size:13px;color:#555;">
                                    👤 <?php echo htmlspecialchars($ds['MANAGER_NAME'] ?: 'No Manager'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-info">
                                    <?php echo $ds['EMP_COUNT']; ?> emp
                                </span>
                            </td>
                            <td>₹<?php echo number_format($ds['MIN_SALARY']); ?></td>
                            <td>
                                <strong style="color:#1a237e;">
                                    ₹<?php echo number_format($ds['MAX_SALARY']); ?>
                                </strong>
                            </td>
                            <td>₹<?php echo number_format($ds['AVG_SALARY']); ?></td>
                            <td>
                                <span style="color:<?php echo $vsColor; ?>;font-weight:600;font-size:12px;">
                                    <?php echo $vsSign . $vsAvg; ?>% vs avg
                                </span>
                            </td>
                            <td>
                                <div class="sal-bar-wrap">
                                    <span style="font-size:12px;font-weight:600;white-space:nowrap;">
                                        ₹<?php echo number_format($ds['TOTAL_SALARY']); ?>
                                    </span>
                                    <div class="sal-bar-bg">
                                        <div class="sal-bar-fill"
                                             style="width:<?php echo $billPct; ?>%;">
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ── Top Earners per Department ── -->
            <div class="table-card" style="margin-bottom:26px;">
                <div class="table-header">
                    <h4>🌟 Top Earner in Each Department</h4>
                </div>
                <div class="earner-grid">
                    <?php foreach ($topEarners as $te): ?>
                    <div class="earner-box">
                        <div class="dept-tag">
                            🏢 <?php echo htmlspecialchars($te['DEPT_NAME']); ?>
                        </div>
                        <div class="e-name">
                            <?php echo htmlspecialchars($te['EMP_NAME']); ?>
                        </div>
                        <div class="e-desig">
                            <?php echo htmlspecialchars($te['DESIGNATION']); ?>
                        </div>
                        <div class="e-sal">
                            ₹<?php echo number_format($te['BASIC_SALARY']); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ── Salary Range Buckets ── -->
            <div class="table-card">
                <div class="table-header">
                    <h4>💰 Salary Distribution — All Employees</h4>
                </div>
                <?php
                $totalEmpForBucket = max(1, array_sum([
                    $buckets['BELOW_20K'], $buckets['S20_40K'],
                    $buckets['S40_60K'],  $buckets['S60_80K'],
                    $buckets['ABOVE_80K']
                ]));
                $bucketData = [
                    ['range'=>'Below ₹20k',    'count'=>$buckets['BELOW_20K']],
                    ['range'=>'₹20k – ₹40k',   'count'=>$buckets['S20_40K']],
                    ['range'=>'₹40k – ₹60k',   'count'=>$buckets['S40_60K']],
                    ['range'=>'₹60k – ₹80k',   'count'=>$buckets['S60_80K']],
                    ['range'=>'Above ₹80k',    'count'=>$buckets['ABOVE_80K']],
                ];
                ?>
                <div class="bucket-grid">
                    <?php foreach ($bucketData as $b):
                        $pct = round(($b['count'] / $totalEmpForBucket) * 100);
                    ?>
                    <div class="bucket-box">
                        <div class="b-num"><?php echo $b['count']; ?></div>
                        <div class="b-range"><?php echo $b['range']; ?></div>
                        <div class="b-bar-wrap">
                            <div class="b-bar-fill" style="width:<?php echo $pct; ?>%;"></div>
                        </div>
                        <div style="font-size:11px;color:#1a237e;font-weight:600;margin-top:4px;">
                            <?php echo $pct; ?>%
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
const labels  = <?php echo $labelsJson; ?>;
const avgData = <?php echo $avgJson; ?>;
const maxData = <?php echo $maxJson; ?>;
const cntData = <?php echo $countJson; ?>;

const colors = [
    '#1a237e','#283593','#303f9f','#3949ab',
    '#3f51b5','#5c6bc0','#7986cb','#9fa8da'
];

// ── Bar chart: Avg vs Max salary ──────────────────────────────
new Chart(document.getElementById('salaryChart'), {
    type: 'bar',
    data: {
        labels: labels,
        datasets: [
            {
                label: 'Avg Salary',
                data: avgData,
                backgroundColor: 'rgba(26,35,126,0.75)',
                borderRadius: 6,
            },
            {
                label: 'Max Salary',
                data: maxData,
                backgroundColor: 'rgba(66,165,245,0.75)',
                borderRadius: 6,
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { font: { family: 'Poppins', size: 11 } } },
            tooltip: {
                callbacks: {
                    label: ctx => ' ₹' + ctx.parsed.y.toLocaleString('en-IN')
                }
            }
        },
        scales: {
            y: {
                ticks: {
                    callback: v => '₹' + (v/1000).toFixed(0) + 'k',
                    font: { family: 'Poppins', size: 11 }
                },
                grid: { color: '#f0f0f0' }
            },
            x: {
                ticks: { font: { family: 'Poppins', size: 11 } },
                grid: { display: false }
            }
        }
    }
});

// ── Pie chart: Employee count ─────────────────────────────────
new Chart(document.getElementById('empChart'), {
    type: 'doughnut',
    data: {
        labels: labels,
        datasets: [{
            data: cntData,
            backgroundColor: colors,
            borderWidth: 2,
            borderColor: '#fff',
            hoverOffset: 8
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: { font: { family: 'Poppins', size: 11 }, padding: 14 }
            },
            tooltip: {
                callbacks: {
                    label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' employees'
                }
            }
        },
        cutout: '62%'
    }
});
</script>
</body>
</html>
<?php
/**
 * Script to generate dummy daily attendance for January and February 2026
 * for all active employees.
 */
require_once 'config/db_connect.php';
require_once 'modules/sync_helper.php';

// First, get all active employees
$emp_sql = "SELECT emp_id FROM EMPLOYEE WHERE emp_status = 'Active'";
$emp_stmt = oci_parse($conn, $emp_sql);
oci_execute($emp_stmt);
$employees = [];
while ($row = oci_fetch_assoc($emp_stmt)) {
    $employees[] = $row['EMP_ID'];
}

if (empty($employees)) {
    die("No active employees found.\n");
}

echo "Found " . count($employees) . " active employees.\n";

$months = [
    ['start' => '2026-01-01', 'end' => '2026-01-31'],
    ['start' => '2026-02-01', 'end' => '2026-02-28']
];

$statuses = ['Present', 'Present', 'Present', 'Present', 'Present', 'Absent', 'Half Day'];
$inserted_count = 0;

$insert_sql = "INSERT INTO DAILY_ATTENDANCE (emp_id, att_date, att_status) 
               VALUES (:emp_id, TO_DATE(:att_date, 'YYYY-MM-DD'), :status)";
$insert_stmt = oci_parse($conn, $insert_sql);

foreach ($months as $month_data) {
    $start_date = new DateTime($month_data['start']);
    $end_date = new DateTime($month_data['end']);
    
    echo "Processing for " . $start_date->format('F Y') . "...\n";
    
    // Iterate through all days in the month
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start_date, $interval, $end_date->modify('+1 day'));
    
    foreach ($period as $date) {
        $date_str = $date->format('Y-m-d');
        
        foreach ($employees as $emp_id) {
            // Check if record already exists to avoid unique constraint errors if any
            $check_sql = "SELECT COUNT(*) as cnt FROM DAILY_ATTENDANCE 
                          WHERE emp_id = :emp_id AND TRUNC(att_date) = TO_DATE(:att_date, 'YYYY-MM-DD')";
            $check_stmt = oci_parse($conn, $check_sql);
            oci_bind_by_name($check_stmt, ':emp_id', $emp_id);
            oci_bind_by_name($check_stmt, ':att_date', $date_str);
            oci_execute($check_stmt);
            $check_row = oci_fetch_assoc($check_stmt);
            
            if ($check_row['CNT'] == 0) {
                // Random status
                $rand_status = $statuses[array_rand($statuses)];
                
                oci_bind_by_name($insert_stmt, ':emp_id', $emp_id);
                oci_bind_by_name($insert_stmt, ':att_date', $date_str);
                oci_bind_by_name($insert_stmt, ':status', $rand_status);
                
                if (oci_execute($insert_stmt)) {
                    $inserted_count++;
                }
            }
        }
    }
}

echo "Successfully inserted $inserted_count dummy daily attendance records.\n";

// Now sync monthly attendance for these months
echo "Syncing monthly totals for Jan and Feb 2026...\n";
sync_daily_to_monthly($conn, '2026-01-01');
sync_daily_to_monthly($conn, '2026-02-01');
echo "Sync complete.\n";

?>

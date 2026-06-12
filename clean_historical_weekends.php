<?php
require_once 'config/db_connect.php';

echo "=== Cleaning Up Historical Weekend Attendance (Before March 2026) ===\n\n";

// 1. Delete weekend records before March 2026
$del_sql = "DELETE FROM DAILY_ATTENDANCE 
            WHERE TO_CHAR(ATT_DATE, 'DY', 'NLS_DATE_LANGUAGE=ENGLISH') IN ('SAT', 'SUN')
            AND TRUNC(ATT_DATE, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD')";
        
$del_stmt = oci_parse($conn, $del_sql);
if (oci_execute($del_stmt)) {
    $deleted_rows = oci_num_rows($del_stmt);
    echo "✅ Successfully deleted $deleted_rows weekend daily attendance records from before March 2026.\n";
} else {
    $e = oci_error($del_stmt);
    die("❌ Failed to delete weekend records: " . $e['message'] . "\n");
}

// 2. Find which months were affected so we can re-sync the monthly totals
$months_sql = "SELECT DISTINCT TRUNC(ATT_MONTH, 'MM') as sync_month 
               FROM ATTENDANCE 
               WHERE TRUNC(ATT_MONTH, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD') 
               ORDER BY sync_month";
$m_stmt = oci_parse($conn, $months_sql);
oci_execute($m_stmt);

require_once 'modules/sync_helper.php';
$months_to_sync = [];

while ($m_row = oci_fetch_assoc($m_stmt)) {
    $sync_month = date('Y-m-d', strtotime($m_row['SYNC_MONTH']));
    $months_to_sync[] = $sync_month;
}

if (!empty($months_to_sync)) {
    echo "\n=== Re-syncing Monthly Totals ===\n";
    foreach ($months_to_sync as $month) {
        echo "Syncing " . date('F Y', strtotime($month)) . "...\n";
        $synced = sync_daily_to_monthly($conn, $month);
        echo "  Synced $synced employee records.\n";
    }
} else {
    echo "\nℹ️ No historical monthly attendance records found to re-sync.\n";
}

echo "\nCleanup and sync complete!\n";
?>

<?php
require_once 'config/db_connect.php';

// First, get the count of records that will be deleted
$count_sql = "SELECT COUNT(*) AS cnt FROM DAILY_ATTENDANCE WHERE TO_CHAR(ATT_DATE, 'D') IN ('1', '7') AND TRUNC(ATT_DATE, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD')";
$count_stmt = oci_parse($conn, $count_sql);
oci_execute($count_stmt);
$row = oci_fetch_assoc($count_stmt);
echo "Records to delete: " . $row['CNT'] . "\n";

// Now delete them
$del_sql = "DELETE FROM DAILY_ATTENDANCE WHERE TO_CHAR(ATT_DATE, 'D') IN ('1', '7') AND TRUNC(ATT_DATE, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD')";
$del_stmt = oci_parse($conn, $del_sql);
if (oci_execute($del_stmt)) {
    echo "Weekend records before March 2026 deleted successfully.\n";
} else {
    $e = oci_error($del_stmt);
    echo "Failed: " . $e['message'] . "\n";
}

// Now need to re-sync all previous months where records were deleted
// Find distinct months that were affected
$months_sql = "SELECT DISTINCT TRUNC(ATT_DATE, 'MM') as sync_month FROM ATTENDANCE WHERE TRUNC(ATT_MONTH, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD') ORDER BY sync_month";
$m_stmt = oci_parse($conn, $months_sql);
oci_execute($m_stmt);

require_once 'modules/sync_helper.php';

while ($m_row = oci_fetch_assoc($m_stmt)) {
    $sync_month = date('Y-m-d', strtotime($m_row['SYNC_MONTH']));
    echo "Re-syncing month: " . $sync_month . "\n";
    $synced = sync_daily_to_monthly($conn, $sync_month);
    echo "  Synced: " . $synced . "\n";
}

echo "Done.\n";
?>

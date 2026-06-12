<?php
require_once 'config/db_connect.php';

$count_sql = "SELECT att_date, emp_id, att_status FROM DAILY_ATTENDANCE
              WHERE TO_CHAR(ATT_DATE, 'DY', 'NLS_DATE_LANGUAGE=ENGLISH') IN ('SAT', 'SUN')
              AND TRUNC(ATT_DATE, 'MM') < TO_DATE('2026-03-01', 'YYYY-MM-DD')";
$count_stmt = oci_parse($conn, $count_sql);
oci_execute($count_stmt);

while ($row = oci_fetch_assoc($count_stmt)) {
    echo $row['ATT_DATE'] . " - EMP: " . $row['EMP_ID'] . "\n";
}
echo "Done.\n";
?>

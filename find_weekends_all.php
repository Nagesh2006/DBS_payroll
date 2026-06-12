<?php
require_once 'config/db_connect.php';

$count_sql = "SELECT COUNT(*) AS cnt FROM DAILY_ATTENDANCE
              WHERE TO_CHAR(ATT_DATE, 'DY', 'NLS_DATE_LANGUAGE=ENGLISH') IN ('SAT', 'SUN')";
$count_stmt = oci_parse($conn, $count_sql);
oci_execute($count_stmt);
$row = oci_fetch_assoc($count_stmt);
echo "Total Weekend records in DAILY_ATTENDANCE: " . $row['CNT'] . "\n";
?>

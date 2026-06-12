<?php
require_once 'config/db_connect.php';

function check_table($conn, $table) {
    echo "--- Table: $table ---\n";
    $sql = "SELECT * FROM (SELECT * FROM $table) WHERE ROWNUM = 1";
    $stmt = oci_parse($conn, $sql);
    if (!oci_execute($stmt)) {
        $e = oci_error($stmt);
        echo "Error: " . $e['message'] . "\n";
        return;
    }
    $row = oci_fetch_assoc($stmt);
    if ($row) {
        print_r(array_keys($row));
    } else {
        echo "No data found to inspect columns.\n";
    }
    echo "\n";
}

check_table($conn, 'DAILY_ATTENDANCE');
check_table($conn, 'PAYROLL');
check_table($conn, 'ATTENDANCE');
check_table($conn, 'EMPLOYEE');
check_table($conn, 'DEPARTMENT');
check_table($conn, 'USERS');
check_table($conn, 'DEDUCTIONS');
check_table($conn, 'SALARY_STRUCTURE');
?>

<?php
require_once 'config/db_connect.php';

echo "=== Payroll Fix Verification ===\n";

$emp_id = 101; // Sample employee
$month = '2026-03-01';

// 1. Verify deletion allows re-entry
echo "1. Testing Re-entry after deletion...\n";
$del = oci_parse($conn, "DELETE FROM PAYROLL WHERE emp_id = :id AND TRUNC(pay_month,'MM') = TRUNC(TO_DATE(:m,'YYYY-MM-DD'),'MM')");
oci_bind_by_name($del, ':id', $emp_id);
oci_bind_by_name($del, ':m',  $month);
oci_execute($del);

// Now try to process
echo "   Attempting to process payroll for EMP 101/March...\n";
$proc = oci_parse($conn, "BEGIN PROC_CALCULATE_PAYROLL(:id, TO_DATE(:m,'YYYY-MM-DD')); END;");
oci_bind_by_name($proc, ':id', $emp_id);
oci_bind_by_name($proc, ':m',  $month);
if (oci_execute($proc)) {
    echo "   [PASS] Payroll processed successfully after deletion.\n";
} else {
    echo "   [FAIL] Could not process payroll.\n";
}

// 2. Verify duplicate check logic (PHP Simulation)
echo "\n2. Testing Duplicate Check Logic...\n";
$check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM PAYROLL WHERE emp_id = :id AND TRUNC(pay_month,'MM') = TRUNC(TO_DATE(:m,'YYYY-MM-DD'),'MM')");
oci_bind_by_name($check, ':id', $emp_id);
oci_bind_by_name($check, ':m',  $month);
oci_execute($check);
$row = oci_fetch_assoc($check);
if ($row['CNT'] > 0) {
    echo "   [PASS] Duplicate check correctly identified existing record (Count: " . $row['CNT'] . ").\n";
    echo "   System would now show: '❌ Payroll has already been processed...'\n";
} else {
    echo "   [FAIL] Duplicate check failed to find existing record.\n";
}
?>

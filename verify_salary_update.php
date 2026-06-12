<?php
require_once 'config/db_connect.php';

echo "=== SALARY UPDATE & AUDIT VERIFICATION ===\n";

// 1. Get an existing employee from Salary Structure
$s1 = oci_parse($conn, "SELECT emp_id, basic_salary FROM SALARY_STRUCTURE WHERE ROWNUM = 1");
oci_execute($s1);
$row = oci_fetch_assoc($s1);

if (!$row) {
    echo "No salary structures found to test. Please add one first.\n";
    exit();
}

$eid = $row['EMP_ID'];
$old_basic = $row['BASIC_SALARY'];
$new_basic = $old_basic + 1000;

echo "Found Employee #$eid with Basic: ₹$old_basic\n";
echo "Simulating Update to New Basic: ₹$new_basic...\n";

// 2. Perform Update (This should fire the trigger)
$up = oci_parse($conn, "UPDATE SALARY_STRUCTURE SET basic_salary = :nb WHERE emp_id = :eid");
oci_bind_by_name($up, ':nb', $new_basic);
oci_bind_by_name($up, ':eid', $eid);

if (oci_execute($up)) {
    echo "Update Success!\n";
} else {
    $e = oci_error($up);
    echo "Update Failed: " . $e['message'] . "\n";
    exit();
}

// 3. Check Audit Table
echo "Checking SALARY_AUDIT table for the change...\n";
$audit = oci_parse($conn, "SELECT * FROM SALARY_AUDIT WHERE emp_id = :eid ORDER BY audit_id DESC FETCH FIRST 1 ROWS ONLY");
oci_bind_by_name($audit, ':eid', $eid);
oci_execute($audit);
$alog = oci_fetch_assoc($audit);

if ($alog) {
    echo "\n[PASS] AUDIT LOG FOUND:\n";
    echo "  Audit ID: " . $alog['AUDIT_ID'] . "\n";
    echo "  Emp ID:   " . $alog['EMP_ID'] . "\n";
    echo "  Old Basic: ₹" . $alog['OLD_BASIC'] . "\n";
    echo "  New Basic: ₹" . $alog['NEW_BASIC'] . "\n";
    echo "  Changed By: " . $alog['CHANGED_BY'] . "\n";
} else {
    echo "\n[FAIL] No audit log found for this change!\n";
}
?>

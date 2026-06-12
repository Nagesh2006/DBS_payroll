<?php
require_once 'config/db_connect.php';

echo "=== Employee Statistics ===\n";
$s = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM EMPLOYEE");
oci_execute($s);
$r = oci_fetch_assoc($s);
echo "1. Total Employees (Base Table): " . $r['CNT'] . "\n";

echo "\n2. Department Counts (Base Table Join):\n";
$s2 = oci_parse($conn, "SELECT d.dept_name, COUNT(e.emp_id) as cnt 
                       FROM DEPARTMENT d LEFT JOIN EMPLOYEE e ON d.dept_id = e.dept_id 
                       GROUP BY d.dept_name");
oci_execute($s2);
while ($r2 = oci_fetch_assoc($s2)) echo "   " . $r2['DEPT_NAME'] . ": " . $r2['CNT'] . "\n";

echo "\n3. Department Counts (With Payroll Join - Potential Duplicates):\n";
$s3 = oci_parse($conn, "SELECT d.dept_name, COUNT(e.emp_id) as cnt, COUNT(DISTINCT e.emp_id) as distinct_cnt
                       FROM DEPARTMENT d 
                       LEFT JOIN EMPLOYEE e ON d.dept_id = e.dept_id 
                       LEFT JOIN PAYROLL p ON e.emp_id = p.emp_id
                       GROUP BY d.dept_name");
oci_execute($s3);
while ($r3 = oci_fetch_assoc($s3)) {
    echo "   " . $r3['DEPT_NAME'] . " | Current Count: " . $r3['CNT'] . " | Distinct Count: " . $r3['DISTINCT_CNT'] . "\n";
}
?>

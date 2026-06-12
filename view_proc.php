<?php
require_once 'config/db_connect.php';

$name = 'PROC_CALCULATE_PAYROLL';
$sql = "SELECT text FROM user_source WHERE name = :name ORDER BY line";
$s = oci_parse($conn, $sql);
oci_bind_by_name($s, ':name', $name);
oci_execute($s);

echo "--- SOURCE OF $name ---\n";
while ($r = oci_fetch_assoc($s)) {
    echo $r['TEXT'];
}
?>

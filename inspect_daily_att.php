<?php
require_once 'config/db_connect.php';

$t = 'DAILY_ATTENDANCE';
echo "[TABLE: $t]\n";
$sql = "SELECT column_name, data_type, nullable 
        FROM user_tab_columns 
        WHERE table_name = '$t' 
        ORDER BY column_id";
$s = oci_parse($conn, $sql);
oci_execute($s);
while ($r = oci_fetch_assoc($s)) {
    printf("  %-20s %-15s %-5s\n", $r['COLUMN_NAME'], $r['DATA_TYPE'], $r['NULLABLE']);
}

echo "  (Constraints):\n";
$cons_sql = "SELECT a.constraint_name, a.constraint_type, b.column_name, a.r_constraint_name
             FROM user_constraints a
             JOIN user_cons_columns b ON a.constraint_name = b.constraint_name
             WHERE a.table_name = '$t'
             AND a.constraint_type IN ('P', 'R')";
$sc = oci_parse($conn, $cons_sql);
oci_execute($sc);
while ($rc = oci_fetch_assoc($sc)) {
    $type = ($rc['CONSTRAINT_TYPE'] == 'P') ? 'PRIMARY KEY' : 'FOREIGN KEY';
    echo "    - $type: " . $rc['COLUMN_NAME'];
    if ($rc['R_CONSTRAINT_NAME']) {
        $ref_sql = "SELECT table_name FROM user_constraints WHERE constraint_name = '" . $rc['R_CONSTRAINT_NAME'] . "'";
        $sr = oci_parse($conn, $ref_sql);
        oci_execute($sr);
        $rr = oci_fetch_assoc($sr);
        echo " -> " . $rr['TABLE_NAME'];
    }
    echo "\n";
}
?>

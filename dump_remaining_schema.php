<?php
require_once 'config/db_connect.php';

$sql = 'SELECT TABLE_NAME FROM USER_TABLES';
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$tables = [];
while ($row = oci_fetch_assoc($stmt)) {
    $tables[] = $row['TABLE_NAME'];
}

echo "Tables found: " . implode(", ", $tables) . "\n\n";

foreach ($tables as $table) {
    if (in_array($table, ['DEPARTMENT', 'EMPLOYEE', 'ATTENDANCE', 'DAILY_ATTENDANCE', 'PAYROLL'])) {
        continue;
    }
    echo "=== TABLE: $table ===\n";
    
    // Get columns
    $sql_cols = "SELECT COLUMN_NAME, DATA_TYPE, DATA_LENGTH, NULLABLE FROM USER_TAB_COLUMNS WHERE TABLE_NAME = '$table' ORDER BY COLUMN_ID";
    $stmt_c = oci_parse($conn, $sql_cols);
    oci_execute($stmt_c);
    echo "COLUMNS:\n";
    while ($row = oci_fetch_assoc($stmt_c)) {
        echo "- {$row['COLUMN_NAME']} ({$row['DATA_TYPE']} {$row['DATA_LENGTH']}), Nullable: {$row['NULLABLE']}\n";
    }
    
    // Get constraints
    $sql_cons = "SELECT c.constraint_name, c.constraint_type, cols.column_name 
                 FROM user_constraints c
                 LEFT JOIN user_cons_columns cols ON c.constraint_name = cols.constraint_name
                 WHERE c.table_name = '$table'";
    $stmt_cons = oci_parse($conn, $sql_cons);
    oci_execute($stmt_cons);
    echo "CONSTRAINTS:\n";
    while ($row = oci_fetch_assoc($stmt_cons)) {
        echo "- {$row['CONSTRAINT_NAME']} ({$row['CONSTRAINT_TYPE']}) on {$row['COLUMN_NAME']}\n";
    }

    // Get 5 rows
    $sql_data = "SELECT * FROM (SELECT * FROM $table) WHERE ROWNUM <= 5";
    $stmt_d = oci_parse($conn, $sql_data);
    oci_execute($stmt_d);
    echo "SAMPLE DATA:\n";
    $count = 0;
    while ($row = oci_fetch_assoc($stmt_d)) {
        if ($count == 0) {
            echo implode(' | ', array_keys($row)) . "\n";
            echo str_repeat('-', 50) . "\n";
        }
        echo implode(' | ', array_values($row)) . "\n";
        $count++;
    }
    echo "\n\n";
}
?>

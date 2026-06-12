<?php
// ============================================
//   DATABASE CONNECTION FILE
//   File: config/db_connect.php
//   Purpose: Connects PHP to Oracle Database
// ============================================

// --- Your Oracle login details ---
define('DB_USERNAME', 'system');        // your Oracle username
define('DB_PASSWORD', 'system'); // your Oracle password
define('DB_HOST',     'localhost');     // always localhost for local setup
define('DB_PORT',     '1521');          // Oracle default port
define('DB_SID',      'XE');           // Oracle Express Edition SID

// --- Build the connection string ---
$db_string = DB_HOST . ':' . DB_PORT . '/' . DB_SID;

// --- Create the connection ---
$conn = oci_connect(DB_USERNAME, DB_PASSWORD, $db_string);

// --- Check if connection worked ---
if (!$conn) {
    $error = oci_error();
    die("
        <div style='
            font-family: Arial;
            background: #fff0f0;
            border: 2px solid red;
            padding: 20px;
            margin: 20px;
            border-radius: 8px;
        '>
            <h2 style='color:red'>❌ Database Connection Failed</h2>
            <p><strong>Error:</strong> " . $error['message'] . "</p>
            <p>Check your username, password and make sure Oracle is running.</p>
        </div>
    ");
}

// --- If we reach here, connection worked ---
// This function will be used to run SQL queries
function runQuery($conn, $sql, $params = []) {
    $stmt = oci_parse($conn, $sql);
    
    // Bind any parameters safely (prevents SQL injection)
    foreach ($params as $key => $value) {
        oci_bind_by_name($stmt, $key, $params[$key]);
    }
    
    oci_execute($stmt);
    return $stmt;
}
?>
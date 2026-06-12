<?php
// Include the connection file
require_once 'config/db_connect.php';

// If we get here without dying, connection worked
echo "
<div style='
    font-family: Arial;
    background: #f0fff0;
    border: 2px solid green;
    padding: 20px;
    margin: 20px;
    border-radius: 8px;
'>
    <h2 style='color:green'>✅ Database Connected Successfully!</h2>
    <p>PHP is now talking to your Oracle database.</p>
    <p><strong>Connected as:</strong> " . DB_USERNAME . "</p>
    <p><strong>Database:</strong> " . DB_SID . "</p>
</div>
";

// Test: fetch Oracle version
$stmt = oci_parse($conn, "SELECT * FROM v\$version WHERE rownum = 1");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);

echo "
<div style='
    font-family: Arial;
    background: #f0f4ff;
    border: 2px solid blue;
    padding: 20px;
    margin: 20px;
    border-radius: 8px;
'>
    <h3 style='color:blue'>Oracle Database Info</h3>
    <p>" . $row['BANNER'] . "</p>
</div>
";
?>
```

Go to browser → type:
```
localhost/payroll_system/test_db.php
```

---

## Your folder should look like this now
```
📁 payroll_system/
├── 📁 config/
│   └── 📄 db_connect.php   ✅ done
├── 📁 modules/
├── 📁 css/
├── 📁 js/
├── 📁 assets/
├── 📄 test.php
└── 📄 test_db.php           ✅ done
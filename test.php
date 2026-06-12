<?php
  echo "<h2>PHP Version: " . phpversion() . "</h2>";

  if (function_exists('oci_connect')) {
      echo "<p style='color:green;font-size:20px'>✅ Oracle OCI8 is ready!</p>";
  } else {
      echo "<p style='color:red;font-size:20px'>❌ OCI8 not loaded - check php.ini</p>";
  }
?>
```

**5.** Save it → go to browser → type:
```
localhost/payroll_system/test.php
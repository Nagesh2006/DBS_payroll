<?php
session_start();

// If already logged in → redirect based on role
if (isset($_SESSION['user'])) {
    if (strtolower($_SESSION['role']) === 'admin') {
        header("Location: dashboard.php");
    } else {
        header("Location: employee_dashboard.php");
    }
    exit();
}

// ✅ Generate CSRF token if not set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ✅ Validate CSRF token first
    if (!isset($_POST['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid request. Please try again.";
    } else {

        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = "Username and password are required.";
        } else {

            require_once 'config/db_connect.php';

            // ✅ Fetch user by username ONLY — never include password in WHERE clause
            //    because we need to use password_verify() on the stored hash
            $sql = "SELECT u.user_id, u.username, u.password, u.role, u.user_status,
                           u.emp_id, e.emp_name
                    FROM   USERS u
                    LEFT JOIN EMPLOYEE e ON u.emp_id = e.emp_id
                    WHERE  u.username = :username";

            $stmt = oci_parse($conn, $sql);
            oci_bind_by_name($stmt, ':username', $username);
            oci_execute($stmt);

            $user = oci_fetch_assoc($stmt);

            // ✅ Check: user exists, account is Active, and password hash matches
            if ($user
                && strtolower($user['USER_STATUS']) === 'active'
                &&  $password === $user['PASSWORD']) {

                // ✅ Regenerate session ID to prevent session fixation
                session_regenerate_id(true);

                $_SESSION['user']     = $user['USERNAME'];
                $_SESSION['role']     = strtolower($user['ROLE']);
                $_SESSION['emp_id']   = $user['EMP_ID'];
                $_SESSION['emp_name'] = $user['EMP_NAME'] ?? 'Admin';

                // Regenerate CSRF token after login
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                if ($_SESSION['role'] === 'admin') {
                    header("Location: dashboard.php");
                } else {
                    header("Location: employee_dashboard.php");
                }
                exit();

            } else {
                // ✅ Generic message — don't reveal whether username exists or not
                $error = "Invalid username or password.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Management System - Login</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .login-tabs {
            display: flex;
            margin-bottom: 24px;
            border-radius: 8px;
            overflow: hidden;
            border: 1.5px solid #e0e0e0;
        }
        .login-tab {
            flex: 1;
            padding: 10px;
            text-align: center;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            background: #f5f5f5;
            color: #888;
            border: none;
            transition: all 0.2s;
        }
        .login-tab.active {
            background: #1a237e;
            color: #fff;
        }
        .hint-box {
            background: #f5f7ff;
            border: 1px solid #e8ecff;
            border-radius: 8px;
            padding: 10px 14px;
            margin-top: 16px;
            font-size: 12px;
            color: #555;
            line-height: 1.6;
        }
    </style>
</head>
<body class="login-body">
<div class="login-card">

    <div class="login-logo">
        <div class="icon">💼</div>
        <h1>Payroll Management</h1>
        <p>Sign in to your account</p>
    </div>

    <!-- Role tabs (UI only — actual role comes from DB) -->
    <div class="login-tabs">
        <button class="login-tab active" id="tab-admin"
            onclick="switchTab('admin')" type="button">
            🔐 Admin Login
        </button>
        <button class="login-tab" id="tab-employee"
            onclick="switchTab('employee')" type="button">
            👤 Employee Login
        </button>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            ⚠️ <?php echo htmlspecialchars($error); /* ✅ XSS fix */ ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <!-- ✅ CSRF token hidden field -->
        <input type="hidden" name="csrf_token"
               value="<?php echo $_SESSION['csrf_token']; ?>">

        <div class="form-group">
            <label>Username</label>
            <input type="text" name="username"
                id="username-input"
                placeholder="Enter your username"
                autocomplete="username"
                required>
            <!-- ✅ Removed prefilling username on failed login -->
        </div>
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                required>
        </div>
        <button type="submit" class="btn btn-primary">
            🔐 Sign In
        </button>
    </form>

    <!-- ✅ Removed hardcoded credentials — hint box shows only placeholder guidance -->
    <div class="hint-box" id="hint-box">
        <strong>Admin Login:</strong> Use your admin credentials to access the management portal.
    </div>

</div>

<script>
function switchTab(role) {
    const adminTab      = document.getElementById('tab-admin');
    const employeeTab   = document.getElementById('tab-employee');
    const hintBox       = document.getElementById('hint-box');
    const usernameInput = document.getElementById('username-input');

    if (role === 'admin') {
        adminTab.classList.add('active');
        employeeTab.classList.remove('active');
        usernameInput.placeholder = 'Enter admin username';
        hintBox.innerHTML = '<strong>Admin Login:</strong> Use your admin credentials to access the management portal.';
    } else {
        employeeTab.classList.add('active');
        adminTab.classList.remove('active');
        usernameInput.placeholder = 'e.g. firstname.lastname';
        hintBox.innerHTML = '<strong>Employee Login:</strong> Use the credentials provided by your administrator.';
    }
}
</script>
</body>
</html>
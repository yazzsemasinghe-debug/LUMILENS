
<?php
session_start();
require_once 'db.php';

$error = "";

// Redirect users who are already logged in
if (isset($_SESSION['role'])) {

    if ($_SESSION['role'] === 'CUSTOMER') {
        header("Location: index.php");
        exit();
    }

    if ($_SESSION['role'] === 'PHOTOGRAPHER') {
        header("Location: photographer/dashboard.php");
        exit();
    }

    if ($_SESSION['role'] === 'ADMIN' && isset($_SESSION['admin_id'])) {
        header("Location: admin/dashboard.php");
        exit();
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } else {

        /*
         * FIRST: Check the separate ADMINS table
         */

        $stmt = $conn->prepare(
            "SELECT id, name, email, password_hash
             FROM admins
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $adminResult = $stmt->get_result();
        $admin = $adminResult->fetch_assoc();

        $stmt->close();

        if ($admin && password_verify($password, $admin['password_hash'])) {

            session_regenerate_id(true);

            // Clear previous account session data
            unset(
                $_SESSION['user_id'],
                $_SESSION['full_name'],
                $_SESSION['email'],
                $_SESSION['photographer_id'],
                $_SESSION['admin_id'],
                $_SESSION['admin_name']
            );

            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['name'];
            $_SESSION['email'] = $admin['email'];
            $_SESSION['role'] = 'ADMIN';

            header("Location: admin/dashboard.php");
            exit();

        } else {

            /*
             * SECOND: Check CUSTOMER / PHOTOGRAPHER
             */

            $stmt = $conn->prepare(
                "SELECT user_id, full_name, email, password, role
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            $stmt->close();

            if (
                $user &&
                password_verify($password, $user['password']) &&
                in_array($user['role'], ['CUSTOMER', 'PHOTOGRAPHER'], true)
            ) {

                session_regenerate_id(true);

                // Clear previous account session data
                unset(
                    $_SESSION['user_id'],
                    $_SESSION['full_name'],
                    $_SESSION['email'],
                    $_SESSION['photographer_id'],
                    $_SESSION['admin_id'],
                    $_SESSION['admin_name']
                );

                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                if ($user['role'] === 'CUSTOMER') {

                    header("Location: index.php");
                    exit();

                } elseif ($user['role'] === 'PHOTOGRAPHER') {

                    // Get photographer profile ID
                    $photographerStmt = $conn->prepare(
                        "SELECT photographer_id
                         FROM photographers
                         WHERE user_id = ?
                         LIMIT 1"
                    );

                    $photographerStmt->bind_param("i", $user['user_id']);
                    $photographerStmt->execute();

                    $photographerResult = $photographerStmt->get_result();
                    $photographer = $photographerResult->fetch_assoc();

                    $photographerStmt->close();

                    if ($photographer) {

                        $_SESSION['photographer_id'] =
                            $photographer['photographer_id'];

                        header("Location: photographer/dashboard.php");
                        exit();

                    } else {

                        session_unset();

                        $error = "Photographer profile not found. Please contact the administrator.";
                    }
                }

            } else {

                $error = "Invalid email or password.";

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

<title>Login | LUMILENS</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    min-height: 100vh;
    background: #0c0c14;
    color: white;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
}

.login-container {
    width: 100%;
    max-width: 470px;
    background: #15151b;
    border: 1px solid rgba(210,180,120,0.4);
    border-radius: 15px;
    padding: 42px;
    box-shadow: 0 15px 50px rgba(0,0,0,0.4);
}

.logo {
    text-align: center;
    margin-bottom: 35px;
}

.logo h1 {
    font-family: Georgia, serif;
    font-size: 36px;
    letter-spacing: 4px;
    color: #d6b77b;
}

.logo p {
    font-size: 10px;
    letter-spacing: 4px;
    margin-top: 6px;
}

h2 {
    text-align: center;
    font-size: 28px;
    margin-bottom: 10px;
}

.subtitle {
    text-align: center;
    color: #aaa;
    margin-bottom: 30px;
    font-size: 14px;
    line-height: 1.6;
}

.form-group {
    margin-bottom: 22px;
}

label {
    display: block;
    color: #d6b77b;
    font-size: 13px;
    letter-spacing: 1px;
    margin-bottom: 10px;
}

input {
    width: 100%;
    padding: 15px;
    background: #0c0c14;
    border: 1px solid #41414a;
    border-radius: 6px;
    color: white;
    font-size: 14px;
    outline: none;
}

input:focus {
    border-color: #d6b77b;
}

.login-btn {
    width: 100%;
    padding: 15px;
    background: #d6b77b;
    border: none;
    border-radius: 6px;
    color: #111;
    font-weight: bold;
    font-size: 15px;
    cursor: pointer;
    margin-top: 8px;
    transition: 0.3s;
}

.login-btn:hover {
    background: #ebd09a;
    transform: translateY(-2px);
}

.error {
    background: rgba(180,40,40,0.15);
    border: 1px solid #a94442;
    color: #ff8585;
    padding: 12px;
    border-radius: 6px;
    text-align: center;
    font-size: 13px;
    margin-bottom: 20px;
}

.success {
    background: rgba(40,150,80,0.15);
    border: 1px solid #398b58;
    color: #8be0a6;
    padding: 12px;
    border-radius: 6px;
    text-align: center;
    font-size: 13px;
    margin-bottom: 20px;
}

.register-link {
    text-align: center;
    color: #aaa;
    font-size: 14px;
    margin-top: 25px;
}

.register-link a {
    color: #d6b77b;
    text-decoration: none;
    font-weight: bold;
}

.back-link {
    display: block;
    text-align: center;
    margin-top: 22px;
    color: #aaa;
    text-decoration: none;
    font-size: 13px;
}

.back-link:hover {
    color: #d6b77b;
}

@media(max-width: 500px) {
    .login-container {
        padding: 30px 22px;
    }
}

</style>

</head>

<body>

<div class="login-container">

    <div class="logo">
        <h1>LUMILENS</h1>
        <p>PHOTOGRAPHY STUDIO</p>
    </div>

    <h2>Welcome Back</h2>

    <p class="subtitle">
        Login to access your LUMILENS account.
    </p>

    <?php if (!empty($error)): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if (
        isset($_GET['registered']) &&
        $_GET['registered'] === 'success'
    ): ?>
        <div class="success">
            Account created successfully! Please login.
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <div class="form-group">

            <label>EMAIL ADDRESS</label>

            <input
                type="email"
                name="email"
                placeholder="Enter your email address"
                required
            >

        </div>

        <div class="form-group">

            <label>PASSWORD</label>

            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                required
            >

        </div>

        <button type="submit" class="login-btn">
            LOGIN TO ACCOUNT
        </button>

    </form>

    <p class="register-link">
        Don't have an account?
        <a href="register.php">Create Account</a>
    </p>

    <a href="index.php" class="back-link">
        ← Back to Home
    </a>

</div>

</body>
</html>

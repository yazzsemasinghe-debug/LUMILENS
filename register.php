
<?php
session_start();
require_once 'db.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($full_name) || empty($email) || empty($password)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {

        $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $error = "This email is already registered.";
        } else {

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = "CUSTOMER";

            $stmt = $conn->prepare(
                "INSERT INTO users (full_name, email, password, phone, role)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssss",
                $full_name,
                $email,
                $hashed_password,
                $phone,
                $role
            );

            if ($stmt->execute()) {
                header("Location: login.php?registered=success");
                exit();
            } else {
                $error = "Registration failed. Please try again.";
            }

            $stmt->close();
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | LUMILENS Photography Studio</title>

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
            color: #fff;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 15px;
        }

        .register-container {
            width: 100%;
            max-width: 520px;
            background: #15151b;
            border: 1px solid rgba(210,180,120,0.4);
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 15px 50px rgba(0,0,0,0.4);
        }

        .logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo h1 {
            font-family: Georgia, serif;
            font-size: 35px;
            letter-spacing: 4px;
            color: #d6b77b;
        }

        .logo p {
            font-size: 10px;
            letter-spacing: 4px;
            color: #ddd;
            margin-top: 5px;
        }

        h2 {
            text-align: center;
            font-size: 27px;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #aaa;
            font-size: 14px;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 19px;
        }

        label {
            display: block;
            color: #d6b77b;
            font-size: 13px;
            letter-spacing: 1px;
            margin-bottom: 9px;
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

        .register-btn {
            width: 100%;
            padding: 15px;
            background: #d6b77b;
            border: none;
            border-radius: 6px;
            color: #111;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 8px;
        }

        .register-btn:hover {
            background: #ebd09a;
            transform: translateY(-2px);
        }

        .error {
            background: rgba(180, 40, 40, 0.15);
            border: 1px solid #a94442;
            color: #ff8585;
            padding: 12px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 20px;
            text-align: center;
        }

        .login-link {
            text-align: center;
            color: #aaa;
            font-size: 14px;
            margin-top: 25px;
        }

        .login-link a {
            color: #d6b77b;
            text-decoration: none;
            font-weight: bold;
        }

        .back-link {
            display: block;
            text-align: center;
            color: #aaa;
            text-decoration: none;
            font-size: 13px;
            margin-top: 22px;
        }

        .back-link:hover,
        .login-link a:hover {
            color: #fff;
        }

        @media(max-width: 500px) {
            .register-container {
                padding: 28px 20px;
            }
        }
    </style>
</head>

<body>

<div class="register-container">

    <div class="logo">
        <h1>LUMILENS</h1>
        <p>PHOTOGRAPHY STUDIO</p>
    </div>

    <h2>Create Account</h2>
    <p class="subtitle">Join us and capture your beautiful moments.</p>

    <?php if (!empty($error)): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <div class="form-group">
            <label>FULL NAME</label>
            <input type="text" name="full_name"
                   placeholder="Enter your full name"
                   value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                   required>
        </div>

        <div class="form-group">
            <label>EMAIL ADDRESS</label>
            <input type="email" name="email"
                   placeholder="Enter your email address"
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                   required>
        </div>

        <div class="form-group">
            <label>PHONE NUMBER</label>
            <input type="tel" name="phone"
                   placeholder="Enter your phone number">
        </div>

        <div class="form-group">
            <label>PASSWORD</label>
            <input type="password" name="password"
                   placeholder="Create a password (minimum 8 characters)"
                   minlength="8" required>
        </div>

        <div class="form-group">
            <label>CONFIRM PASSWORD</label>
            <input type="password" name="confirm_password"
                   placeholder="Confirm your password"
                   minlength="8" required>
        </div>

        <button type="submit" class="register-btn">
            CREATE ACCOUNT
        </button>

    </form>

    <p class="login-link">
        Already have an account?
        <a href="login.php">Login</a>
    </p>

    <a href="index.php" class="back-link">
        ← Back to Home
    </a>

</div>

</body>
</html>

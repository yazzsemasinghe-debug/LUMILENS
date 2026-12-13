
<?php
session_start();
require_once "../db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $sql = "SELECT id, name, email, password_hash
            FROM admins WHERE email = ? LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($admin = $result->fetch_assoc()) {

        if (password_verify($password, $admin["password_hash"])) {

            session_regenerate_id(true);

            $_SESSION["admin_id"] = $admin["id"];
            $_SESSION["admin_name"] = $admin["name"];

            header("Location: dashboard.php");
            exit;

        } else {
            $error = "Invalid email or password.";
        }

    } else {
        $error = "Invalid email or password.";
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | Admin Login</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #101010;
    font-family: Arial, sans-serif;
    color: #fff;
}

.login-box {
    width: 90%;
    max-width: 420px;
    padding: 45px 35px;
    background: #1b1b1b;
    border: 1px solid #b89b62;
    border-radius: 12px;
    box-shadow: 0 15px 45px rgba(0,0,0,.5);
}

.logo {
    text-align: center;
    color: #d2b477;
    font-size: 30px;
    letter-spacing: 5px;
    margin-bottom: 10px;
}

.subtitle {
    text-align: center;
    color: #aaa;
    font-size: 13px;
    margin-bottom: 35px;
    letter-spacing: 2px;
}

h2 {
    text-align: center;
    margin-bottom: 25px;
    font-weight: 400;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #ccc;
    font-size: 13px;
}

input {
    width: 100%;
    padding: 13px;
    margin-bottom: 20px;
    background: #292929;
    border: 1px solid #444;
    border-radius: 5px;
    color: white;
    outline: none;
}

input:focus {
    border-color: #d2b477;
}

button {
    width: 100%;
    padding: 14px;
    background: #c5a66a;
    color: #111;
    border: none;
    border-radius: 5px;
    font-weight: bold;
    cursor: pointer;
    letter-spacing: 1px;
}

button:hover {
    background: #e0c48b;
}

.error {
    background: #512626;
    color: #ffbaba;
    padding: 12px;
    border-radius: 5px;
    margin-bottom: 18px;
    font-size: 13px;
    text-align: center;
}

.back {
    display: block;
    text-align: center;
    margin-top: 25px;
    color: #c5a66a;
    text-decoration: none;
    font-size: 13px;
}
</style>
</head>

<body>

<div class="login-box">

    <div class="logo">LUMILENS</div>
    <div class="subtitle">PHOTOGRAPHY STUDIO</div>

    <h2>Admin Login</h2>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <label>Email Address</label>
        <input type="email" name="email"
               placeholder="Enter admin email"
               required>

        <label>Password</label>
        <input type="password" name="password"
               placeholder="Enter password"
               required>

        <button type="submit">LOGIN TO DASHBOARD</button>

    </form>

    <a href="../index.php" class="back">
        ← Back to Website
    </a>

</div>

</body>
</html>

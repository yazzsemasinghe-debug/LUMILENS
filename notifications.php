
<?php
session_start();
require_once "db.php";

// Check login
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["CUSTOMER", "PHOTOGRAPHER"])
) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$role = $_SESSION["role"];

// CSRF token
if (empty($_SESSION["notification_csrf"])) {
    $_SESSION["notification_csrf"] = bin2hex(random_bytes(32));
}

// Mark notifications as read
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !hash_equals(
            $_SESSION["notification_csrf"],
            $_POST["csrf_token"] ?? ""
        )
    ) {
        die("Invalid request.");
    }

    if (isset($_POST["mark_read"])) {

        $notificationId = (int) ($_POST["notification_id"] ?? 0);

        $stmt = $conn->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE notification_id = ? AND user_id = ?"
        );

        $stmt->bind_param("ii", $notificationId, $userId);
        $stmt->execute();
        $stmt->close();
    }

    if (isset($_POST["mark_all"])) {

        $stmt = $conn->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE user_id = ?"
        );

        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: notifications.php");
    exit;
}

// Get notifications
$stmt = $conn->prepare(
    "SELECT notification_id, title, message,
            notification_type, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY created_at DESC, notification_id DESC"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();

$notifications = [];
$unreadCount = 0;

while ($row = $result->fetch_assoc()) {

    $notifications[] = $row;

    if ((int) $row["is_read"] === 0) {
        $unreadCount++;
    }
}

$stmt->close();

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | Notifications</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

html {
    scroll-behavior: smooth;
}

body {
    background: #080b12;
    color: #fff;
    font-family: 'Poppins', sans-serif;
    min-height: 100vh;
}

/* NAVIGATION BAR */

header {
    width: 100%;
    background: rgba(8, 11, 18, 0.97);
    border-bottom: 1px solid rgba(198,164,106,0.25);
    padding: 18px 4%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 1000;
}

.logo {
    text-decoration: none;
    color: #f5e9d8;
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    letter-spacing: 4px;
    font-weight: 600;
    white-space: nowrap;
}

.logo span {
    color: #c6a46a;
}

.logo small {
    display: block;
    font-family: 'Poppins', sans-serif;
    font-size: 9px;
    letter-spacing: 4px;
    color: #c6b99e;
    margin-top: -4px;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 32px;
}

.nav-links a {
    color: #ddd;
    text-decoration: none;
    font-size: 14px;
    transition: .3s;
}

.nav-links a:hover,
.nav-links a.active {
    color: #c6a46a;
}

.nav-login {
    border: 1px solid #c6a46a;
    color: #d8bd85 !important;
    padding: 12px 28px;
    border-radius: 5px;
}

.nav-login:hover {
    background: #c6a46a;
    color: #111 !important;
}

.menu-toggle {
    display: none;
    background: transparent;
    border: 1px solid #c6a46a;
    color: #d8bd85;
    font-size: 25px;
    padding: 5px 12px;
    cursor: pointer;
    border-radius: 4px;
}

/* MAIN CONTENT */

main {
    max-width: 1250px;
    margin: 65px auto;
    padding: 0 25px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 35px;
}

.heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: 43px;
    color: #d8bd85;
}

.subtitle {
    color: #aaa;
    margin-top: 8px;
    font-size: 15px;
}

.unread {
    color: #d8bd85;
    margin-top: 13px;
    font-size: 14px;
}

.gold-btn {
    border: none;
    background: #c6a46a;
    color: #111;
    padding: 13px 22px;
    border-radius: 5px;
    cursor: pointer;
    font-weight: 600;
    font-family: inherit;
    transition: .3s;
}

.gold-btn:hover {
    background: #e0c48b;
    transform: translateY(-2px);
}

/* NOTIFICATION CARDS */

.notification {
    background: #17171f;
    border: 1px solid #39343a;
    border-left: 4px solid #6c6558;
    border-radius: 9px;
    padding: 25px;
    margin-bottom: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    transition: .3s;
}

.notification:hover {
    border-color: #c6a46a;
    transform: translateY(-2px);
}

.notification.unread-item {
    border-left-color: #c6a46a;
    background: #1d1b1a;
}

.notification h3 {
    color: #d8bd85;
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    margin-bottom: 9px;
}

.notification p {
    color: #ccc;
    line-height: 1.8;
    font-size: 14px;
}

.meta {
    color: #888;
    font-size: 12px;
    margin-top: 13px;
}

.type {
    display: inline-block;
    color: #d8bd85;
    font-size: 11px;
    letter-spacing: 1.5px;
    margin-bottom: 10px;
    text-transform: uppercase;
}

.read-btn {
    background: transparent;
    border: 1px solid #c6a46a;
    color: #d8bd85;
    padding: 10px 15px;
    border-radius: 5px;
    cursor: pointer;
    font-family: inherit;
    white-space: nowrap;
    transition: .3s;
}

.read-btn:hover {
    background: #c6a46a;
    color: #111;
}

/* EMPTY STATE */

.empty {
    text-align: center;
    padding: 90px 20px;
    background: #17171f;
    border: 1px solid #49413a;
    border-radius: 10px;
    color: #aaa;
}

.empty h2 {
    font-family: 'Playfair Display', serif;
    color: #d8bd85;
    font-size: 28px;
    margin-bottom: 15px;
}

.empty p {
    font-size: 15px;
}

/* FOOTER */

footer {
    text-align: center;
    padding: 30px 15px;
    border-top: 1px solid rgba(198,164,106,.2);
    color: #888;
    font-size: 12px;
    margin-top: 80px;
}

footer span {
    color: #c6a46a;
}

/* RESPONSIVE */

@media(max-width: 1050px) {

    .nav-links {
        gap: 18px;
    }

    .nav-links a {
        font-size: 13px;
    }

}

@media(max-width: 800px) {

    header {
        padding: 17px 22px;
        flex-wrap: wrap;
    }

    .menu-toggle {
        display: block;
    }

    .nav-links {
        display: none;
        width: 100%;
        flex-direction: column;
        align-items: flex-start;
        gap: 0;
        padding-top: 20px;
    }

    .nav-links.show {
        display: flex;
    }

    .nav-links a {
        width: 100%;
        padding: 13px 0;
        border-bottom: 1px solid rgba(198,164,106,.12);
    }

    .nav-login {
        text-align: center;
        margin-top: 12px;
    }

    .heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .heading h1 {
        font-size: 35px;
    }

}

@media(max-width: 600px) {

    main {
        margin: 40px auto;
        padding: 0 18px;
    }

    .notification {
        flex-direction: column;
        align-items: flex-start;
    }

    .notification form {
        width: 100%;
    }

    .read-btn {
        width: 100%;
    }

    .empty {
        padding: 60px 15px;
    }

}

</style>

</head>

<body>

<!-- MAIN WEBSITE NAVBAR -->

<header>

    <a href="index.php" class="logo">
        LUMI<span>LENS</span>
        <small>PHOTOGRAPHY STUDIO</small>
    </a>

    <button class="menu-toggle" id="menuToggle" type="button">
        ☰
    </button>

    <nav class="nav-links" id="navLinks">

        <a href="index.php">Home</a>

        <a href="index.php#about">About</a>

        <a href="index.php#packages">Packages</a>

        <a href="index.php#portfolio">Portfolio</a>

        <a href="index.php#photographers">Photographers</a>

        <a href="index.php#reviews">Reviews</a>

        <a href="index.php#contact">Contact</a>

        <?php if (isset($_SESSION["user_id"])): ?>

            <a href="my_bookings.php" class="nav-login">
                My Bookings
            </a>

        <?php else: ?>

            <a href="login.php" class="nav-login">
                Login
            </a>

        <?php endif; ?>

    </nav>

</header>

<!-- NOTIFICATIONS -->

<main>

    <div class="heading">

        <div>

            <h1>Notifications</h1>

            <p class="subtitle">
                Stay updated with your LUMILENS account.
            </p>

            <p class="unread">
                <?= $unreadCount ?> unread notification(s)
            </p>

        </div>

        <?php if ($unreadCount > 0): ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["notification_csrf"]) ?>"
                >

                <button
                    type="submit"
                    name="mark_all"
                    class="gold-btn"
                >
                    Mark All as Read
                </button>

            </form>

        <?php endif; ?>

    </div>

    <?php if (empty($notifications)): ?>

        <div class="empty">

            <h2>No Notifications Yet</h2>

            <p>
                Your notifications will appear here when there are updates.
            </p>

        </div>

    <?php else: ?>

        <?php foreach ($notifications as $notification): ?>

            <div class="notification <?= (int)$notification["is_read"] === 0 ? "unread-item" : "" ?>">

                <div>

                    <span class="type">
                        <?= e($notification["notification_type"]) ?>
                    </span>

                    <h3>
                        <?= e($notification["title"]) ?>
                    </h3>

                    <p>
                        <?= nl2br(e($notification["message"])) ?>
                    </p>

                    <div class="meta">

                        <?= e(date(
                            "d M Y - h:i A",
                            strtotime($notification["created_at"])
                        )) ?>

                    </div>

                </div>

                <?php if ((int)$notification["is_read"] === 0): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION["notification_csrf"]) ?>"
                        >

                        <input
                            type="hidden"
                            name="notification_id"
                            value="<?= (int)$notification["notification_id"] ?>"
                        >

                        <button
                            type="submit"
                            name="mark_read"
                            class="read-btn"
                        >
                            Mark as Read
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

<footer>

    © <?= date("Y") ?> <span>LUMILENS Photography Studio</span>.
    All Rights Reserved.

</footer>

<script>

const menuToggle = document.getElementById("menuToggle");
const navLinks = document.getElementById("navLinks");

menuToggle.addEventListener("click", function() {

    navLinks.classList.toggle("show");

});

</script>

</body>
</html>

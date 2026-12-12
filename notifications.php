<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";
$adminId = (int)$_SESSION["admin_id"];
$adminName = htmlspecialchars($_SESSION["admin_name"] ?? "Admin", ENT_QUOTES, "UTF-8");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["admin_notification_csrf"])) {
    $_SESSION["admin_notification_csrf"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["admin_notification_csrf"];
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postedToken = $_POST["csrf_token"] ?? "";
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit("Invalid security token. Please refresh the page and try again.");
    }

    if (isset($_POST["mark_read"])) {
        $notificationId = (int)($_POST["notification_id"] ?? 0);
        $stmt = $conn->prepare("UPDATE admin_notifications SET is_read = 1 WHERE admin_notification_id = ? AND admin_id = ?");
        $stmt->bind_param("ii", $notificationId, $adminId);
        $stmt->execute();
        $stmt->close();
        header("Location: notifications.php?updated=1");
        exit;
    }

    if (isset($_POST["mark_all"])) {
        $stmt = $conn->prepare("UPDATE admin_notifications SET is_read = 1 WHERE admin_id = ? AND is_read = 0");
        $stmt->bind_param("i", $adminId);
        $stmt->execute();
        $stmt->close();
        header("Location: notifications.php?updated=all");
        exit;
    }
}

$unreadCount = 0;
$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM admin_notifications WHERE admin_id = ? AND is_read = 0");
$countStmt->bind_param("i", $adminId);
$countStmt->execute();
$unreadCount = (int)($countStmt->get_result()->fetch_assoc()["total"] ?? 0);
$countStmt->close();

$listStmt = $conn->prepare("SELECT admin_notification_id, title, message, notification_type, is_read, created_at FROM admin_notifications WHERE admin_id = ? ORDER BY created_at DESC");
$listStmt->bind_param("i", $adminId);
$listStmt->execute();
$notifications = $listStmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>LUMILENS | Admin Notifications</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}body{min-height:100vh;background:linear-gradient(rgba(8,11,18,.88),rgba(8,11,18,.94)),url('../assets/images/admin-background.png') center/cover fixed;color:#fff;font-family:Poppins,sans-serif}header{padding:22px 7%;background:rgba(23,24,32,.96);border-bottom:1px solid #c6a46a;display:flex;justify-content:space-between;align-items:center;gap:15px}.logo{font:700 27px 'Playfair Display',serif;letter-spacing:4px;color:#d2b477}.header-links{display:flex;gap:20px;align-items:center}.header-links a{color:#d2b477;text-decoration:none;font-size:13px}.header-links a:hover{color:#fff}main{max-width:1000px;margin:auto;padding:50px 20px}h1{font:700 36px 'Playfair Display',serif;color:#d2b477;margin-bottom:8px}.subtitle{color:#aaa;margin-bottom:25px;font-size:14px}.toolbar{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:22px}.count{color:#ddd;font-size:13px}.count strong{color:#e0c48b}.mark-all{border:0;background:#c6a46a;color:#111;padding:10px 17px;border-radius:5px;font:600 12px Poppins;cursor:pointer}.mark-all:hover{background:#e0c58f}.notice{background:#171820;border:1px solid #65553b;border-radius:10px;padding:22px;margin-bottom:14px;display:flex;justify-content:space-between;gap:20px}.notice.unread{border-left:4px solid #c6a46a;background:#1d1d24}.notice h2{font:600 20px 'Playfair Display',serif;color:#e0c48b;margin-bottom:7px}.notice p{color:#ddd;font-size:13px;line-height:1.7;overflow-wrap:anywhere}.meta{color:#888;font-size:11px;margin-top:10px}.type{display:inline-block;color:#d2b477;border:1px solid #65553b;border-radius:20px;padding:3px 9px;font-size:10px;margin-bottom:9px}.read-btn{align-self:center;white-space:nowrap;border:1px solid #c6a46a;background:transparent;color:#d2b477;padding:9px 13px;border-radius:5px;cursor:pointer;font:500 11px Poppins}.read-btn:hover{background:#c6a46a;color:#111}.empty{padding:35px;text-align:center;background:#171820;border:1px solid #65553b;border-radius:10px;color:#aaa}@media(max-width:600px){header{padding:18px;flex-wrap:wrap}.logo{font-size:22px}main{padding:32px 15px}h1{font-size:29px}.notice{flex-direction:column}.read-btn{align-self:flex-start}}
</style>
</head>
<body>
<header><div class="logo">LUMILENS</div><div class="header-links"><a href="dashboard.php">← Admin Dashboard</a><a href="logout.php">Logout</a></div></header>
<main>
<h1>Admin Notifications</h1>
<p class="subtitle">Stay informed about activity in your LUMILENS system.</p>
<div class="toolbar"><div class="count">Unread notifications: <strong><?= $unreadCount ?></strong></div>
<?php if ($unreadCount > 0): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><button class="mark-all" type="submit" name="mark_all">Mark All as Read</button></form><?php endif; ?>
</div>
<?php if (isset($_GET["updated"])): ?><p style="color:#b8dfbd;margin-bottom:15px;font-size:13px;">Notification status updated.</p><?php endif; ?>
<?php if ($notifications->num_rows > 0): ?>
<?php while ($item = $notifications->fetch_assoc()): ?>
<article class="notice <?= (int)$item["is_read"] === 0 ? 'unread' : '' ?>">
<div><span class="type"><?= e($item["notification_type"] ?? "SYSTEM") ?></span><h2><?= e($item["title"]) ?></h2><p><?= nl2br(e($item["message"])) ?></p><div class="meta"><?= e($item["created_at"]) ?> · <?= (int)$item["is_read"] === 1 ? 'Read' : 'Unread' ?></div></div>
<?php if ((int)$item["is_read"] === 0): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="notification_id" value="<?= (int)$item["admin_notification_id"] ?>"><button class="read-btn" type="submit" name="mark_read">Mark as Read</button></form><?php endif; ?>
</article>
<?php endwhile; ?>
<?php else: ?><div class="empty">You have no notifications yet.</div><?php endif; ?>
</main>
</body>
</html>
<?php $listStmt->close(); $conn->close(); ?>

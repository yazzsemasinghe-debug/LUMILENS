<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "CUSTOMER") {
    header("Location: login.php");
    exit;
}

$customerId = (int)$_SESSION["user_id"];
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8"); }

$stmt = $conn->prepare("SELECT user_id, full_name, email, phone, profile_image, created_at FROM users WHERE user_id = ? AND role = 'CUSTOMER' LIMIT 1");
$stmt->bind_param("i", $customerId);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();
if (!$customer) exit("Customer profile not found.");

$notificationStmt = $conn->prepare("SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = 0");
$notificationStmt->bind_param("i", $customerId);
$notificationStmt->execute();
$unreadCount = (int)($notificationStmt->get_result()->fetch_assoc()["unread_count"] ?? 0);
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>LUMILENS | My Profile</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}body{font-family:Poppins,sans-serif;background:#080b12;color:#fff;min-height:100vh}header{padding:22px 7%;background:#171820;border-bottom:1px solid #c6a46a;display:flex;justify-content:space-between;align-items:center;gap:15px}.logo{color:#d2b477;font:700 25px 'Playfair Display',serif;letter-spacing:4px}.header-right{display:flex;align-items:center;gap:25px}.back,.notification-link{color:#d2b477;text-decoration:none;font-size:14px}.back:hover,.notification-link:hover{color:#fff}.notification-badge{display:inline-flex;align-items:center;justify-content:center;min-width:19px;height:19px;padding:0 5px;border-radius:20px;background:#c0392b;color:#fff;font-size:10px;font-weight:600;margin-left:5px}main{max-width:900px;margin:auto;padding:50px 20px}h1{font:700 36px 'Playfair Display',serif;color:#d2b477;margin-bottom:10px}.subtitle{color:#aaa;margin-bottom:35px}.profile-card{background:#171820;border:1px solid #65553b;border-radius:15px;padding:35px}.profile-top{text-align:center;margin-bottom:35px}.avatar{width:105px;height:105px;border-radius:50%;background:#292a30;border:2px solid #c6a46a;display:flex;align-items:center;justify-content:center;margin:0 auto 15px;color:#d2b477;font-size:42px;overflow:hidden}.avatar img{width:100%;height:100%;object-fit:cover}.profile-top h2{color:#d2b477;font:600 25px 'Playfair Display',serif}.profile-top p{color:#aaa;font-size:13px;margin-top:5px}.details{display:grid;grid-template-columns:1fr 1fr;gap:20px}.detail-box{background:#20212a;border:1px solid #383943;border-radius:8px;padding:18px}.detail-box label{display:block;color:#c6a46a;font-size:12px;margin-bottom:8px}.detail-box p{color:#eee;font-size:14px;overflow-wrap:anywhere}.actions{display:flex;justify-content:center;flex-wrap:wrap;gap:15px;margin-top:30px}.btn{display:inline-block;padding:12px 25px;border-radius:6px;text-decoration:none;font:600 13px Poppins;transition:.3s}.edit-btn{background:#c6a46a;color:#111}.edit-btn:hover{background:#e0c58f;transform:translateY(-2px)}.secondary-btn,.notification-btn{border:1px solid #c6a46a;color:#d2b477;background:transparent}.secondary-btn:hover,.notification-btn:hover{background:#c6a46a;color:#111}@media(max-width:600px){header{padding:18px;flex-wrap:wrap}.header-right{gap:15px;flex-wrap:wrap}main{padding:30px 15px}.profile-card{padding:22px}.details{grid-template-columns:1fr}h1{font-size:29px}}
</style></head><body>
<header><div class="logo">LUMILENS</div><div class="header-right"><a href="notifications.php" class="notification-link">🔔 Notifications<?php if ($unreadCount > 0): ?><span class="notification-badge"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span><?php endif; ?></a><a href="index.php" class="back">← Back to Home</a></div></header>
<main><h1>My Profile</h1><p class="subtitle">Manage your personal information and account details.</p>
<div class="profile-card"><div class="profile-top"><div class="avatar"><?php if (!empty($customer["profile_image"])): ?><img src="<?= e($customer["profile_image"]) ?>" alt="Profile Picture"><?php else: ?><?= strtoupper(substr($customer["full_name"], 0, 1)) ?><?php endif; ?></div><h2><?= e($customer["full_name"]) ?></h2><p>LUMILENS Customer</p></div>
<div class="details"><div class="detail-box"><label>Customer ID</label><p>#<?= (int)$customer["user_id"] ?></p></div><div class="detail-box"><label>Full Name</label><p><?= e($customer["full_name"]) ?></p></div><div class="detail-box"><label>Email Address</label><p><?= e($customer["email"]) ?></p></div><div class="detail-box"><label>Phone Number</label><p><?= e($customer["phone"] ?: "Not added") ?></p></div><div class="detail-box"><label>Account Type</label><p>Customer</p></div><div class="detail-box"><label>Joined Date</label><p><?= e($customer["created_at"]) ?></p></div></div>
<div class="actions"><a href="edit_profile.php" class="btn edit-btn">Edit Profile</a><a href="my_bookings.php" class="btn secondary-btn">My Bookings</a><a href="notifications.php" class="btn notification-btn">🔔 Notifications<?php if ($unreadCount > 0): ?> (<?= $unreadCount ?>)<?php endif; ?></a></div></div></main>
</body></html>
<?php $stmt->close(); $notificationStmt->close(); $conn->close(); ?>

<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "PHOTOGRAPHER") {
    header("Location: ../login.php");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$photographerId = (int)($_SESSION["photographer_id"] ?? 0);

if ($photographerId <= 0) {
    $find = $conn->prepare("SELECT photographer_id FROM photographers WHERE user_id = ? LIMIT 1");
    $find->bind_param("i", $userId);
    $find->execute();
    $found = $find->get_result()->fetch_assoc();
    $find->close();
    if (!$found) exit("Photographer profile not found.");
    $photographerId = (int)$found["photographer_id"];
    $_SESSION["photographer_id"] = $photographerId;
}

function e($value) { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }

if (empty($_SESSION["photographer_profile_csrf"])) {
    $_SESSION["photographer_profile_csrf"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

function loadPhotographerProfile($conn, $userId, $photographerId) {
    $sql = "SELECT u.full_name, u.email, u.phone, u.profile_image,
                   p.bio, p.experience_years, p.location, p.specialization, p.hourly_rate
            FROM users u
            INNER JOIN photographers p ON p.user_id = u.user_id
            WHERE u.user_id = ? AND p.photographer_id = ? AND u.role = 'PHOTOGRAPHER'
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $userId, $photographerId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $data;
}

$profile = loadPhotographerProfile($conn, $userId, $photographerId);
if (!$profile) exit("Photographer profile not found.");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["photographer_profile_csrf"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh and try again.";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "update_profile") {
            $name = trim($_POST["full_name"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $bio = trim($_POST["bio"] ?? "");
            $specialization = trim($_POST["specialization"] ?? "");
            $location = trim($_POST["location"] ?? "");
            $experience = filter_var($_POST["experience_years"] ?? null, FILTER_VALIDATE_INT);

            if ($name === "" || $email === "" || $specialization === "" || $location === "") {
                $error = "Please complete all required fields.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Please enter a valid email address.";
            } elseif (strlen($name) > 100 || strlen($email) > 150 || strlen($phone) > 20 || strlen($specialization) > 100 || strlen($location) > 150 || strlen($bio) > 2000) {
                $error = "One or more fields exceed the allowed length.";
            } elseif ($experience === false || $experience < 0 || $experience > 60) {
                $error = "Experience must be between 0 and 60 years.";
            } else {
                $check = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1");
                $check->bind_param("si", $email, $userId);
                $check->execute();
                $emailUsed = $check->get_result()->num_rows > 0;
                $check->close();

                if ($emailUsed) {
                    $error = "This email address is already used by another account.";
                } else {
                    $conn->begin_transaction();
                    try {
                        $u = $conn->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE user_id = ? AND role = 'PHOTOGRAPHER'");
                        $u->bind_param("sssi", $name, $email, $phone, $userId);
                        if (!$u->execute()) throw new Exception("Could not update account details.");
                        $u->close();

                        $p = $conn->prepare("UPDATE photographers SET bio = ?, experience_years = ?, location = ?, specialization = ? WHERE photographer_id = ? AND user_id = ?");
                        $p->bind_param("sissii", $bio, $experience, $location, $specialization, $photographerId, $userId);
                        if (!$p->execute()) throw new Exception("Could not update photographer details.");
                        $p->close();

                        $conn->commit();
                        $_SESSION["full_name"] = $name;
                        $_SESSION["email"] = $email;
                        $message = "Your photographer profile has been updated successfully.";
                    } catch (Throwable $ex) {
                        $conn->rollback();
                        $error = "Profile update failed. Please try again.";
                    }
                }
            }
        } elseif ($action === "change_password") {
            $current = $_POST["current_password"] ?? "";
            $new = $_POST["new_password"] ?? "";
            $confirm = $_POST["confirm_password"] ?? "";

            $pw = $conn->prepare("SELECT password FROM users WHERE user_id = ? AND role = 'PHOTOGRAPHER' LIMIT 1");
            $pw->bind_param("i", $userId);
            $pw->execute();
            $account = $pw->get_result()->fetch_assoc();
            $pw->close();

            if (!$account || !password_verify($current, $account["password"])) {
                $error = "Your current password is incorrect.";
            } elseif (strlen($new) < 8) {
                $error = "New password must contain at least 8 characters.";
            } elseif ($new !== $confirm) {
                $error = "New password and confirmation do not match.";
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $up = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ? AND role = 'PHOTOGRAPHER'");
                $up->bind_param("si", $hash, $userId);
                if ($up->execute()) $message = "Your password has been changed successfully.";
                else $error = "Unable to change password. Please try again.";
                $up->close();
            }
        } elseif ($action === "upload_photo") {
            if (!isset($_FILES["profile_picture"]) || $_FILES["profile_picture"]["error"] !== UPLOAD_ERR_OK) {
                $error = "Please choose a valid image to upload.";
            } elseif ($_FILES["profile_picture"]["size"] > 2 * 1024 * 1024) {
                $error = "Image size must not exceed 2 MB.";
            } else {
                $tmp = $_FILES["profile_picture"]["tmp_name"];
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
                $allowed = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
                if (!isset($allowed[$mime]) || getimagesize($tmp) === false) {
                    $error = "Only valid JPG, PNG, and WEBP images are allowed.";
                } else {
                    $uploadDir = __DIR__ . "/uploads/photographers";
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                        $error = "Could not create the image upload folder.";
                    } else {
                        $fileName = "photographer_" . $userId . "_" . bin2hex(random_bytes(8)) . "." . $allowed[$mime];
                        $destination = $uploadDir . "/" . $fileName;
                        if (move_uploaded_file($tmp, $destination)) {
                            $relativePath = "uploads/photographers/" . $fileName;
                            $up = $conn->prepare("UPDATE users SET profile_image = ? WHERE user_id = ? AND role = 'PHOTOGRAPHER'");
                            $up->bind_param("si", $relativePath, $userId);
                            if ($up->execute()) $message = "Profile picture uploaded successfully.";
                            else { @unlink($destination); $error = "Could not save the profile picture."; }
                            $up->close();
                        } else {
                            $error = "Image upload failed. Check folder permissions.";
                        }
                    }
                }
            }
        }

        $profile = loadPhotographerProfile($conn, $userId, $photographerId);
    }
}

$photoPath = trim((string)($profile["profile_image"] ?? ""));
$photoUrl = $photoPath !== "" ? e($photoPath) : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Photographer Profile | LUMILENS</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}body{background:#0c0c14;color:#fff;font-family:'Poppins',sans-serif;min-height:100vh}.topbar{background:#121218;border-bottom:1px solid rgba(214,183,123,.4);padding:20px 5%;display:flex;justify-content:space-between;align-items:center;gap:15px}.logo{font-family:'Playfair Display',serif;color:#d6b77b;font-size:28px;letter-spacing:4px}.nav{display:flex;gap:12px;flex-wrap:wrap}.nav a{color:#d6b77b;text-decoration:none;border:1px solid #d6b77b;padding:9px 15px;border-radius:5px;font-size:13px}.nav a:hover{background:#d6b77b;color:#111}.container{width:92%;max-width:950px;margin:42px auto 60px}.heading{text-align:center;margin-bottom:28px}.heading p{color:#bda477;font-size:12px;letter-spacing:3px}.heading h1{font-family:'Playfair Display',serif;color:#e5cf9e;font-size:38px;margin:8px 0}.heading span{color:#aaa;font-size:14px}.panel{background:#17171e;border:1px solid rgba(214,183,123,.35);border-radius:13px;padding:30px;margin-bottom:22px}.identity{text-align:center;margin-bottom:28px}.avatar{width:105px;height:105px;border-radius:50%;border:2px solid #d6b77b;object-fit:cover;margin-bottom:12px}.initial{width:105px;height:105px;border:2px solid #d6b77b;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#d6b77b;font-size:40px;margin:0 auto 12px}.identity h2{font-family:'Playfair Display',serif;color:#e5cf9e;font-size:25px}.identity small{color:#aaa}.message,.error{padding:13px;border-radius:6px;text-align:center;margin-bottom:18px}.message{background:#203b2b;color:#a8edbd}.error{background:#472525;color:#ffbaba}.panel h2{font-family:'Playfair Display',serif;color:#e5cf9e;font-size:24px;margin-bottom:22px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.field{display:flex;flex-direction:column;gap:8px}.field.full{grid-column:1/-1}label{color:#d6b77b;font-size:12px;letter-spacing:.7px}input,textarea{width:100%;background:#0c0c14;border:1px solid #444;color:#fff;border-radius:5px;padding:13px;font:14px 'Poppins',sans-serif;outline:none}input:focus,textarea:focus{border-color:#d6b77b}textarea{min-height:110px;resize:vertical}.hint{font-size:12px;color:#999}.btn{width:100%;border:0;border-radius:5px;background:#d6b77b;color:#111;padding:14px;font-weight:600;cursor:pointer;font-size:13px}.btn:hover{background:#e5cf9e}.form-grid .btn{grid-column:1/-1}.section-sep{height:1px;background:#383840;margin:26px 0}.footer{text-align:center;color:#777;padding:25px;font-size:12px}@media(max-width:650px){.topbar{flex-direction:column;align-items:flex-start}.container{margin:28px auto}.panel{padding:21px}.form-grid{grid-template-columns:1fr}.field.full,.form-grid .btn{grid-column:1}.heading h1{font-size:30px}}
</style>
</head>
<body>
<header class="topbar"><div class="logo">LUMILENS</div><nav class="nav"><a href="dashboard.php">Dashboard</a><a href="bookings.php">My Bookings</a><a href="logout.php">Logout</a></nav></header>
<main class="container">
<div class="heading"><p>PHOTOGRAPHER ACCOUNT</p><h1>My Profile</h1><span>Manage your professional details and account security.</span></div>
<section class="panel">
<div class="identity">
<?php if ($photoUrl !== ""): ?><img class="avatar" src="<?= $photoUrl ?>" alt="Profile picture"><?php else: ?><div class="initial"><?= e(strtoupper(substr($profile["full_name"],0,1))) ?></div><?php endif; ?>
<h2><?= e($profile["full_name"]) ?></h2><small> LUMILENS PHOTOGRAPHER </small>
</div>
<?php if ($message !== ""): ?><div class="message"><?= e($message) ?></div><?php endif; ?>
<?php if ($error !== ""): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
<h2>Edit Professional Profile</h2>
<form method="POST" class="form-grid">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION["photographer_profile_csrf"]) ?>"><input type="hidden" name="action" value="update_profile">
<div class="field"><label>FULL NAME *</label><input name="full_name" maxlength="100" required value="<?= e($profile["full_name"]) ?>"></div>
<div class="field"><label>EMAIL ADDRESS *</label><input type="email" name="email" maxlength="150" required value="<?= e($profile["email"]) ?>"></div>
<div class="field"><label>PHONE NUMBER</label><input name="phone" maxlength="20" value="<?= e($profile["phone"]) ?>"></div>
<div class="field"><label>SPECIALIZATION *</label><input name="specialization" maxlength="100" required value="<?= e($profile["specialization"]) ?>"></div>
<div class="field"><label>LOCATION *</label><input name="location" maxlength="150" required value="<?= e($profile["location"]) ?>"></div>
<div class="field"><label>YEARS OF EXPERIENCE *</label><input type="number" name="experience_years" min="0" max="60" required value="<?= (int)$profile["experience_years"] ?>"></div>
<div class="field full"><label>PROFESSIONAL BIO</label><textarea name="bio" maxlength="2000" placeholder="Tell customers about your photography experience..."><?= e($profile["bio"]) ?></textarea></div>
<div class="field"><label>HOURLY RATE</label><input value="Rs. <?= number_format((float)$profile["hourly_rate"],2) ?>" disabled><span class="hint">Hourly rate is managed by the administrator.</span></div>
<button class="btn" type="submit">SAVE PROFILE CHANGES</button>
</form>
<div class="section-sep"></div>
<h2>Update Profile Picture</h2>
<form method="POST" enctype="multipart/form-data" class="form-grid">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION["photographer_profile_csrf"]) ?>"><input type="hidden" name="action" value="upload_photo">
<div class="field full"><label>CHOOSE PROFILE IMAGE</label><input type="file" name="profile_picture" accept=".jpg,.jpeg,.png,.webp" required><span class="hint">JPG, PNG or WEBP · Maximum 2 MB</span></div>
<button class="btn" type="submit">UPLOAD PROFILE PICTURE</button>
</form>
<div class="section-sep"></div>
<h2>Change Password</h2>
<form method="POST" class="form-grid">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION["photographer_profile_csrf"]) ?>"><input type="hidden" name="action" value="change_password">
<div class="field full"><label>CURRENT PASSWORD</label><input type="password" name="current_password" autocomplete="current-password" required></div>
<div class="field"><label>NEW PASSWORD</label><input type="password" name="new_password" minlength="8" autocomplete="new-password" required></div>
<div class="field"><label>CONFIRM NEW PASSWORD</label><input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></div>
<button class="btn" type="submit">CHANGE PASSWORD</button>
</form>
</section>
</main>
<footer class="footer">© <?= date("Y") ?> LUMILENS Photography Studio. All Rights Reserved.</footer>
</body>
</html>
<?php $conn->close(); ?>

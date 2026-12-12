<?php
session_start();
require_once 'db.php';

$isLoggedIn = isset($_SESSION['user_id']);
$userRole = $_SESSION['role'] ?? '';
$userName = $_SESSION['full_name'] ?? '';

$customer = null;

$packagesResult = $conn->query(
    "SELECT package_id, package_name, price
     FROM packages
     ORDER BY package_id"
);

// Photographers for the booking dropdown
$photographersResult = $conn->query(
    "SELECT p.photographer_id, u.full_name,
            p.specialization, p.location
     FROM photographers p
     JOIN users u ON p.user_id = u.user_id
     WHERE p.is_available = 1
       AND u.role = 'PHOTOGRAPHER'
     ORDER BY u.full_name"
);

// Public photographer profiles
// Kept as a separate query so the booking dropdown result remains available.
$publicPhotographersResult = $conn->query(
    "SELECT p.photographer_id, u.full_name,
            p.bio, p.specialization, p.location,
            p.experience_years, p.hourly_rate, p.is_available
     FROM photographers p
     JOIN users u ON p.user_id = u.user_id
     WHERE u.role = 'PHOTOGRAPHER'
     ORDER BY u.full_name"
);

// Latest customer reviews for the public website
$publicReviewsResult = $conn->query(
    "SELECT r.rating, r.comment, r.created_at,
            customer.full_name AS customer_name,
            photographer_user.full_name AS photographer_name
     FROM reviews r
     JOIN users customer ON r.customer_id = customer.user_id
     JOIN photographers p ON r.photographer_id = p.photographer_id
     JOIN users photographer_user ON p.user_id = photographer_user.user_id
     ORDER BY r.created_at DESC, r.review_id DESC
     LIMIT 6"
);

$reviewSummaryResult = $conn->query(
    "SELECT COUNT(*) AS total_reviews, AVG(rating) AS average_rating
     FROM reviews"
);
$reviewSummary = $reviewSummaryResult ? $reviewSummaryResult->fetch_assoc() : null;

if ($isLoggedIn && $userRole === 'CUSTOMER') {
    $userId = (int) $_SESSION['user_id'];

    $stmt = $conn->prepare(
        "SELECT full_name, email, phone, profile_image
         FROM users
         WHERE user_id = ? AND role = 'CUSTOMER'"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $customer = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Main-page customer profile update
    $profileMessage = "";
    $profileError = "";

    if (empty($_SESSION["main_profile_csrf"])) {
        $_SESSION["main_profile_csrf"] = bin2hex(random_bytes(32));
    }

    // Change password from the main website profile section.
    if (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        isset($_POST["change_main_password"]) &&
        $customer
    ) {
        $token = $_POST["password_csrf_token"] ?? "";
        $currentPassword = $_POST["current_password"] ?? "";
        $newPassword = $_POST["new_password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (!hash_equals($_SESSION["main_profile_csrf"], $token)) {
            $profileError = "Invalid request. Please refresh and try again.";
        } elseif ($currentPassword === "" || $newPassword === "" || $confirmPassword === "") {
            $profileError = "Please complete all password fields.";
        } elseif (strlen($newPassword) < 8) {
            $profileError = "New password must contain at least 8 characters.";
        } elseif ($newPassword !== $confirmPassword) {
            $profileError = "New password and confirmation do not match.";
        } else {
            $passwordStmt = $conn->prepare(
                "SELECT password FROM users WHERE user_id = ? AND role = 'CUSTOMER' LIMIT 1"
            );
            $passwordStmt->bind_param("i", $userId);
            $passwordStmt->execute();
            $passwordRow = $passwordStmt->get_result()->fetch_assoc();
            $passwordStmt->close();

            if (!$passwordRow || !password_verify($currentPassword, $passwordRow["password"])) {
                $profileError = "Your current password is incorrect.";
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $passwordUpdate = $conn->prepare(
                    "UPDATE users SET password = ? WHERE user_id = ? AND role = 'CUSTOMER'"
                );
                $passwordUpdate->bind_param("si", $newHash, $userId);
                if ($passwordUpdate->execute()) {
                    $profileMessage = "Your password has been changed successfully.";
                } else {
                    $profileError = "Unable to change your password. Please try again.";
                }
                $passwordUpdate->close();
            }
        }
    }

    // Upload or replace customer profile picture.
    if (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        isset($_POST["upload_main_photo"]) &&
        $customer
    ) {
        $token = $_POST["photo_csrf_token"] ?? "";
        if (!hash_equals($_SESSION["main_profile_csrf"], $token)) {
            $profileError = "Invalid request. Please refresh and try again.";
        } elseif (!isset($_FILES["profile_photo"]) || $_FILES["profile_photo"]["error"] !== UPLOAD_ERR_OK) {
            $profileError = "Please choose an image to upload.";
        } elseif ($_FILES["profile_photo"]["size"] > 2 * 1024 * 1024) {
            $profileError = "Image must be 2 MB or smaller.";
        } else {
            $imageInfo = @getimagesize($_FILES["profile_photo"]["tmp_name"]);
            $mime = $imageInfo["mime"] ?? "";
            $allowedImages = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (!$imageInfo || !isset($allowedImages[$mime])) {
                $profileError = "Only JPG, PNG, and WEBP images are allowed.";
            } else {
                $uploadDirectory = __DIR__ . "/uploads/customer_profiles";
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true)) {
                    $profileError = "Unable to create the profile image folder.";
                } else {
                    $extension = $allowedImages[$mime];
                    $fileName = "customer_" . $userId . "_" . bin2hex(random_bytes(8)) . "." . $extension;
                    $relativePath = "uploads/customer_profiles/" . $fileName;
                    $destination = $uploadDirectory . "/" . $fileName;

                    if (!move_uploaded_file($_FILES["profile_photo"]["tmp_name"], $destination)) {
                        $profileError = "Unable to save the uploaded image.";
                    } else {
                        $photoUpdate = $conn->prepare(
                            "UPDATE users SET profile_image = ? WHERE user_id = ? AND role = 'CUSTOMER'"
                        );
                        $photoUpdate->bind_param("si", $relativePath, $userId);
                        if ($photoUpdate->execute()) {
                            $oldPhoto = $customer["profile_image"] ?? "";
                            if ($oldPhoto !== "" && strpos($oldPhoto, "uploads/customer_profiles/") === 0) {
                                $oldPath = __DIR__ . "/" . $oldPhoto;
                                if (is_file($oldPath)) {
                                    @unlink($oldPath);
                                }
                            }
                            $customer["profile_image"] = $relativePath;
                            $profileMessage = "Your profile picture has been updated successfully.";
                        } else {
                            @unlink($destination);
                            $profileError = "Unable to update your profile picture.";
                        }
                        $photoUpdate->close();
                    }
                }
            }
        }
    }

    if (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        isset($_POST["update_main_profile"]) &&
        $customer
    ) {
        $token = $_POST["csrf_token"] ?? "";
        $fullName = trim($_POST["full_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        if (!hash_equals($_SESSION["main_profile_csrf"], $token)) {
            $profileError = "Invalid request. Please refresh and try again.";
        } elseif ($fullName === "" || $email === "") {
            $profileError = "Full name and email address are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileError = "Please enter a valid email address.";
        } elseif (strlen($fullName) > 100 || strlen($email) > 150 || strlen($phone) > 20) {
            $profileError = "One or more fields exceed the allowed length.";
        } else {
            $check = $conn->prepare(
                "SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1"
            );
            $check->bind_param("si", $email, $userId);
            $check->execute();
            $emailExists = $check->get_result()->num_rows > 0;
            $check->close();

            if ($emailExists) {
                $profileError = "This email address is already registered.";
            } else {
                $update = $conn->prepare(
                    "UPDATE users SET full_name = ?, email = ?, phone = ?
                     WHERE user_id = ? AND role = 'CUSTOMER'"
                );
                $update->bind_param("sssi", $fullName, $email, $phone, $userId);

                if ($update->execute()) {
                    $_SESSION["full_name"] = $fullName;
                    $_SESSION["email"] = $email;
                    $userName = $fullName;
                    $customer["full_name"] = $fullName;
                    $customer["email"] = $email;
                    $customer["phone"] = $phone;
                    $profileMessage = "Your profile has been updated successfully.";
                } else {
                    $profileError = "Unable to update your profile. Please try again.";
                }
                $update->close();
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

<title>LUMILENS | Photography Studio</title>

<link rel="stylesheet" href="assets/css/style.css">

<style>
.booking-section {
    padding: 100px 7% !important;
    background: #0b0d16 !important;
    color: white;
}

.booking-container {
    max-width: 1050px;
    margin: auto;
}

.booking-heading {
    text-align: center !important;
    margin-bottom: 45px;
}

.booking-heading h2 {
    font-size: 38px;
    margin: 15px 0;
}

.booking-heading h2 span {
    color: #d2b477;
}

.booking-heading > p {
    color: #aaa;
}

.booking-form {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 25px !important;
    padding: 40px !important;
    background: #15161c !important;
    border: 1px solid rgba(210,180,119,.4);
    border-radius: 12px;
}

.booking-form .form-group {
    display: flex !important;
    flex-direction: column !important;
    gap: 10px;
}

.booking-form .full-width {
    grid-column: 1 / -1;
}

.booking-form label {
    color: #d2b477;
    font-size: 12px;
    letter-spacing: 2px;
}

.booking-form input,
.booking-form select,
.booking-form textarea {
    width: 100%;
    padding: 16px;
    background: #0b0d16;
    color: white;
    border: 1px solid #444;
    border-radius: 5px;
}

.booking-form input:focus,
.booking-form select:focus,
.booking-form textarea:focus {
    border-color: #d2b477;
    outline: none;
}

.booking-form button {
    grid-column: 1 / -1;
    padding: 16px 28px;
    width: fit-content;
    background: #d2b477;
    color: #111;
    border: none;
    border-radius: 5px;
    cursor: pointer;
}

.booking-form .availability-button {
    width: fit-content;
    padding: 13px 22px;
    background: transparent;
    border: 1px solid #d2b477;
    color: #d2b477;
    border-radius: 5px;
    cursor: pointer;
    transition: .3s;
}

.booking-form .availability-button:hover {
    background: #d2b477;
    color: #111;
}

#availabilityMessage {
    margin-top: 10px;
    font-size: 14px;
    font-weight: bold;
    line-height: 1.6;
}

/* PUBLIC PHOTOGRAPHER PROFILES */
.photographers-section {
    padding: 90px 7%;
    background: #10111a;
    color: #fff;
}

.photographers-heading {
    text-align: center;
    max-width: 750px;
    margin: 0 auto 45px;
}

.photographers-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    color: #d2b477;
    margin: 14px 0;
}

.photographers-heading > p:last-child {
    color: #aaa;
    line-height: 1.8;
}

.public-photographer-grid {
    max-width: 1200px;
    margin: auto;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 24px;
}

.public-photographer-card {
    background: #171820;
    border: 1px solid rgba(210,180,119,.32);
    border-radius: 10px;
    padding: 28px;
    transition: .3s ease;
}

.public-photographer-card:hover {
    transform: translateY(-5px);
    border-color: #d2b477;
    box-shadow: 0 12px 30px rgba(0,0,0,.2);
}

.public-photographer-card h3 {
    color: #e2c58c;
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 8px;
}

.public-photographer-card .public-specialization {
    color: #d2b477;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 15px;
}

.public-photographer-card .public-bio {
    color: #b9b9c0;
    font-size: 13px;
    line-height: 1.8;
    min-height: 70px;
    overflow-wrap: anywhere;
}

.public-photographer-meta {
    border-top: 1px solid #383943;
    margin-top: 20px;
    padding-top: 16px;
    display: grid;
    gap: 11px;
}

.public-photographer-meta p {
    color: #d4d0c8;
    font-size: 12px;
}

.public-photographer-meta span {
    color: #d2b477;
}

.no-photographers {
    grid-column: 1 / -1;
    text-align: center;
    color: #aaa;
    padding: 30px;
}

/* PHOTOGRAPHER SEARCH & FILTER */
.photographer-filter-panel {
    max-width: 1200px;
    margin: 0 auto 30px;
    padding: 22px;
    display: grid;
    grid-template-columns: 2fr 1fr 1fr 1fr auto;
    gap: 14px;
    align-items: end;
    background: #171820;
    border: 1px solid rgba(210,180,119,.32);
    border-radius: 10px;
}
.photographer-filter-field { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.photographer-filter-field label { color: #d2b477; font-size: 11px; letter-spacing: 1.2px; }
.photographer-filter-field input,
.photographer-filter-field select {
    width: 100%; min-width: 0; padding: 13px 12px;
    color: #fff; background: #0b0d16; border: 1px solid #454550;
    border-radius: 5px; outline: none;
}
.photographer-filter-field input:focus,
.photographer-filter-field select:focus { border-color: #d2b477; }
.photographer-filter-reset {
    padding: 13px 18px; border: 1px solid #d2b477; border-radius: 5px;
    color: #d2b477; background: transparent; cursor: pointer; white-space: nowrap;
}
.photographer-filter-reset:hover { background: #d2b477; color: #111; }
.photographer-results-count { max-width: 1200px; margin: 0 auto 18px; color: #aaa; font-size: 13px; }
.photographer-availability { display: inline-block; margin-top: 14px; padding: 6px 10px; border-radius: 20px; font-size: 11px; }
.photographer-availability.available { color: #9ee0b0; background: rgba(65,150,90,.14); }
.photographer-availability.unavailable { color: #e6a3a3; background: rgba(170,65,65,.14); }
.public-photographer-card[hidden] { display: none !important; }

@media(max-width: 900px) {
    .photographer-filter-panel { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .photographer-filter-reset { min-height: 44px; }
}
@media(max-width: 650px) {
    .photographer-filter-panel { grid-template-columns: 1fr; padding: 18px; }
}

@media(max-width: 650px) {
    .photographers-section {
        padding: 65px 5%;
    }

    .photographers-heading h2 {
        font-size: 28px;
    }
}

@media(max-width: 650px) {
    .booking-section {
        padding: 65px 5% !important;
    }

    .booking-heading h2 {
        font-size: 27px;
    }

    .booking-form {
        grid-template-columns: 1fr !important;
        padding: 22px !important;
    }

    .booking-form .full-width,
    .booking-form button {
        grid-column: 1;
    }
}

/* PUBLIC CUSTOMER REVIEWS */
.reviews-section {
    padding: 90px 7%;
    background: #0b0d16;
    color: #fff;
}
.reviews-heading {
    max-width: 760px;
    margin: 0 auto 38px;
    text-align: center;
}
.reviews-heading .section-subtitle { color: #d2b477; letter-spacing: 3px; font-size: 12px; }
.reviews-heading h2 {
    color: #e2c58c;
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    margin: 14px 0;
}
.reviews-heading > p:last-child { color: #aaa; line-height: 1.8; }
.review-summary { color: #d2b477; margin-top: 18px; font-weight: 600; }
.public-review-grid {
    max-width: 1200px;
    margin: auto;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 22px;
}
.public-review-card {
    background: #171820;
    border: 1px solid rgba(210,180,119,.32);
    border-radius: 10px;
    padding: 26px;
    transition: .3s ease;
}
.public-review-card:hover { transform: translateY(-5px); border-color: #d2b477; }
.public-review-stars { color: #e2c58c; letter-spacing: 3px; font-size: 19px; margin-bottom: 14px; }
.public-review-comment { color: #d4d0c8; line-height: 1.8; font-size: 14px; overflow-wrap: anywhere; }
.public-review-person { border-top: 1px solid #383943; margin-top: 20px; padding-top: 15px; }
.public-review-person strong { display: block; color: #e2c58c; margin-bottom: 5px; }
.public-review-person span { color: #aaa; font-size: 12px; }
.no-reviews { grid-column: 1 / -1; text-align: center; color: #aaa; padding: 30px; }
@media(max-width: 650px) {
    .reviews-section { padding: 65px 5%; }
    .reviews-heading h2 { font-size: 28px; }
}


/* CUSTOMER PROFILE - INTEGRATED INTO THE MAIN WEBSITE */
.main-profile-section {
    padding: 100px 7%;
    background: #080b12;
    color: #fff;
    scroll-margin-top: 100px;
}
.main-profile-container { max-width: 950px; margin: auto; }
.main-profile-heading { text-align: center; margin-bottom: 40px; }
.main-profile-heading .profile-eyebrow { color: #d2b477; letter-spacing: 3px; font-size: 12px; }
.main-profile-heading h2 {
    color: #fff; font-family: 'Playfair Display', serif;
    font-size: 38px; margin: 14px 0;
}
.main-profile-heading h2 span { color: #d2b477; }
.main-profile-heading .profile-intro { color: #aaa; }
.main-profile-card {
    background: #171820; border: 1px solid rgba(210,180,119,.4);
    border-radius: 14px; padding: 38px;
}
.main-profile-avatar {
    width: 88px; height: 88px; margin: 0 auto 14px;
    border: 2px solid #d2b477; border-radius: 50%;
    display: flex; justify-content: center; align-items: center;
    color: #d2b477; font-size: 35px; font-family: 'Playfair Display', serif;
}
.main-profile-card h3 {
    color: #e2c58c; text-align: center;
    font-family: 'Playfair Display', serif; font-size: 25px;
}
.main-profile-role { color: #aaa; text-align: center; font-size: 12px; margin: 7px 0 28px; }
.main-profile-form { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
.main-profile-field { display: flex; flex-direction: column; gap: 9px; }
.main-profile-field label { color: #d2b477; font-size: 12px; letter-spacing: 1px; }
.main-profile-field input {
    width: 100%; padding: 14px; background: #0b0d16; color: #fff;
    border: 1px solid #444; border-radius: 5px; outline: none;
}
.main-profile-field input:focus { border-color: #d2b477; }
.main-profile-save {
    grid-column: 1 / -1; padding: 15px; background: #d2b477; color: #111;
    border: 0; border-radius: 5px; font-weight: 600; cursor: pointer;
}
.main-profile-save:hover { background: #e2c58c; }
.main-profile-message { padding: 12px; margin-bottom: 18px; border-radius: 5px; text-align: center; }
.main-profile-message.success { color: #a8edbd; background: #203b2b; }
.main-profile-message.error { color: #ffbaba; background: #472525; }
.main-profile-extra { margin-top: 30px; padding-top: 25px; border-top: 1px solid #383943; text-align: left; }
.main-profile-extra h4 { color: #e2c58c; font-family: 'Playfair Display', serif; font-size: 21px; margin-bottom: 17px; }
.main-profile-extra-form { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.main-profile-extra-form .full-width { grid-column: 1 / -1; }
.main-profile-extra-form input[type="password"], .main-profile-extra-form input[type="file"] {
    width: 100%; padding: 13px; background: #0b0d16; color: #fff;
    border: 1px solid #444; border-radius: 5px;
}
.main-profile-extra-form button { padding: 13px 18px; background: #c6a46a; color: #111; border: 0; border-radius: 5px; font-weight: 600; cursor: pointer; }
.main-profile-photo-preview { width: 92px; height: 92px; border-radius: 50%; object-fit: cover; display: block; margin: 0 auto 14px; border: 2px solid #d2b477; }
.main-profile-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
.main-profile-links { text-align: center; margin-top: 22px; }
.main-profile-links a { color: #d2b477; text-decoration: none; }
@media(max-width: 650px) {
    .main-profile-section { padding: 65px 5%; }
    .main-profile-card { padding: 23px; }
    .main-profile-form { grid-template-columns: 1fr; }
    .main-profile-save { grid-column: 1; }
    .main-profile-extra-form { grid-template-columns: 1fr; }
    .main-profile-extra-form .full-width { grid-column: 1; }
    .main-profile-heading h2 { font-size: 30px; }
}

</style>
</head>

<body>

<!-- NAVIGATION BAR -->
<header class="navbar">

    <a href="index.php" class="logo">
        LUMI<span>LENS</span>
        <small>PHOTOGRAPHY STUDIO</small>
    </a>

    <nav class="nav-links">
        <a href="index.php" class="active">Home</a>
        <a href="#about">About</a>
        <a href="#packages">Packages</a>
        <a href="#portfolio">Portfolio</a>
        <a href="#photographers">Photographers</a>
        <a href="#reviews">Reviews</a>
        <a href="#contact">Contact</a>
    </nav>

    <?php if (!$isLoggedIn): ?>

      <div class="nav-account">
    <a href="login.php" class="login-btn">Login</a>
</div>

    <?php elseif ($userRole === 'CUSTOMER'): ?>

        <div class="nav-account">
            <span>Welcome, <?php echo htmlspecialchars($userName); ?></span>

            <a href="my_bookings.php" class="login-btn">
                My Bookings
            </a>

            <a href="#profile" class="login-btn">
                My Profile
            </a>

            <a href="logout.php" class="login-btn">
                Logout
            </a>
        </div>

    <?php elseif ($userRole === 'ADMIN'): ?>

        <div class="nav-account">
            <a href="admin/dashboard.php" class="login-btn">
                Admin Dashboard
            </a>
            <a href="admin/logout.php" class="login-btn">Logout</a>
        </div>

    <?php endif; ?>

</header>

<!-- HERO SECTION -->
<section class="hero">

    <div class="hero-content">

        <p class="hero-subtitle">PROFESSIONAL PHOTOGRAPHY</p>

        <h1>
            Capture<br>
            Your <span>Story.</span>
        </h1>

        <p class="hero-description">
            Every moment has a story.
            Let us capture your most beautiful memories
            with creativity and passion.
        </p>

        <div class="hero-buttons">
            <a href="#booking" class="primary-btn">
                Book a Session →
            </a>

            <a href="#portfolio" class="secondary-btn">
                Explore Gallery
            </a>
        </div>

    </div>

    <div class="hero-indicator">
        <span>01</span> / 03
    </div>

</section>

<!-- ABOUT US SECTION -->
<section class="about-section" id="about">

    <div class="about-image">

        <img
            src="https://images.unsplash.com/photo-1516035069371-29a1b244cc32"
            alt="Professional Photography Camera"
        >

        <div class="image-label">
            <span>EST. 2026</span>
            <p>Capturing Timeless Memories</p>
        </div>

    </div>

    <div class="about-content">

        <p class="section-subtitle">OUR STORY</p>

        <h2>
            More Than Just<br>
            <span>Photography.</span>
        </h2>

        <p class="about-description">
            At LUMILENS, we believe every photograph
            tells a beautiful story.

            Our passion is to capture life's most
            precious moments through creativity,
            artistic vision and professional excellence.
        </p>

        <div class="about-features">

            <div class="feature">
                <span>01</span>
                <div>
                    <h3>Creative Vision</h3>
                    <p>Every frame tells a unique story.</p>
                </div>
            </div>

            <div class="feature">
                <span>02</span>
                <div>
                    <h3>Professional Quality</h3>
                    <p>Beautiful memories captured with care.</p>
                </div>
            </div>

            <div class="feature">
                <span>03</span>
                <div>
                    <h3>Client Focused</h3>
                    <p>Your moments are our priority.</p>
                </div>
            </div>

        </div>

        <a href="#portfolio" class="about-btn">
            Discover Our Work →
        </a>

    </div>

</section>

<!-- PACKAGES SECTION -->
<section class="packages-section" id="packages">

    <div class="packages-heading">
        <p class="section-subtitle">OUR PACKAGES</p>
        <h2>Choose Your <span>Experience.</span></h2>
        <p>Beautiful photography experiences designed for your special moments.</p>
    </div>

    <div class="packages-container">

        <div class="package-card">
            <p class="package-number">01 / BASIC</p>
            <h3>Essential</h3>
            <p class="package-description">Perfect for simple and beautiful memories.</p>

            <div class="package-price">
                <span>LKR</span> 15,000
            </div>

            <ul>
                <li>1 Hour Photography Session</li>
                <li>20 Edited Photographs</li>
                <li>Digital Photo Gallery</li>
                <li>Online Delivery</li>
            </ul>

            <a href="#booking" class="package-btn">Book This Package →</a>
        </div>

        <div class="package-card featured-package">
            <p class="package-number">02 / PREMIUM</p>
            <div class="popular-label">MOST POPULAR</div>

            <h3>Signature</h3>
            <p class="package-description">A complete experience for unforgettable moments.</p>

            <div class="package-price">
                <span>LKR</span> 30,000
            </div>

            <ul>
                <li>2 Hours Photography Session</li>
                <li>40 Edited Photographs</li>
                <li>Premium Photo Editing</li>
                <li>Digital Photo Gallery</li>
                <li>Priority Delivery</li>
            </ul>

            <a href="#booking" class="package-btn">Book This Package →</a>
        </div>

        <div class="package-card">
            <p class="package-number">03 / LUXURY</p>
            <h3>Prestige</h3>
            <p class="package-description">The ultimate photography experience.</p>

            <div class="package-price">
                <span>LKR</span> 50,000
            </div>

            <ul>
                <li>4 Hours Photography Session</li>
                <li>70 Edited Photographs</li>
                <li>Luxury Photo Editing</li>
                <li>Premium Digital Gallery</li>
                <li>Priority Delivery</li>
                <li>Printed Photo Album</li>
            </ul>

            <a href="#booking" class="package-btn">Book This Package →</a>
        </div>

    </div>

</section>
<!-- PORTFOLIO SECTION -->
<section class="portfolio-section" id="portfolio">

    <div class="portfolio-heading">
        <p class="section-subtitle">OUR CREATIVE WORK</p>

        <h2>Stories Through <span>Our Lens</span></h2>

        <p>
            A collection of beautiful moments, creative perspectives
            and unforgettable memories captured through our lens.
        </p>
    </div>

    <div class="portfolio-grid">

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1519741497674-611481863552?w=900"
                alt="Wedding Photography">

            <div class="portfolio-overlay">
                <span>01 / LOVE STORIES</span>
                <h3>Wedding Photography</h3>
                <p>Beautiful moments, forever memories.</p>
            </div>
        </div>

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=900"
                alt="Portrait Photography">

            <div class="portfolio-overlay">
                <span>02 / PERSONALITY</span>
                <h3>Portrait Photography</h3>
                <p>Every face tells a story.</p>
            </div>
        </div>

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1492684223066-81342ee5ff30?w=900"
                alt="Event Photography">

            <div class="portfolio-overlay">
                <span>03 / CELEBRATIONS</span>
                <h3>Event Photography</h3>
                <p>Capturing moments worth remembering.</p>
            </div>
        </div>

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1470770841072-f978cf4d019e?w=900"
                alt="Nature and Landscape Photography">

            <div class="portfolio-overlay">
                <span>04 / NATURE</span>
                <h3>Nature & Landscape</h3>
                <p>Discovering beauty in every direction.</p>
            </div>
        </div>

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1506157786151-b8491531f063?w=900"
                alt="Concert Photography">

            <div class="portfolio-overlay">
                <span>05 / LIVE MOMENTS</span>
                <h3>Music & Concerts</h3>
                <p>Energy, emotion and unforgettable performances.</p>
            </div>
        </div>

        <div class="portfolio-item">
            <img
                src="https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=900"
                alt="Travel Photography">

            <div class="portfolio-overlay">
                <span>06 / ADVENTURES</span>
                <h3>Travel Photography</h3>
                <p>Exploring the world through our lens.</p>
            </div>
        </div>

    </div>

    <div class="portfolio-footer">
        <p>EVERY FRAME HAS A STORY TO TELL.</p>
    </div>

</section>

<!-- PHOTOGRAPHER PROFILES SECTION -->
<section class="photographers-section" id="photographers">

    <div class="photographers-heading">
        <p class="section-subtitle">MEET THE TEAM</p>
        <h2>Our <span>Professional Photographers</span></h2>
        <p>
            Get to know the creative professionals who will help capture
            your special moments. Profile information is updated by each photographer.
        </p>
    </div>

    <div class="photographer-filter-panel" role="search" aria-label="Search and filter photographers">
        <div class="photographer-filter-field">
            <label for="photographerSearch">SEARCH PHOTOGRAPHER</label>
            <input type="search" id="photographerSearch" placeholder="Name or keyword..." autocomplete="off">
        </div>
        <div class="photographer-filter-field">
            <label for="photographerLocation">LOCATION</label>
            <select id="photographerLocation">
                <option value="">All Locations</option>
                <?php
                $publicPhotographersResult->data_seek(0);
                $locationOptions = [];
                while ($locationRow = $publicPhotographersResult->fetch_assoc()) {
                    $locationValue = trim((string)($locationRow['location'] ?? ''));
                    if ($locationValue !== '' && !in_array($locationValue, $locationOptions, true)) {
                        $locationOptions[] = $locationValue;
                    }
                }
                sort($locationOptions, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($locationOptions as $locationOption):
                ?>
                    <option value="<?= htmlspecialchars($locationOption, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($locationOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
                <?php $publicPhotographersResult->data_seek(0); ?>
            </select>
        </div>
        <div class="photographer-filter-field">
            <label for="photographerSpecialization">SPECIALIZATION</label>
            <select id="photographerSpecialization">
                <option value="">All Specializations</option>
                <?php
                $specializationOptions = [];
                while ($specializationRow = $publicPhotographersResult->fetch_assoc()) {
                    $specializationValue = trim((string)($specializationRow['specialization'] ?? ''));
                    if ($specializationValue !== '' && !in_array($specializationValue, $specializationOptions, true)) {
                        $specializationOptions[] = $specializationValue;
                    }
                }
                sort($specializationOptions, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($specializationOptions as $specializationOption):
                ?>
                    <option value="<?= htmlspecialchars($specializationOption, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($specializationOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
                <?php $publicPhotographersResult->data_seek(0); ?>
            </select>
        </div>
        <div class="photographer-filter-field">
            <label for="photographerAvailability">AVAILABILITY</label>
            <select id="photographerAvailability">
                <option value="all">All Photographers</option>
                <option value="available">Available</option>
                <option value="unavailable">Currently Unavailable</option>
            </select>
        </div>
        <button type="button" class="photographer-filter-reset" id="resetPhotographerFilters">Reset Filters</button>
    </div>
    <p class="photographer-results-count" id="photographerResultsCount" aria-live="polite">Showing all photographers</p>

    <div class="public-photographer-grid" id="publicPhotographerGrid">

        <?php if ($publicPhotographersResult && $publicPhotographersResult->num_rows > 0): ?>

            <?php while ($publicPhotographer = $publicPhotographersResult->fetch_assoc()): ?>

                <article class="public-photographer-card"
                    data-name="<?= htmlspecialchars($publicPhotographer['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                    data-specialization="<?= htmlspecialchars($publicPhotographer['specialization'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    data-location="<?= htmlspecialchars($publicPhotographer['location'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    data-availability="<?= !empty($publicPhotographer['is_available']) ? 'available' : 'unavailable' ?>">

                    <h3>
                        <?= htmlspecialchars($publicPhotographer['full_name'], ENT_QUOTES, 'UTF-8') ?>
                    </h3>

                    <p class="public-specialization">
                        <?= htmlspecialchars($publicPhotographer['specialization'] ?: 'Professional Photographer', ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <p class="public-bio">
                        <?= htmlspecialchars($publicPhotographer['bio'] ?: 'Dedicated to capturing beautiful moments and creating lasting memories.', ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <div class="public-photographer-meta">

                        <p>
                            <span>Location:</span>
                            <?= htmlspecialchars($publicPhotographer['location'] ?: 'Not specified', ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <p>
                            <span>Experience:</span>
                            <?= (int)$publicPhotographer['experience_years'] ?> Years
                        </p>

                        <p>
                            <span>Hourly Rate:</span>
                            Rs. <?= number_format((float)$publicPhotographer['hourly_rate'], 2) ?>
                        </p>

                    </div>

                    <span class="photographer-availability <?= !empty($publicPhotographer['is_available']) ? 'available' : 'unavailable' ?>">
                        <?= !empty($publicPhotographer['is_available']) ? '● Available for Booking' : '● Currently Unavailable' ?>
                    </span>

                </article>

            <?php endwhile; ?>

        <?php else: ?>

            <p class="no-photographers">
                No photographers are currently available.
            </p>

        <?php endif; ?>

    </div>

</section>

<!-- CUSTOMER PROFILE SECTION - DISPLAYED INSIDE THE MAIN WEBSITE -->
<?php if ($isLoggedIn && $userRole === 'CUSTOMER' && $customer): ?>
<section class="main-profile-section" id="profile">
    <div class="main-profile-container">
        <div class="main-profile-heading">
            <p class="profile-eyebrow">MY ACCOUNT</p>
            <h2>My <span>Profile</span></h2>
            <p class="profile-intro">Manage your personal information and account details.</p>
        </div>

        <div class="main-profile-card">
            <div class="main-profile-avatar">
                <?php if (!empty($customer['profile_image'])): ?>
                    <img src="<?= htmlspecialchars($customer['profile_image'], ENT_QUOTES, 'UTF-8') ?>" alt="Customer profile picture">
                <?php else: ?>
                    <?= htmlspecialchars(strtoupper(substr($customer['full_name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                <?php endif; ?>
            </div>
            <h3><?= htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="main-profile-role">LUMILENS CUSTOMER</p>

            <?php if (!empty($profileMessage)): ?>
                <div class="main-profile-message success"><?= htmlspecialchars($profileMessage, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if (!empty($profileError)): ?>
                <div class="main-profile-message error"><?= htmlspecialchars($profileError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" action="index.php#profile" class="main-profile-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['main_profile_csrf'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="main-profile-field">
                    <label for="main-profile-name">FULL NAME</label>
                    <input id="main-profile-name" type="text" name="full_name" maxlength="100" required value="<?= htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="main-profile-field">
                    <label for="main-profile-email">EMAIL ADDRESS</label>
                    <input id="main-profile-email" type="email" name="email" maxlength="150" required value="<?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="main-profile-field">
                    <label for="main-profile-phone">PHONE NUMBER</label>
                    <input id="main-profile-phone" type="tel" name="phone" maxlength="20" value="<?= htmlspecialchars($customer['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <button type="submit" name="update_main_profile" value="1" class="main-profile-save">SAVE CHANGES →</button>
            </form>

            <div class="main-profile-extra">
                <h4>Update Profile Picture</h4>
                <form method="POST" action="index.php#profile" enctype="multipart/form-data" class="main-profile-extra-form">
                    <input type="hidden" name="photo_csrf_token" value="<?= htmlspecialchars($_SESSION['main_profile_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="full-width">
                        <input type="file" name="profile_photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                        <small style="display:block;color:#999;margin-top:8px;">JPG, PNG or WEBP · Maximum 2 MB</small>
                    </div>
                    <button type="submit" name="upload_main_photo" value="1" class="full-width">UPLOAD PROFILE PICTURE</button>
                </form>
            </div>

            <div class="main-profile-extra">
                <h4>Change Password</h4>
                <form method="POST" action="index.php#profile" class="main-profile-extra-form" autocomplete="off">
                    <input type="hidden" name="password_csrf_token" value="<?= htmlspecialchars($_SESSION['main_profile_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="main-profile-field full-width">
                        <label for="current-password">CURRENT PASSWORD</label>
                        <input id="current-password" type="password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="main-profile-field">
                        <label for="new-password">NEW PASSWORD</label>
                        <input id="new-password" type="password" name="new_password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="main-profile-field">
                        <label for="confirm-password">CONFIRM NEW PASSWORD</label>
                        <input id="confirm-password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <button type="submit" name="change_main_password" value="1" class="full-width">CHANGE PASSWORD</button>
                </form>
            </div>

            <div class="main-profile-links">
                <a href="my_bookings.php">View My Bookings →</a>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- BOOKING SECTION -->
<section class="booking-section" id="booking">

    <div class="booking-container">

        <div class="booking-heading">
            <p class="section-subtitle">RESERVE YOUR MOMENT</p>
            <h2>Book Your <span>Photography Session</span></h2>
            <p>Tell us about your special occasion. Let's capture it beautifully.</p>
        </div>

        <?php if (isset($_GET['booking']) && $_GET['booking'] === 'success'): ?>

            <p class="form-success">
                Your booking has been submitted successfully!
            </p>

        <?php elseif (isset($_GET['booking']) && $_GET['booking'] === 'error'): ?>

            <p class="form-error">
                Booking failed. Please check your details and try again.
            </p>

        <?php elseif (isset($_GET['booking']) && $_GET['booking'] === 'unavailable'): ?>

            <p class="form-error">
                Sorry! This photographer is already booked for this date and time.
                Please select another time.
            </p>

        <?php endif; ?>

        <?php if (!$isLoggedIn || $userRole !== 'CUSTOMER' || !$customer): ?>

            <div style="text-align:center; padding:40px;">
                <h3 style="color:#d2b477;">Login Required</h3>

                <p style="color:#aaa; margin:15px 0;">
                    Please login to your customer account to book a photography session.
                </p>

                <a href="login.php" class="primary-btn">
                    Login to Continue →
                </a>

                <p style="margin-top:20px; color:#aaa;">
                    Don't have an account?
                    <a href="register.php" style="color:#d2b477;">Register Here</a>
                </p>
            </div>

        <?php else: ?>

            <form action="booking_process.php" method="POST" class="booking-form">

                <div class="form-group">
                    <label>Full Name</label>
                    <input
                        type="text"
                        name="customer_name"
                        value="<?php echo htmlspecialchars($customer['full_name']); ?>"
                        readonly required>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input
                        type="email"
                        name="email"
                        value="<?php echo htmlspecialchars($customer['email']); ?>"
                        readonly required>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input
                        type="tel"
                        name="phone"
                        value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>"
                        readonly required>
                </div>

                <div class="form-group">
                    <label>Photography Package</label>

                    <select name="package_id" id="package_id" required>
                        <option value="">Select a package</option>

                        <?php if ($packagesResult): ?>
                            <?php while ($package = $packagesResult->fetch_assoc()): ?>
                                <option value="<?php echo (int)$package['package_id']; ?>">
                                    <?php echo htmlspecialchars($package['package_name']); ?>
                                    - LKR <?php echo number_format((float)$package['price'], 2); ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>

                    </select>
                </div>

                <!-- PHOTOGRAPHER SELECTION -->
                <div class="form-group">
                    <label>Select Photographer</label>

                    <select name="photographer_id" id="photographer_id" required>
                        <option value="">Select a photographer</option>

                        <?php if ($photographersResult): ?>
                            <?php while ($photographer = $photographersResult->fetch_assoc()): ?>

                                <option value="<?php echo (int)$photographer['photographer_id']; ?>">
                                    <?php echo htmlspecialchars($photographer['full_name']); ?>
                                    - <?php echo htmlspecialchars($photographer['specialization']); ?>
                                </option>

                            <?php endwhile; ?>
                        <?php endif; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Event Date</label>
                    <input
                        type="date"
                        name="booking_date"
                        id="booking_date"
                        min="<?php echo date('Y-m-d'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label>Start Time</label>
                    <input
                        type="time"
                        name="start_time"
                        id="start_time"
                        required>
                </div>

                <div class="form-group">
                    <label>Event Location</label>
                    <input
                        type="text"
                        name="event_location"
                        placeholder="Enter event location"
                        required>
                </div>

                <!-- AVAILABILITY CHECKER -->
                <div class="form-group full-width">

                    <button
                        type="button"
                        class="availability-button"
                        id="checkAvailability">

                        Check Photographer Availability

                    </button>

                    <p id="availabilityMessage" aria-live="polite"></p>

                </div>

                <div class="form-group full-width">
                    <label>Special Requests</label>
                    <textarea
                        name="special_requests"
                        rows="5"
                        placeholder="Tell us more about your event..."></textarea>
                </div>

                <button type="submit" class="primary-btn">
                    Submit Booking →
                </button>

            </form>

        <?php endif; ?>

    </div>

</section>

<!-- PUBLIC CUSTOMER REVIEWS SECTION -->
<section class="reviews-section" id="reviews">
    <div class="reviews-heading">
        <p class="section-subtitle">CLIENT EXPERIENCES</p>
        <h2>Words From <span>Our Clients</span></h2>
        <p>Real experiences shared by customers who trusted LUMILENS with their special moments.</p>
        <?php if ($reviewSummary && (int)$reviewSummary['total_reviews'] > 0): ?>
            <p class="review-summary">
                <?= number_format((float)$reviewSummary['average_rating'], 1) ?> / 5.0 Average Rating
                &nbsp; | &nbsp; <?= (int)$reviewSummary['total_reviews'] ?> Customer Reviews
            </p>
        <?php endif; ?>
    </div>

    <div class="public-review-grid">
        <?php if ($publicReviewsResult && $publicReviewsResult->num_rows > 0): ?>
            <?php while ($review = $publicReviewsResult->fetch_assoc()): ?>
                <article class="public-review-card">
                    <div class="public-review-stars" aria-label="<?= (int)$review['rating'] ?> out of 5 stars">
                        <?= str_repeat('★', max(0, min(5, (int)$review['rating']))) ?><?= str_repeat('☆', 5 - max(0, min(5, (int)$review['rating']))) ?>
                    </div>
                    <p class="public-review-comment">
                        “<?= htmlspecialchars($review['comment'] ?? '', ENT_QUOTES, 'UTF-8') ?>”
                    </p>
                    <div class="public-review-person">
                        <strong><?= htmlspecialchars($review['customer_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span>Photographer: <?= htmlspecialchars($review['photographer_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </article>
            <?php endwhile; ?>
        <?php else: ?>
            <p class="no-reviews">No customer reviews yet. Be the first to share your experience!</p>
        <?php endif; ?>
    </div>
</section>

<!-- CONTACT SECTION -->
<section class="contact-section" id="contact">

    <div class="contact-heading">
        <p class="section-subtitle">GET IN TOUCH</p>

        <h2>Let's Create <span>Something Beautiful</span></h2>

        <p>
            Have a special moment to capture?
            Get in touch with us and let's create something unforgettable.
        </p>
    </div>

    <?php if (isset($_GET['contact']) && $_GET['contact'] === 'success'): ?>

        <div class="form-success">
            Thank you! Your message has been sent successfully.
        </div>

    <?php elseif (isset($_GET['contact']) && $_GET['contact'] === 'error'): ?>

        <div class="form-error">
            Something went wrong. Please check your details and try again.
        </div>

    <?php endif; ?>

    <div class="contact-container">

        <div class="contact-info">

            <p class="contact-small-title">CONTACT INFORMATION</p>

            <h3>We'd Love To Hear From You.</h3>

            <p class="contact-description">
                Whether you are planning a wedding, portrait session,
                special event or creative project, we are here to help.
            </p>

            <div class="contact-detail">
                <span>01</span>
                <div>
                    <h4>Our Studio</h4>
                    <p>Photography Studio</p>
                </div>
            </div>

            <div class="contact-detail">
                <span>02</span>
                <div>
                    <h4>Email Us</h4>
                    <p>Contact us for photography inquiries.</p>
                </div>
            </div>

            <div class="contact-detail">
                <span>03</span>
                <div>
                    <h4>Working Hours</h4>
                    <p>Monday - Saturday</p>
                </div>
            </div>

            <div class="contact-note">
                EVERY MOMENT DESERVES TO BE REMEMBERED.
            </div>

        </div>

        <div class="contact-form-container">

            <form
                class="contact-form"
                action="contact_process.php"
                method="POST">

                <div class="form-row">

                    <div class="form-group">
                        <label for="contact-name">YOUR NAME</label>

                        <input
                            type="text"
                            id="contact-name"
                            name="name"
                            placeholder="Enter your name"
                            required>
                    </div>

                    <div class="form-group">
                        <label for="contact-email">EMAIL ADDRESS</label>

                        <input
                            type="email"
                            id="contact-email"
                            name="email"
                            placeholder="Enter your email"
                            required>
                    </div>

                </div>

                <div class="form-group">
                    <label for="contact-subject">PHOTOGRAPHY SERVICE</label>

                    <select id="contact-subject" name="subject" required>
                        <option value="">Select a service</option>
                        <option value="Wedding Photography">Wedding Photography</option>
                        <option value="Portrait Photography">Portrait Photography</option>
                        <option value="Event Photography">Event Photography</option>
                        <option value="Nature Photography">Nature Photography</option>
                        <option value="Concert Photography">Concert Photography</option>
                        <option value="Travel Photography">Travel Photography</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="contact-message">YOUR MESSAGE</label>

                    <textarea
                        id="contact-message"
                        name="message"
                        rows="5"
                        placeholder="Tell us about your photography requirements..."
                        required></textarea>
                </div>

                <button type="submit" class="contact-submit">
                    SEND MESSAGE <span>→</span>
                </button>

            </form>

        </div>

    </div>

</section>

<!-- PHOTOGRAPHER SEARCH & FILTER JAVASCRIPT -->
<script>
(function () {
    const searchInput = document.getElementById('photographerSearch');
    const locationSelect = document.getElementById('photographerLocation');
    const specializationSelect = document.getElementById('photographerSpecialization');
    const availabilitySelect = document.getElementById('photographerAvailability');
    const resetButton = document.getElementById('resetPhotographerFilters');
    const resultsCount = document.getElementById('photographerResultsCount');
    const cards = Array.from(document.querySelectorAll('#publicPhotographerGrid .public-photographer-card'));

    if (!searchInput || !locationSelect || !specializationSelect || !availabilitySelect || !resetButton || !resultsCount) return;

    function applyPhotographerFilters() {
        const search = searchInput.value.trim().toLocaleLowerCase();
        const location = locationSelect.value.trim().toLocaleLowerCase();
        const specialization = specializationSelect.value.trim().toLocaleLowerCase();
        const availability = availabilitySelect.value;
        let visibleCount = 0;

        cards.forEach(function (card) {
            const name = (card.dataset.name || '').toLocaleLowerCase();
            const cardLocation = (card.dataset.location || '').toLocaleLowerCase();
            const cardSpecialization = (card.dataset.specialization || '').toLocaleLowerCase();
            const cardAvailability = card.dataset.availability || 'unavailable';
            const searchableText = [name, cardLocation, cardSpecialization, card.textContent].join(' ').toLocaleLowerCase();

            const matches = (!search || searchableText.includes(search))
                && (!location || cardLocation === location)
                && (!specialization || cardSpecialization === specialization)
                && (availability === 'all' || cardAvailability === availability);

            card.hidden = !matches;
            if (matches) visibleCount++;
        });

        resultsCount.textContent = 'Showing ' + visibleCount + ' of ' + cards.length + ' photographer' + (cards.length === 1 ? '' : 's');
    }

    [searchInput, locationSelect, specializationSelect, availabilitySelect].forEach(function (control) {
        control.addEventListener(control === searchInput ? 'input' : 'change', applyPhotographerFilters);
    });

    resetButton.addEventListener('click', function () {
        searchInput.value = '';
        locationSelect.value = '';
        specializationSelect.value = '';
        availabilitySelect.value = 'all';
        applyPhotographerFilters();
    });

    applyPhotographerFilters();
})();
</script>

<!-- PHOTOGRAPHER AVAILABILITY JAVASCRIPT -->
<script>
const availabilityButton = document.getElementById('checkAvailability');

if (availabilityButton) {

    availabilityButton.addEventListener('click', async function () {

        const photographerId = document.getElementById('photographer_id').value;
        const packageId = document.getElementById('package_id').value;
        const bookingDate = document.getElementById('booking_date').value;
        const startTime = document.getElementById('start_time').value;

        const message = document.getElementById('availabilityMessage');

        if (!photographerId || !packageId || !bookingDate || !startTime) {

            message.style.color = '#e0a0a0';

            message.textContent =
                'Please select a photographer, package, date and time.';

            return;
        }

        availabilityButton.disabled = true;
        availabilityButton.textContent = 'Checking Availability...';

        message.style.color = '#d2b477';
        message.textContent = 'Please wait while we check availability...';

        const formData = new URLSearchParams();

        formData.append('photographer_id', photographerId);
        formData.append('package_id', packageId);
        formData.append('booking_date', bookingDate);
        formData.append('start_time', startTime);

        try {

            const response = await fetch('check_availability.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: formData
            });

            const data = await response.json();

            message.style.color = data.available ? '#8ed6a3' : '#e0a0a0';

            message.textContent = data.message;

        } catch (error) {

            message.style.color = '#e0a0a0';

            message.textContent =
                'Unable to check availability. Please try again.';

        } finally {

            availabilityButton.disabled = false;
            availabilityButton.textContent = 'Check Photographer Availability';

        }

    });

}
</script>

</body>
</html>
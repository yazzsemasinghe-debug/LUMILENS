
<?php
session_start();
require_once "../db.php";

// Only photographers can access this dashboard
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "PHOTOGRAPHER"
) {
    header("Location: ../login.php");
    exit();
}

$photographerId = (int)($_SESSION["photographer_id"] ?? 0);
$userId = (int)$_SESSION["user_id"];

if ($photographerId <= 0) {
    $stmt = $conn->prepare(
        "SELECT photographer_id
         FROM photographers
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$profile) {
        die("Photographer profile not found. Please contact the administrator.");
    }

    $photographerId = (int)$profile["photographer_id"];
    $_SESSION["photographer_id"] = $photographerId;
}

// Photographer information
$stmt = $conn->prepare(
    "SELECT u.full_name, u.email,
            p.specialization, p.location,
            p.experience_years, p.hourly_rate
     FROM photographers p
     JOIN users u ON p.user_id = u.user_id
     WHERE p.photographer_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $photographerId);
$stmt->execute();

$photographer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$photographer) {
    die("Photographer profile not found.");
}

// Booking statistics
$stats = [
    "total" => 0,
    "pending" => 0,
    "confirmed" => 0,
    "completed" => 0
];

$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(booking_status = 'PENDING') AS pending,
        SUM(booking_status = 'CONFIRMED') AS confirmed,
        SUM(booking_status = 'COMPLETED') AS completed
     FROM bookings
     WHERE photographer_id = ?"
);

$stmt->bind_param("i", $photographerId);
$stmt->execute();

$statsResult = $stmt->get_result()->fetch_assoc();

if ($statsResult) {
    $stats["total"] = (int)$statsResult["total"];
    $stats["pending"] = (int)$statsResult["pending"];
    $stats["confirmed"] = (int)$statsResult["confirmed"];
    $stats["completed"] = (int)$statsResult["completed"];
}

$stmt->close();

// Recent bookings
$stmt = $conn->prepare(
    "SELECT
        b.booking_id,
        b.booking_date,
        b.start_time,
        b.event_location,
        b.total_amount,
        b.booking_status,
        u.full_name AS customer_name,
        u.email AS customer_email,
        u.phone AS customer_phone,
        p.package_name
     FROM bookings b
     JOIN users u ON b.customer_id = u.user_id
     JOIN packages p ON b.package_id = p.package_id
     WHERE b.photographer_id = ?
     ORDER BY b.created_at DESC
     LIMIT 10"
);

$stmt->bind_param("i", $photographerId);
$stmt->execute();

$bookings = $stmt->get_result();

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Photographer Dashboard | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #0c0c14;
    color: #fff;
    font-family: 'Poppins', sans-serif;
}

.topbar {
    background: #121218;
    border-bottom: 1px solid rgba(214,183,123,.35);
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.logo {
    font-family: 'Playfair Display', serif;
    color: #d6b77b;
    font-size: 30px;
    letter-spacing: 4px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.topbar-right span {
    color: #c7bba2;
    font-size: 13px;
}

.logout {
    text-decoration: none;
    color: #d6b77b;
    border: 1px solid #d6b77b;
    padding: 9px 18px;
    border-radius: 5px;
    font-size: 13px;
    transition: .3s;
}

.logout:hover {
    background: #d6b77b;
    color: #111;
}

.container {
    width: 90%;
    max-width: 1400px;
    margin: 45px auto;
}

.welcome h1 {
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    margin-bottom: 10px;
}

.welcome h1 span {
    color: #d6b77b;
}

.welcome p {
    color: #aaa;
    font-size: 14px;
    margin-bottom: 35px;
}

.profile-box {
    background: #17171e;
    border: 1px solid rgba(214,183,123,.3);
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 30px;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 20px;
}

.profile-item small {
    display: block;
    color: #bda477;
    font-size: 11px;
    letter-spacing: 1px;
    margin-bottom: 7px;
}

.profile-item strong {
    color: #eee;
    font-size: 14px;
    font-weight: 500;
}

.section-title {
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    margin-bottom: 20px;
    color: #e5cf9e;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 40px;
}

.stat-card {
    background: #17171e;
    border: 1px solid rgba(214,183,123,.3);
    border-radius: 12px;
    padding: 25px;
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: #d6b77b;
}

.stat-card h3 {
    color: #d6b77b;
    font-size: 34px;
    margin-bottom: 8px;
}

.stat-card p {
    color: #aaa;
    font-size: 13px;
}

.table-wrapper {
    background: #17171e;
    border: 1px solid rgba(214,183,123,.3);
    border-radius: 12px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 18px 20px;
    text-align: left;
    border-bottom: 1px solid #303039;
    font-size: 13px;
}

th {
    color: #d6b77b;
    background: #202027;
    font-weight: 500;
    letter-spacing: .5px;
}

td {
    color: #ddd;
}

tr:last-child td {
    border-bottom: none;
}

.status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.pending {
    background: #4a3a1e;
    color: #f0ce82;
}

.confirmed {
    background: #173b52;
    color: #8ac9f0;
}

.completed {
    background: #17452f;
    color: #8be0a6;
}

.cancelled {
    background: #512727;
    color: #ff9999;
}

.empty {
    text-align: center;
    padding: 45px 20px;
    color: #aaa;
}

.footer {
    text-align: center;
    color: #777;
    padding: 30px 15px;
    font-size: 12px;
}

@media(max-width: 900px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    .topbar {
        flex-direction: column;
        align-items: flex-start;
    }

    .topbar-right {
        width: 100%;
        justify-content: space-between;
    }

    .container {
        margin: 30px auto;
    }

    .welcome h1 {
        font-size: 29px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .profile-box {
        flex-direction: column;
    }
}

</style>
</head>

<body>

<header class="topbar">

    <div class="logo">LUMILENS</div>

    <div class="topbar-right">

        <span>Photographer Portal</span>

        <a href="bookings.php" class="logout">
            My Bookings
        </a>

        <a href="profile.php" class="logout">
            My Profile
        </a>

        <a href="logout.php" class="logout">
            Logout
        </a>

    </div>

</header>

<main class="container">

    <section class="welcome">

        <h1>
            Welcome, <span><?= e($photographer["full_name"]) ?></span>
        </h1>

        <p>
            Manage your photography assignments and track your bookings.
        </p>

    </section>

    <section class="profile-box">

        <div class="profile-item">
            <small>SPECIALIZATION</small>
            <strong><?= e($photographer["specialization"]) ?></strong>
        </div>

        <div class="profile-item">
            <small>LOCATION</small>
            <strong><?= e($photographer["location"]) ?></strong>
        </div>

        <div class="profile-item">
            <small>EXPERIENCE</small>
            <strong><?= e($photographer["experience_years"]) ?> Years</strong>
        </div>

        <div class="profile-item">
            <small>HOURLY RATE</small>
            <strong>Rs. <?= number_format((float)$photographer["hourly_rate"], 2) ?></strong>
        </div>

    </section>

    <h2 class="section-title">Booking Overview</h2>

    <section class="stats">

        <div class="stat-card">
            <h3><?= $stats["total"] ?></h3>
            <p>Total Bookings</p>
        </div>

        <div class="stat-card">
            <h3><?= $stats["pending"] ?></h3>
            <p>Pending Bookings</p>
        </div>

        <div class="stat-card">
            <h3><?= $stats["confirmed"] ?></h3>
            <p>Confirmed Bookings</p>
        </div>

        <div class="stat-card">
            <h3><?= $stats["completed"] ?></h3>
            <p>Completed Bookings</p>
        </div>

    </section>

    <h2 class="section-title">Recent Bookings</h2>

    <section class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>BOOKING ID</th>
                    <th>CUSTOMER</th>
                    <th>PACKAGE</th>
                    <th>EVENT DATE</th>
                    <th>START TIME</th>
                    <th>LOCATION</th>
                    <th>AMOUNT</th>
                    <th>STATUS</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($bookings->num_rows > 0): ?>

                <?php while ($booking = $bookings->fetch_assoc()): ?>

                    <?php
                    $statusClass = strtolower($booking["booking_status"]);
                    ?>

                    <tr>

                        <td>#<?= (int)$booking["booking_id"] ?></td>

                        <td>
                            <strong><?= e($booking["customer_name"]) ?></strong>
                            <br>
                            <small><?= e($booking["customer_email"]) ?></small>
                        </td>

                        <td><?= e($booking["package_name"]) ?></td>

                        <td><?= e($booking["booking_date"]) ?></td>

                        <td>
                            <?= date("h:i A", strtotime($booking["start_time"])) ?>
                        </td>

                        <td><?= e($booking["event_location"]) ?></td>

                        <td>
                            Rs. <?= number_format((float)$booking["total_amount"], 2) ?>
                        </td>

                        <td>
                            <span class="status <?= e($statusClass) ?>">
                                <?= e($booking["booking_status"]) ?>
                            </span>
                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" class="empty">
                        No bookings have been assigned to you yet.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </section>

</main>

<footer class="footer">
    © <?= date("Y") ?> LUMILENS Photography Studio. All Rights Reserved.
</footer>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>

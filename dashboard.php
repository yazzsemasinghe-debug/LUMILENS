<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";

$adminName = htmlspecialchars(
    $_SESSION["admin_name"] ?? "Admin",
    ENT_QUOTES,
    "UTF-8"
);

// Admin unread notification count (admin_notifications is separate
// because admin accounts are stored in the admins table).
$adminId = (int)$_SESSION["admin_id"];
$adminUnreadCount = 0;
$adminNotificationStmt = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM admin_notifications
    WHERE admin_id = ? AND is_read = 0
");
if ($adminNotificationStmt) {
    $adminNotificationStmt->bind_param("i", $adminId);
    if ($adminNotificationStmt->execute()) {
        $adminNotificationRow = $adminNotificationStmt->get_result()->fetch_assoc();
        $adminUnreadCount = (int)($adminNotificationRow["unread_count"] ?? 0);
    }
    $adminNotificationStmt->close();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* ---------------- REPORTS & ANALYTICS DATA ---------------- */

// Booking summary
$bookingStats = [
    "total" => 0,
    "pending" => 0,
    "confirmed" => 0,
    "completed" => 0,
    "cancelled" => 0
];

$bookingSql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(booking_status = 'PENDING'), 0) AS pending,
        COALESCE(SUM(booking_status = 'CONFIRMED'), 0) AS confirmed,
        COALESCE(SUM(booking_status = 'COMPLETED'), 0) AS completed,
        COALESCE(SUM(booking_status = 'CANCELLED'), 0) AS cancelled
    FROM bookings
";
$bookingResult = $conn->query($bookingSql);
if ($bookingResult) {
    $bookingStats = $bookingResult->fetch_assoc();
}

// Payment summary
$paymentStats = [
    "total" => 0,
    "successful" => 0,
    "pending" => 0,
    "failed" => 0,
    "refunded" => 0,
    "revenue" => 0
];

$paymentSql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(payment_status = 'SUCCESS'), 0) AS successful,
        COALESCE(SUM(payment_status = 'PENDING'), 0) AS pending,
        COALESCE(SUM(payment_status = 'FAILED'), 0) AS failed,
        COALESCE(SUM(payment_status = 'REFUNDED'), 0) AS refunded,
        COALESCE(SUM(
            CASE WHEN payment_status = 'SUCCESS'
            THEN amount ELSE 0 END
        ), 0) AS revenue
    FROM payments
";
$paymentResult = $conn->query($paymentSql);
if ($paymentResult) {
    $paymentStats = $paymentResult->fetch_assoc();
}

// Registered customers
$totalCustomers = 0;
$customerResult = $conn->query(
    "SELECT COUNT(*) AS total FROM users WHERE role = 'CUSTOMER'"
);
if ($customerResult) {
    $totalCustomers = (int)$customerResult->fetch_assoc()["total"];
}

// Photographer profiles
$totalPhotographers = 0;
$photographerResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM photographers ph
    INNER JOIN users u ON ph.user_id = u.user_id
    WHERE u.role = 'PHOTOGRAPHER'
");
if ($photographerResult) {
    $totalPhotographers = (int)$photographerResult->fetch_assoc()["total"];
}

// Successful revenue for the last six months
$monthlyRows = [];
$monthlyResult = $conn->query("
    SELECT
        DATE_FORMAT(payment_date, '%Y-%m') AS month_key,
        DATE_FORMAT(payment_date, '%b %Y') AS month_label,
        COALESCE(SUM(amount), 0) AS revenue
    FROM payments
    WHERE payment_status = 'SUCCESS'
      AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
    GROUP BY DATE_FORMAT(payment_date, '%Y-%m'),
             DATE_FORMAT(payment_date, '%b %Y')
    ORDER BY month_key ASC
");
if ($monthlyResult) {
    while ($row = $monthlyResult->fetch_assoc()) {
        $monthlyRows[] = $row;
    }
}

$maxRevenue = 0;
foreach ($monthlyRows as $row) {
    $maxRevenue = max($maxRevenue, (float)$row["revenue"]);
}

// Most popular packages
$popularRows = [];
$popularResult = $conn->query("
    SELECT p.package_name, COUNT(b.booking_id) AS booking_count
    FROM bookings b
    INNER JOIN packages p ON b.package_id = p.package_id
    GROUP BY p.package_id, p.package_name
    ORDER BY booking_count DESC, p.package_name ASC
    LIMIT 5
");
if ($popularResult) {
    while ($row = $popularResult->fetch_assoc()) {
        $popularRows[] = $row;
    }
}

$maxPackageBookings = 0;
foreach ($popularRows as $row) {
    $maxPackageBookings = max($maxPackageBookings, (int)$row["booking_count"]);
}

// Latest bookings
$recentBookings = $conn->query("
    SELECT
        b.booking_id,
        b.booking_date,
        b.booking_status,
        b.total_amount,
        customer.full_name AS customer_name,
        p.package_name
    FROM bookings b
    INNER JOIN users customer ON b.customer_id = customer.user_id
    INNER JOIN packages p ON b.package_id = p.package_id
    ORDER BY b.created_at DESC
    LIMIT 6
");

function bookingStatusClass($status) {
    switch ($status) {
        case "CONFIRMED": return "confirmed";
        case "COMPLETED": return "completed";
        case "CANCELLED": return "cancelled";
        default: return "pending";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | Admin Dashboard</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    background:
        linear-gradient(rgba(10,10,10,.78), rgba(10,10,10,.88)),
        url("../assets/images/admin-background.png");

    background-size: cover;
    background-position: center;
    background-attachment: fixed;
    background-repeat: no-repeat;

    color: #fff;
    font-family: 'Poppins', sans-serif;
    min-height: 100vh;
}

header {
    padding: 25px 7%;
    background: rgba(27,27,27,.92);
    border-bottom: 1px solid #b89b62;

    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d2b477;
    letter-spacing: 4px;
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    font-weight: 700;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 25px;
}

.admin-label {
    color: #ccc;
    font-size: 14px;
    letter-spacing: 2px;
}

.logout-btn {
    text-decoration: none;
    background: #c5a66a;
    color: #111;
    padding: 11px 22px;
    border-radius: 5px;
    font-weight: 600;
    font-size: 13px;
    transition: .3s;
}

.logout-btn:hover {
    background: #e0c48b;
}

main {
    padding: 65px 7%;
}

h1 {
    font-family: 'Playfair Display', serif;
    font-size: 42px;
    font-weight: 600;
    margin-bottom: 12px;
}

.welcome-text {
    color: #ccc;
    font-size: 16px;
}

/* Dashboard Cards */

.cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
    margin-top: 45px;
}

.card {
    display: block;
    text-decoration: none;
    color: inherit;

    background: rgba(27,27,27,.90);
    border: 1px solid rgba(210,180,119,.55);
    border-radius: 12px;

    padding: 35px;
    min-height: 180px;

    transition: .3s ease;
}

.card:hover {
    transform: translateY(-7px);
    border-color: #d2b477;
    background: rgba(35,32,27,.96);
}

.card h2 {
    color: #d2b477;
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 600;
    margin-bottom: 15px;
}

.card p {
    color: #ccc;
    line-height: 1.8;
    font-size: 14px;
}

.card:focus-visible {
    outline: 2px solid #d2b477;
    outline-offset: 4px;
}

/* Reports & Analytics - stays on this dashboard page */

.reports-section {
    margin-top: 65px;
    scroll-margin-top: 25px;
}

.section-heading {
    font-family: 'Playfair Display', serif;
    color: #d2b477;
    font-size: 34px;
    margin-bottom: 8px;
}

.section-description {
    color: #bbb;
    margin-bottom: 25px;
    font-size: 14px;
}

.analytics-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.analytics-card,
.analytics-panel {
    background: rgba(27,27,27,.94);
    border: 1px solid rgba(210,180,119,.45);
    border-radius: 12px;
    padding: 22px;
}

.analytics-label {
    color: #bbb;
    font-size: 13px;
}

.analytics-value {
    color: #e0c48b;
    font-size: 27px;
    font-weight: 600;
    margin: 8px 0 4px;
    overflow-wrap: anywhere;
}

.analytics-note {
    color: #888;
    font-size: 11px;
}

.analytics-panels {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 20px;
    margin-bottom: 22px;
}

.analytics-panel h3 {
    color: #d2b477;
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    margin-bottom: 20px;
}

.status-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

.status-box {
    background: rgba(255,255,255,.045);
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 8px;
    padding: 15px 12px;
    min-width: 0;
}

.status-box strong {
    display: block;
    color: #e0c48b;
    font-size: 23px;
    margin-bottom: 4px;
}

.status-box span {
    color: #aaa;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.chart-list {
    display: flex;
    flex-direction: column;
    gap: 17px;
}

.chart-row {
    display: grid;
    grid-template-columns: 90px minmax(60px, 1fr) 115px;
    align-items: center;
    gap: 12px;
    color: #ccc;
    font-size: 12px;
}

.chart-track {
    height: 12px;
    background: #35353a;
    border-radius: 20px;
    overflow: hidden;
}

.chart-fill {
    height: 100%;
    background: linear-gradient(90deg, #947544, #e0c48b);
    border-radius: 20px;
}

.chart-value {
    color: #e0c48b;
    text-align: right;
    font-weight: 600;
    white-space: nowrap;
}

.analytics-table-wrap {
    overflow-x: auto;
}

.analytics-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

.analytics-table th,
.analytics-table td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #3b3b40;
    font-size: 12px;
}

.analytics-table th {
    color: #d2b477;
    white-space: nowrap;
}

.analytics-table td {
    color: #ddd;
}

.table-status {
    font-size: 11px;
    font-weight: 600;
}

.pending { color: #f3d58b; }
.confirmed { color: #8be0a6; }
.completed { color: #a5d7ff; }
.cancelled { color: #ffaaaa; }

.no-data {
    color: #999;
    font-size: 13px;
    padding: 10px 0;
}

/* Responsive */

@media (max-width: 1100px) {
    .analytics-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .analytics-panels {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 1000px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {

    header {
        padding: 20px;
        flex-wrap: wrap;
        gap: 15px;
    }

    main {
        padding: 40px 20px;
    }

    h1 {
        font-size: 30px;
    }

    .cards {
        grid-template-columns: 1fr;
    }

    .header-right {
        gap: 12px;
    }

    .analytics-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .analytics-card,
    .analytics-panel {
        padding: 15px;
    }

    .analytics-value {
        font-size: 21px;
    }

    .status-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .section-heading {
        font-size: 28px;
    }

    .chart-row {
        grid-template-columns: 72px minmax(45px, 1fr) 90px;
        gap: 8px;
        font-size: 10px;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">LUMILENS</div>

    <div class="header-right">

        <div class="admin-label">
            ADMIN PANEL
        </div>

        <a href="logout.php" class="logout-btn">
            LOGOUT
        </a>

    </div>

</header>

<main>

    <h1>
        Welcome, <?= $adminName ?>!
    </h1>

    <p class="welcome-text">
        Manage your photography business from one place.
    </p>

    <div class="cards">

        <!-- Bookings -->
        <a href="bookings.php" class="card">
            <h2>Bookings</h2>
            <p>Manage customer photography bookings.</p>
        </a>

        <!-- Customers -->
        <a href="customers.php" class="card">
            <h2>Customers</h2>
            <p>View and manage registered customers.</p>
        </a>

        <!-- Packages -->
        <a href="packages.php" class="card">
            <h2>Packages</h2>
            <p>Manage photography packages.</p>
        </a>

        <!-- Messages -->
        <a href="messages.php" class="card">
            <h2>Messages</h2>
            <p>View customer contact messages.</p>
        </a>

        <!-- Photographers -->
        <a href="photographers.php" class="card">
            <h2>Photographers</h2>
            <p>Add, edit and manage photography team members.</p>
        </a>

        <!-- Reviews -->
        <a href="reviews.php" class="card">
            <h2>Reviews</h2>
            <p>View, manage and delete customer reviews and ratings.</p>
        </a>

        <!-- Payments -->
        <a href="payments.php" class="card">
            <h2>Payments</h2>
            <p>View, verify and manage customer payment transactions.</p>
        </a>

        <!-- Admin Notifications -->
        <a href="notifications.php" class="card">
            <h2>Notifications<?php if ($adminUnreadCount > 0): ?>
                <span style="display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:24px;padding:0 7px;margin-left:8px;border-radius:20px;background:#b83b32;color:#fff;font:600 12px Poppins,sans-serif;">
                    <?= $adminUnreadCount > 99 ? '99+' : $adminUnreadCount ?>
                </span>
            <?php endif; ?>
            </h2>
            <p>View booking, payment and system notifications.</p>
        </a>

        <!-- Reports - jump to section on this same page -->
        <a href="#reports" class="card">
            <h2>Reports &amp; Analytics</h2>
            <p>View booking statistics, payment revenue and business performance on this dashboard.</p>
        </a>

    </div>

    <!-- REPORTS & ANALYTICS: SAME ADMIN DASHBOARD PAGE -->
    <section class="reports-section" id="reports">

        <h2 class="section-heading">Reports &amp; Analytics</h2>

        <p class="section-description">
            A live overview of your LUMILENS photography business.
        </p>

        <div class="analytics-grid">

            <div class="analytics-card">
                <div class="analytics-label">Total Bookings</div>
                <div class="analytics-value">
                    <?= number_format((int)$bookingStats["total"]) ?>
                </div>
                <div class="analytics-note">All booking records</div>
            </div>

            <div class="analytics-card">
                <div class="analytics-label">Successful Revenue</div>
                <div class="analytics-value">
                    Rs. <?= number_format((float)$paymentStats["revenue"], 2) ?>
                </div>
                <div class="analytics-note">Successful payments only</div>
            </div>

            <div class="analytics-card">
                <div class="analytics-label">Total Customers</div>
                <div class="analytics-value">
                    <?= number_format($totalCustomers) ?>
                </div>
                <div class="analytics-note">Registered customer accounts</div>
            </div>

            <div class="analytics-card">
                <div class="analytics-label">Photographers</div>
                <div class="analytics-value">
                    <?= number_format($totalPhotographers) ?>
                </div>
                <div class="analytics-note">Registered photographer profiles</div>
            </div>

        </div>

        <div class="analytics-panels">

            <div class="analytics-panel">
                <h3>Monthly Revenue – Last 6 Months</h3>

                <?php if (!empty($monthlyRows)): ?>

                    <div class="chart-list">

                        <?php foreach ($monthlyRows as $month): ?>

                            <?php
                            $barWidth = $maxRevenue > 0
                                ? ((float)$month["revenue"] / $maxRevenue) * 100
                                : 0;
                            ?>

                            <div class="chart-row">

                                <span><?= e($month["month_label"]) ?></span>

                                <div class="chart-track">
                                    <div
                                        class="chart-fill"
                                        style="width: <?= $barWidth ?>%;"
                                    ></div>
                                </div>

                                <span class="chart-value">
                                    Rs. <?= number_format((float)$month["revenue"], 0) ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <p class="no-data">
                        No successful payment revenue recorded during the last six months.
                    </p>

                <?php endif; ?>

            </div>

            <div class="analytics-panel">

                <h3>Booking Status Overview</h3>

                <div class="status-grid">

                    <div class="status-box">
                        <strong><?= (int)$bookingStats["pending"] ?></strong>
                        <span>Pending</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$bookingStats["confirmed"] ?></strong>
                        <span>Confirmed</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$bookingStats["completed"] ?></strong>
                        <span>Completed</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$bookingStats["cancelled"] ?></strong>
                        <span>Cancelled</span>
                    </div>

                </div>

                <h3 style="margin-top: 25px;">Payment Status Overview</h3>

                <div class="status-grid">

                    <div class="status-box">
                        <strong><?= (int)$paymentStats["successful"] ?></strong>
                        <span>Successful</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$paymentStats["pending"] ?></strong>
                        <span>Pending</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$paymentStats["failed"] ?></strong>
                        <span>Failed</span>
                    </div>

                    <div class="status-box">
                        <strong><?= (int)$paymentStats["refunded"] ?></strong>
                        <span>Refunded</span>
                    </div>

                </div>

            </div>

        </div>

        <div class="analytics-panel" style="margin-bottom: 22px;">

            <h3>Most Popular Photography Packages</h3>

            <?php if (!empty($popularRows)): ?>

                <div class="chart-list">

                    <?php foreach ($popularRows as $package): ?>

                        <?php
                        $packageWidth = $maxPackageBookings > 0
                            ? ((int)$package["booking_count"] / $maxPackageBookings) * 100
                            : 0;
                        ?>

                        <div class="chart-row">

                            <span><?= e($package["package_name"]) ?></span>

                            <div class="chart-track">
                                <div
                                    class="chart-fill"
                                    style="width: <?= $packageWidth ?>%;"
                                ></div>
                            </div>

                            <span class="chart-value">
                                <?= number_format((int)$package["booking_count"]) ?> bookings
                            </span>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="no-data">No package booking data available yet.</p>

            <?php endif; ?>

        </div>

        <div class="analytics-panel">

            <h3>Recent Bookings</h3>

            <div class="analytics-table-wrap">

                <table class="analytics-table">

                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Package</th>
                            <th>Booking Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($recentBookings && $recentBookings->num_rows > 0): ?>

                            <?php while ($booking = $recentBookings->fetch_assoc()): ?>

                                <tr>

                                    <td>#<?= (int)$booking["booking_id"] ?></td>

                                    <td><?= e($booking["customer_name"]) ?></td>

                                    <td><?= e($booking["package_name"]) ?></td>

                                    <td><?= e($booking["booking_date"]) ?></td>

                                    <td>
                                        Rs. <?= number_format((float)$booking["total_amount"], 2) ?>
                                    </td>

                                    <td>
                                        <span class="table-status <?= bookingStatusClass($booking["booking_status"]) ?>">
                                            <?= e($booking["booking_status"]) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="no-data">
                                    No bookings available yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </section>

</main>

</body>

</html>

<?php
if ($conn) {
    $conn->close();
}
?>


<?php
session_start();
require_once "../db.php";

// Photographer authentication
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
        "SELECT photographer_id FROM photographers
         WHERE user_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$profile) {
        die("Photographer profile not found.");
    }

    $photographerId = (int)$profile["photographer_id"];
    $_SESSION["photographer_id"] = $photographerId;
}

// CSRF protection
if (empty($_SESSION["photographer_csrf"])) {
    $_SESSION["photographer_csrf"] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Update booking status
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $bookingId = filter_input(
        INPUT_POST,
        "booking_id",
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST["booking_status"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !$bookingId ||
        !hash_equals($_SESSION["photographer_csrf"], $csrfToken)
    ) {
        $message = "Invalid request. Please try again.";
        $messageType = "error";

    } else {

        // Only allow these two transitions
        $allowed = [
            "CONFIRMED" => "PENDING",
            "COMPLETED" => "CONFIRMED"
        ];

        if (!isset($allowed[$newStatus])) {

            $message = "Invalid booking status.";
            $messageType = "error";

        } else {

            $oldStatus = $allowed[$newStatus];

            $stmt = $conn->prepare(
                "UPDATE bookings
                 SET booking_status = ?
                 WHERE booking_id = ?
                   AND photographer_id = ?
                   AND booking_status = ?"
            );

            $stmt->bind_param(
                "siis",
                $newStatus,
                $bookingId,
                $photographerId,
                $oldStatus
            );

            $stmt->execute();

            if ($stmt->affected_rows === 1) {
                $message = "Booking status updated successfully!";
                $messageType = "success";
            } else {
                $message = "Booking could not be updated. It may have already changed.";
                $messageType = "error";
            }

            $stmt->close();
        }
    }
}

// Get photographer bookings
$stmt = $conn->prepare(
    "SELECT
        b.booking_id,
        b.booking_date,
        b.start_time,
        b.event_location,
        b.special_requests,
        b.total_amount,
        b.booking_status,
        b.created_at,
        u.full_name AS customer_name,
        u.email AS customer_email,
        u.phone AS customer_phone,
        p.package_name,
        p.duration_hours
     FROM bookings b
     JOIN users u ON b.customer_id = u.user_id
     JOIN packages p ON b.package_id = p.package_id
     WHERE b.photographer_id = ?
     ORDER BY b.created_at DESC"
);

$stmt->bind_param("i", $photographerId);
$stmt->execute();
$bookings = $stmt->get_result();

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Bookings | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #0c0c14;
    color: white;
    font-family: 'Poppins', sans-serif;
}

.navbar {
    background: #15151b;
    border-bottom: 1px solid rgba(214,183,123,.3);
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    color: #d6b77b;
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    letter-spacing: 4px;
}

.nav-links {
    display: flex;
    gap: 20px;
    align-items: center;
}

.nav-links a {
    color: #ccc;
    text-decoration: none;
    font-size: 13px;
    transition: .3s;
}

.nav-links a:hover,
.nav-links a.active {
    color: #d6b77b;
}

.container {
    width: 90%;
    max-width: 1350px;
    margin: 45px auto;
}

.heading {
    margin-bottom: 30px;
}

.heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: 37px;
    color: #e5cf9e;
    margin-bottom: 8px;
}

.heading p {
    color: #aaa;
    font-size: 13px;
}

.notice {
    padding: 14px 18px;
    border-radius: 7px;
    margin-bottom: 22px;
    font-size: 13px;
}

.success {
    background: rgba(40,150,80,.15);
    border: 1px solid #398b58;
    color: #8be0a6;
}

.error {
    background: rgba(180,40,40,.15);
    border: 1px solid #a94442;
    color: #ff8585;
}

.booking-card {
    background: #17171e;
    border: 1px solid rgba(214,183,123,.3);
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 22px;
    transition: .3s;
}

.booking-card:hover {
    border-color: #d6b77b;
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    padding-bottom: 18px;
    border-bottom: 1px solid #33333c;
}

.booking-id {
    color: #d6b77b;
    font-weight: 600;
    font-size: 17px;
}

.status {
    padding: 7px 13px;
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

.details-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
    padding: 24px 0;
}

.detail small {
    display: block;
    color: #bda477;
    font-size: 10px;
    letter-spacing: 1px;
    margin-bottom: 7px;
}

.detail strong {
    color: #eee;
    font-size: 13px;
    font-weight: 500;
    overflow-wrap: anywhere;
}

.requests {
    background: #101018;
    border-radius: 7px;
    padding: 15px;
    margin-bottom: 20px;
}

.requests small {
    color: #d6b77b;
    display: block;
    margin-bottom: 7px;
    font-size: 11px;
}

.requests p {
    color: #ccc;
    font-size: 13px;
}

.actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.action-btn {
    border: none;
    padding: 11px 19px;
    border-radius: 5px;
    font-weight: 600;
    font-size: 12px;
    cursor: pointer;
    transition: .3s;
}

.confirm-btn {
    background: #d6b77b;
    color: #111;
}

.complete-btn {
    background: #285b40;
    color: white;
}

.action-btn:hover {
    opacity: .8;
    transform: translateY(-2px);
}

.empty {
    text-align: center;
    background: #17171e;
    border: 1px solid rgba(214,183,123,.3);
    border-radius: 12px;
    padding: 55px 20px;
    color: #aaa;
}

.empty h3 {
    color: #d6b77b;
    margin-bottom: 10px;
}

.footer {
    text-align: center;
    color: #777;
    padding: 30px;
    font-size: 12px;
}

@media(max-width: 750px) {
    .details-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .heading h1 {
        font-size: 29px;
    }
}

@media(max-width: 480px) {
    .details-grid {
        grid-template-columns: 1fr;
    }

    .navbar {
        flex-direction: column;
        align-items: flex-start;
    }
}

</style>
</head>

<body>

<header class="navbar">

    <div class="logo">LUMILENS</div>

    <nav class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="bookings.php" class="active">My Bookings</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">
        <h1>My Bookings</h1>
        <p>View and manage your assigned photography bookings.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice <?= e($messageType) ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($bookings->num_rows > 0): ?>

        <?php while ($booking = $bookings->fetch_assoc()): ?>

            <?php
            $statusClass = strtolower($booking["booking_status"]);
            ?>

            <article class="booking-card">

                <div class="card-top">

                    <div class="booking-id">
                        Booking #<?= (int)$booking["booking_id"] ?>
                    </div>

                    <span class="status <?= e($statusClass) ?>">
                        <?= e($booking["booking_status"]) ?>
                    </span>

                </div>

                <div class="details-grid">

                    <div class="detail">
                        <small>CUSTOMER NAME</small>
                        <strong><?= e($booking["customer_name"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>CUSTOMER EMAIL</small>
                        <strong><?= e($booking["customer_email"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>PHONE NUMBER</small>
                        <strong><?= e($booking["customer_phone"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>PACKAGE</small>
                        <strong><?= e($booking["package_name"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>EVENT DATE</small>
                        <strong><?= e($booking["booking_date"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>START TIME</small>
                        <strong>
                            <?= date("h:i A", strtotime($booking["start_time"])) ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <small>DURATION</small>
                        <strong><?= (int)$booking["duration_hours"] ?> Hours</strong>
                    </div>

                    <div class="detail">
                        <small>EVENT LOCATION</small>
                        <strong><?= e($booking["event_location"]) ?></strong>
                    </div>

                    <div class="detail">
                        <small>TOTAL AMOUNT</small>
                        <strong>
                            Rs. <?= number_format((float)$booking["total_amount"], 2) ?>
                        </strong>
                    </div>

                </div>

                <?php if (!empty($booking["special_requests"])): ?>
                    <div class="requests">
                        <small>CUSTOMER SPECIAL REQUESTS</small>
                        <p><?= nl2br(e($booking["special_requests"])) ?></p>
                    </div>
                <?php endif; ?>

                <div class="actions">

                    <?php if ($booking["booking_status"] === "PENDING"): ?>

                        <form method="POST">
                            <input type="hidden" name="booking_id"
                                   value="<?= (int)$booking["booking_id"] ?>">

                            <input type="hidden" name="booking_status"
                                   value="CONFIRMED">

                            <input type="hidden" name="csrf_token"
                                   value="<?= e($_SESSION["photographer_csrf"]) ?>">

                            <button type="submit" class="action-btn confirm-btn">
                                Confirm Booking
                            </button>
                        </form>

                    <?php elseif ($booking["booking_status"] === "CONFIRMED"): ?>

                        <form method="POST">
                            <input type="hidden" name="booking_id"
                                   value="<?= (int)$booking["booking_id"] ?>">

                            <input type="hidden" name="booking_status"
                                   value="COMPLETED">

                            <input type="hidden" name="csrf_token"
                                   value="<?= e($_SESSION["photographer_csrf"]) ?>">

                            <button type="submit" class="action-btn complete-btn">
                                Mark as Completed
                            </button>
                        </form>

                    <?php else: ?>

                        <span style="color:#999;font-size:12px;">
                            No further actions available.
                        </span>

                    <?php endif; ?>

                </div>

            </article>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Bookings Yet</h3>
            <p>You don't have any assigned bookings at the moment.</p>
        </div>

    <?php endif; ?>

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


<?php
session_start();
require_once "db.php";

// Customer login check
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "CUSTOMER"
) {
    header("Location: login.php");
    exit();
}

$customerId = (int) $_SESSION["user_id"];

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Get customer's bookings, photographer, review and payment details
$sql = "SELECT
            b.booking_id,
            b.booking_date,
            b.start_time,
            b.event_location,
            b.total_amount,
            b.booking_status,
            p.package_name,
            p.duration_hours,
            photographer_user.full_name AS photographer_name,

            (
                SELECT MAX(r.review_id)
                FROM reviews r
                WHERE r.booking_id = b.booking_id
                  AND r.customer_id = b.customer_id
            ) AS review_id,

            (
                SELECT pay.payment_id
                FROM payments pay
                WHERE pay.booking_id = b.booking_id
                  AND pay.customer_id = b.customer_id
                ORDER BY pay.payment_date DESC, pay.payment_id DESC
                LIMIT 1
            ) AS payment_id,

            (
                SELECT pay.payment_status
                FROM payments pay
                WHERE pay.booking_id = b.booking_id
                  AND pay.customer_id = b.customer_id
                ORDER BY pay.payment_date DESC, pay.payment_id DESC
                LIMIT 1
            ) AS payment_status,

            (
                SELECT pay.payment_method
                FROM payments pay
                WHERE pay.booking_id = b.booking_id
                  AND pay.customer_id = b.customer_id
                ORDER BY pay.payment_date DESC, pay.payment_id DESC
                LIMIT 1
            ) AS payment_method

        FROM bookings b

        INNER JOIN packages p
            ON b.package_id = p.package_id

        LEFT JOIN photographers ph
            ON b.photographer_id = ph.photographer_id

        LEFT JOIN users photographer_user
            ON ph.user_id = photographer_user.user_id

        WHERE b.customer_id = ?

        ORDER BY b.created_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database query error: " . htmlspecialchars($conn->error));
}

$stmt->bind_param("i", $customerId);
$stmt->execute();

$result = $stmt->get_result();
$totalBookings = $result->num_rows;


// Booking status styling
function statusClass($status) {
    switch ($status) {
        case "CONFIRMED":
            return "confirmed";

        case "COMPLETED":
            return "completed";

        case "CANCELLED":
            return "cancelled";

        default:
            return "pending";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Bookings | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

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
    min-height: 100vh;
}

header {
    background: #101014;
    padding: 20px 5%;
    border-bottom: 1px solid #665638;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d6b77b;
    font-family: Georgia, serif;
    font-size: 27px;
    letter-spacing: 4px;
    font-weight: bold;
}

header a {
    color: #d6b77b;
    text-decoration: none;
}

/* Header Navigation */

.header-actions {
    display: flex;
    align-items: center;
    gap: 25px;
}

.header-actions a {
    color: #d6b77b;
    text-decoration: none;
    font-size: 14px;
    transition: 0.3s;
}

.header-actions a:hover {
    color: #f0d69f;
}

.history-link {
    background: #d6b77b;
    color: #111 !important;
    padding: 11px 19px;
    border-radius: 6px;
    font-weight: 600;
}

.history-link:hover {
    background: #f0d69f;
    transform: translateY(-2px);
}

.container {
    width: 90%;
    max-width: 1250px;
    margin: 55px auto;
}

h1 {
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

/* Notifications */

.cancel-success,
.review-success {
    background: #173e2a;
    color: #8be0a6;
    border: 1px solid #38734d;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 25px;
}

.cancel-error,
.review-error {
    background: #512626;
    color: #ffaaaa;
    border: 1px solid #a34c4c;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 25px;
}

/* Booking summary */

.summary {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 22px;
    width: 230px;
    margin-bottom: 30px;
}

.summary h2 {
    color: #d6b77b;
    font-size: 32px;
}

.summary p {
    color: #aaa;
}

/* Booking card */

.booking-card {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 22px;
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}

.card-top h2 {
    color: #d6b77b;
    font-size: 22px;
}

/* Status badges */

.status {
    display: inline-block;
    padding: 7px 15px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.pending {
    background: #51421e;
    color: #f3d58b;
}

.confirmed {
    background: #173e2a;
    color: #8be0a6;
}

.completed {
    background: #203c52;
    color: #a5d7ff;
}

.cancelled {
    background: #512626;
    color: #ffaaaa;
}

.refunded {
    background: #45315c;
    color: #d8baff;
}

/* Booking details */

.details {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.detail label {
    display: block;
    color: #c7aa73;
    font-size: 12px;
    letter-spacing: 1px;
    margin-bottom: 7px;
}

.detail p {
    color: #eee;
    overflow-wrap: anywhere;
}

.photographer {
    color: #d6b77b !important;
    font-weight: 600;
}

.amount {
    color: #d6b77b !important;
    font-weight: 600;
}

/* Action buttons */

.cancel-btn,
.review-btn,
.payment-btn {
    display: inline-block;
    padding: 11px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
    margin-top: 22px;
    transition: 0.3s;
    text-decoration: none;
}

.cancel-btn {
    background: #512626;
    color: #ffaaaa;
    border: 1px solid #a34c4c;
}

.cancel-btn:hover {
    background: #743333;
    transform: translateY(-2px);
}

.review-btn {
    background: #d6b77b;
    color: #111;
    border: 1px solid #d6b77b;
}

.review-btn:hover {
    background: #f0d69f;
    transform: translateY(-2px);
}

/* Payment buttons */

.payment-btn {
    background: #d6b77b;
    color: #111;
    border: 1px solid #d6b77b;
}

.payment-btn:hover {
    background: #f0d69f;
    transform: translateY(-2px);
}

.receipt-btn {
    background: #203c52;
    color: #a5d7ff;
    border: 1px solid #527b9a;
}

.receipt-btn:hover {
    background: #315a75;
    transform: translateY(-2px);
}

.payment-info {
    margin-top: 22px;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.payment-info .status {
    margin: 0;
}

.reviewed-label {
    display: inline-block;
    margin-top: 22px;
    padding: 10px 17px;
    border-radius: 6px;
    background: #173e2a;
    color: #8be0a6;
    font-size: 13px;
    font-weight: 600;
}

/* Empty bookings */

.empty {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    text-align: center;
    padding: 55px 20px;
}

.empty h2 {
    color: #d6b77b;
    margin-bottom: 12px;
}

.empty p {
    color: #aaa;
    margin-bottom: 25px;
}

.gold-btn {
    display: inline-block;
    background: #d6b77b;
    color: #111;
    padding: 12px 25px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 600;
}

/* Responsive */

@media(max-width: 700px) {

    .details {
        grid-template-columns: 1fr 1fr;
    }

    h1 {
        font-size: 29px;
    }

}

@media(max-width: 600px) {

    header {
        padding: 18px 4%;
        flex-wrap: wrap;
        gap: 15px;
    }

    .logo {
        font-size: 21px;
    }

    .header-actions {
        gap: 12px;
        flex-wrap: wrap;
    }

    .header-actions a {
        font-size: 12px;
    }

}

@media(max-width: 450px) {

    .details {
        grid-template-columns: 1fr;
    }

    .container {
        width: 92%;
    }

}

</style>

</head>

<body>

<header>

    <div class="logo">LUMILENS</div>

    <div class="header-actions">

        <a href="payment_history.php" class="history-link">
            💳 Payment History
        </a>

        <a href="index.php">
            ← Back to Home
        </a>

    </div>

</header>

<div class="container">

    <h1>My Bookings</h1>

    <p class="subtitle">
        Welcome,
        <?php echo htmlspecialchars($_SESSION["full_name"] ?? "Customer", ENT_QUOTES, "UTF-8"); ?>.
        View and track your photography bookings.
    </p>

    <!-- Cancellation notifications -->

    <?php if (($_GET["cancel"] ?? "") === "success"): ?>

        <div class="cancel-success">
            Your booking has been successfully cancelled.
        </div>

    <?php elseif (($_GET["cancel"] ?? "") === "error"): ?>

        <div class="cancel-error">
            Unable to cancel booking. It may already be confirmed,
            completed, cancelled, or invalid.
        </div>

    <?php endif; ?>


    <!-- Review notifications -->

    <?php if (($_GET["review"] ?? "") === "success"): ?>

        <div class="review-success">
            Thank you! Your review has been submitted successfully.
        </div>

    <?php elseif (($_GET["review"] ?? "") === "error"): ?>

        <div class="review-error">
            Unable to submit your review. Please try again.
        </div>

    <?php endif; ?>


    <!-- Payment notifications -->

    <?php if (($_GET["payment"] ?? "") === "success"): ?>

        <div class="review-success">
            Your payment request has been submitted successfully.
        </div>

    <?php elseif (($_GET["payment"] ?? "") === "error"): ?>

        <div class="cancel-error">
            Unable to process your payment request. Please try again.
        </div>

    <?php endif; ?>


    <!-- Booking summary -->

    <div class="summary">

        <h2><?php echo $totalBookings; ?></h2>

        <p>Total My Bookings</p>

    </div>


    <?php if ($totalBookings > 0): ?>

        <?php while ($booking = $result->fetch_assoc()): ?>

            <div class="booking-card">

                <div class="card-top">

                    <h2>
                        Booking #<?php echo (int)$booking["booking_id"]; ?>
                        – <?php echo htmlspecialchars($booking["package_name"], ENT_QUOTES, "UTF-8"); ?>
                    </h2>

                    <span class="status <?php echo statusClass($booking["booking_status"]); ?>">

                        <?php echo htmlspecialchars($booking["booking_status"], ENT_QUOTES, "UTF-8"); ?>

                    </span>

                </div>


                <!-- Booking details -->

                <div class="details">

                    <div class="detail">
                        <label>PHOTOGRAPHER</label>

                        <p class="photographer">
                            <?php
                            echo !empty($booking["photographer_name"])
                                ? htmlspecialchars($booking["photographer_name"], ENT_QUOTES, "UTF-8")
                                : "Not Assigned";
                            ?>
                        </p>
                    </div>


                    <div class="detail">
                        <label>EVENT DATE</label>

                        <p>
                            <?php echo htmlspecialchars($booking["booking_date"], ENT_QUOTES, "UTF-8"); ?>
                        </p>
                    </div>


                    <div class="detail">
                        <label>START TIME</label>

                        <p>
                            <?php echo date("h:i A", strtotime($booking["start_time"])); ?>
                        </p>
                    </div>


                    <div class="detail">
                        <label>EVENT LOCATION</label>

                        <p>
                            <?php echo htmlspecialchars($booking["event_location"] ?? "N/A", ENT_QUOTES, "UTF-8"); ?>
                        </p>
                    </div>


                    <div class="detail">
                        <label>PACKAGE DURATION</label>

                        <p>
                            <?php echo (int)$booking["duration_hours"]; ?> Hours
                        </p>
                    </div>


                    <div class="detail">
                        <label>TOTAL AMOUNT</label>

                        <p class="amount">
                            Rs. <?php echo number_format((float)$booking["total_amount"], 2); ?>
                        </p>
                    </div>

                </div>


                <!-- Cancel only PENDING bookings -->

                <?php if ($booking["booking_status"] === "PENDING"): ?>

                    <form
                        method="POST"
                        action="cancel_booking.php"
                        onsubmit="return confirm('Are you sure you want to cancel this booking?');"
                    >

                        <input
                            type="hidden"
                            name="booking_id"
                            value="<?php echo (int)$booking["booking_id"]; ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>"
                        >

                        <button type="submit" class="cancel-btn">
                            Cancel Booking
                        </button>

                    </form>

                <?php endif; ?>


                <!-- Review only COMPLETED bookings -->

                <?php if ($booking["booking_status"] === "COMPLETED"): ?>

                    <?php if (!empty($booking["review_id"])): ?>

                        <span class="reviewed-label">
                            ✓ Reviewed
                        </span>

                    <?php elseif (!empty($booking["photographer_name"])): ?>

                        <a
                            href="write_review.php?booking_id=<?php echo (int)$booking["booking_id"]; ?>"
                            class="review-btn"
                        >
                            ★ Write a Review
                        </a>

                    <?php endif; ?>

                <?php endif; ?>


                <!-- Payment Management and Receipt -->
                <!-- Payment details now display for CONFIRMED and COMPLETED bookings -->

                <?php if (in_array($booking["booking_status"], ["CONFIRMED", "COMPLETED"], true)): ?>

                    <div class="payment-info">

                        <?php if ($booking["payment_status"] === "SUCCESS" && !empty($booking["payment_id"])): ?>

                            <span class="status completed">
                                ✓ Payment Successful
                            </span>

                            <a
                                href="payment_receipt.php?payment_id=<?php echo (int)$booking["payment_id"]; ?>"
                                class="payment-btn receipt-btn"
                            >
                                📄 Download Receipt
                            </a>

                        <?php elseif ($booking["payment_status"] === "PENDING"): ?>

                            <span class="status pending">
                                Payment Verification Pending
                            </span>

                        <?php elseif ($booking["payment_status"] === "REFUNDED"): ?>

                            <span class="status refunded">
                                Payment Refunded
                            </span>

                        <?php elseif ($booking["payment_status"] === "FAILED"): ?>

                            <span class="status cancelled">
                                Payment Failed
                            </span>

                            <a
                                href="make_payment.php?booking_id=<?php echo (int)$booking["booking_id"]; ?>"
                                class="payment-btn"
                            >
                                💳 Try Payment Again
                            </a>

                        <?php else: ?>

                            <a
                                href="make_payment.php?booking_id=<?php echo (int)$booking["booking_id"]; ?>"
                                class="payment-btn"
                            >
                                💳 Pay Now
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>


            </div>

        <?php endwhile; ?>


    <?php else: ?>

        <div class="empty">

            <h2>No Bookings Yet</h2>

            <p>
                You haven't booked a photography session yet.
                Explore our packages and reserve your special moment.
            </p>

            <a href="index.php#booking" class="gold-btn">
                Book a Session
            </a>

        </div>

    <?php endif; ?>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>

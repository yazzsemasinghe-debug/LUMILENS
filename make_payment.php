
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

$bookingId = filter_input(INPUT_GET, "booking_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $bookingId = filter_input(INPUT_POST, "booking_id", FILTER_VALIDATE_INT);
}

// Validate booking ID
if (!$bookingId || $bookingId < 1) {
    header("Location: my_bookings.php");
    exit();
}

// Generate payment CSRF token
if (empty($_SESSION["payment_csrf"])) {
    $_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
}

// Get booking details belonging to this customer
$sql = "SELECT
            b.booking_id,
            b.total_amount,
            b.booking_status,
            p.package_name
        FROM bookings b
        INNER JOIN packages p ON b.package_id = p.package_id
        WHERE b.booking_id = ?
          AND b.customer_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $bookingId, $customerId);
$stmt->execute();

$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking || $booking["booking_status"] !== "CONFIRMED") {
    $conn->close();
    header("Location: my_bookings.php");
    exit();
}

$amount = (float) $booking["total_amount"];

$error = "";
$success = false;

// Get latest payment
$paymentStmt = $conn->prepare(
    "SELECT payment_status
     FROM payments
     WHERE booking_id = ? AND customer_id = ?
     ORDER BY payment_date DESC, payment_id DESC
     LIMIT 1"
);

$paymentStmt->bind_param("ii", $bookingId, $customerId);
$paymentStmt->execute();

$existingPayment = $paymentStmt->get_result()->fetch_assoc();
$paymentStmt->close();

// Handle payment submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? "";

    $paymentMethod = $_POST["payment_method"] ?? "";
    $transactionId = trim($_POST["transaction_id"] ?? "");

    $allowedMethods = [
        "CASH",
        "CARD",
        "BANK_TRANSFER",
        "ONLINE"
    ];

    if (
        empty($_SESSION["payment_csrf"]) ||
        !hash_equals($_SESSION["payment_csrf"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";

    } elseif (!in_array($paymentMethod, $allowedMethods, true)) {

        $error = "Please select a valid payment method.";

    } elseif (strlen($transactionId) > 150) {

        $error = "Transaction ID must not exceed 150 characters.";

    } elseif (
        $existingPayment &&
        in_array($existingPayment["payment_status"], ["SUCCESS", "PENDING"], true)
    ) {

        $error = "A payment has already been submitted for this booking.";

    } else {

        // Check duplicate transaction ID
        if ($transactionId !== "") {

            $checkStmt = $conn->prepare(
                "SELECT payment_id
                 FROM payments
                 WHERE transaction_id = ?
                 LIMIT 1"
            );

            $checkStmt->bind_param("s", $transactionId);
            $checkStmt->execute();

            $duplicate = $checkStmt->get_result()->num_rows > 0;
            $checkStmt->close();

            if ($duplicate) {
                $error = "This transaction ID has already been used.";
            }
        }

        if ($error === "") {

            $transactionValue = ($transactionId === "")
                ? null
                : $transactionId;

            $insertStmt = $conn->prepare(
                "INSERT INTO payments
                    (booking_id, customer_id, amount, payment_method,
                     transaction_id, payment_status)
                 VALUES (?, ?, ?, ?, ?, 'PENDING')"
            );

            $insertStmt->bind_param(
                "iidss",
                $bookingId,
                $customerId,
                $amount,
                $paymentMethod,
                $transactionValue
            );

            if ($insertStmt->execute()) {

                // Get newly created payment ID
                $paymentId = (int) $conn->insert_id;
                $insertStmt->close();

                // =====================================
                // CUSTOMER PAYMENT NOTIFICATION
                // =====================================

                $customerTitle = "Payment Request Submitted";

                $customerMessage =
                    "Your payment request for booking #{$bookingId} " .
                    "has been submitted successfully. " .
                    "Package: {$booking['package_name']}. " .
                    "Amount: Rs. " . number_format($amount, 2) . ". " .
                    "Payment method: {$paymentMethod}. " .
                    "Your payment is currently PENDING verification.";

                $customerNotificationStmt = $conn->prepare(
                    "INSERT INTO notifications
                    (user_id, title, message, notification_type, is_read)
                    VALUES (?, ?, ?, 'PAYMENT', 0)"
                );

                if ($customerNotificationStmt) {

                    $customerNotificationStmt->bind_param(
                        "iss",
                        $customerId,
                        $customerTitle,
                        $customerMessage
                    );

                    $customerNotificationStmt->execute();
                    $customerNotificationStmt->close();
                }

                // =====================================
                // ADMIN PAYMENT NOTIFICATION
                // =====================================

                $adminTitle = "New Payment Request Received";

                $adminMessage =
                    "A new payment request has been submitted. " .
                    "Payment ID: #{$paymentId}. " .
                    "Booking ID: #{$bookingId}. " .
                    "Customer ID: #{$customerId}. " .
                    "Package: {$booking['package_name']}. " .
                    "Amount: Rs. " . number_format($amount, 2) . ". " .
                    "Payment method: {$paymentMethod}. " .
                    "Status: PENDING verification.";

                // Notify all registered administrators
                $adminNotificationStmt = $conn->prepare(
                    "INSERT INTO admin_notifications
                    (admin_id, title, message, notification_type, is_read)
                    SELECT id, ?, ?, 'PAYMENT', 0
                    FROM admins"
                );

                if ($adminNotificationStmt) {

                    $adminNotificationStmt->bind_param(
                        "ss",
                        $adminTitle,
                        $adminMessage
                    );

                    $adminNotificationStmt->execute();
                    $adminNotificationStmt->close();
                }

                // Redirect after successful payment submission
                $conn->close();

                header("Location: my_bookings.php?payment=success");
                exit();

            } else {

                $error = "Unable to submit payment. Please try again.";
                $insertStmt->close();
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

<title>Make Payment | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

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

.container {
    width: 90%;
    max-width: 650px;
    margin: 55px auto;
}

h1 {
    font-family: 'Playfair Display', serif;
    font-size: 36px;
    color: #d6b77b;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

.payment-card {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 30px;
}

.booking-info {
    border-bottom: 1px solid #49402e;
    padding-bottom: 22px;
    margin-bottom: 25px;
}

.booking-info p {
    color: #ccc;
    margin: 9px 0;
}

.booking-info strong {
    color: #d6b77b;
}

.amount {
    font-size: 25px;
    color: #d6b77b !important;
    font-weight: 600;
    margin-top: 18px !important;
}

label {
    display: block;
    color: #d6b77b;
    font-size: 13px;
    margin-bottom: 9px;
    letter-spacing: 1px;
}

select,
input {
    width: 100%;
    padding: 14px;
    background: #101014;
    border: 1px solid #665638;
    border-radius: 6px;
    color: #fff;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
    margin-bottom: 23px;
}

select:focus,
input:focus {
    outline: none;
    border-color: #d6b77b;
}

.hint {
    color: #999;
    font-size: 12px;
    margin-top: -14px;
    margin-bottom: 22px;
    line-height: 1.7;
}

.submit-btn {
    width: 100%;
    padding: 15px;
    background: #d6b77b;
    border: none;
    border-radius: 6px;
    color: #111;
    font-family: 'Poppins', sans-serif;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: .3s;
}

.submit-btn:hover {
    background: #f0d69f;
    transform: translateY(-2px);
}

.error {
    background: #512626;
    color: #ffaaaa;
    border: 1px solid #a34c4c;
    border-radius: 7px;
    padding: 13px;
    margin-bottom: 20px;
    font-size: 13px;
}

.notice {
    background: #302a1e;
    border: 1px solid #665638;
    color: #e5d3aa;
    border-radius: 7px;
    padding: 14px;
    margin-top: 20px;
    font-size: 12px;
    line-height: 1.8;
}

@media(max-width: 500px) {
    .container {
        width: 92%;
    }

    .payment-card {
        padding: 22px;
    }

    h1 {
        font-size: 29px;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">LUMILENS</div>

    <a href="my_bookings.php">← My Bookings</a>

</header>

<div class="container">

    <h1>Make a Payment</h1>

    <p class="subtitle">
        Complete your photography booking payment request.
    </p>

    <div class="payment-card">

        <div class="booking-info">

            <p>
                Booking ID:
                <strong>#<?php echo (int)$booking["booking_id"]; ?></strong>
            </p>

            <p>
                Package:
                <strong>
                    <?php echo htmlspecialchars($booking["package_name"], ENT_QUOTES, "UTF-8"); ?>
                </strong>
            </p>

            <p class="amount">
                Rs. <?php echo number_format($amount, 2); ?>
            </p>

        </div>

        <?php if ($error !== ""): ?>

            <div class="error">
                <?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="make_payment.php?booking_id=<?php echo (int)$bookingId; ?>">

            <input
                type="hidden"
                name="booking_id"
                value="<?php echo (int)$bookingId; ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["payment_csrf"], ENT_QUOTES, "UTF-8"); ?>"
            >

            <label for="payment_method">SELECT PAYMENT METHOD</label>

            <select name="payment_method" id="payment_method" required>

                <option value="">-- Select Payment Method --</option>

                <option value="CASH"
                    <?php echo (($_POST["payment_method"] ?? "") === "CASH") ? "selected" : ""; ?>>
                    Cash
                </option>

                <option value="CARD"
                    <?php echo (($_POST["payment_method"] ?? "") === "CARD") ? "selected" : ""; ?>>
                    Card
                </option>

                <option value="BANK_TRANSFER"
                    <?php echo (($_POST["payment_method"] ?? "") === "BANK_TRANSFER") ? "selected" : ""; ?>>
                    Bank Transfer
                </option>

                <option value="ONLINE"
                    <?php echo (($_POST["payment_method"] ?? "") === "ONLINE") ? "selected" : ""; ?>>
                    Online Payment
                </option>

            </select>

            <label for="transaction_id">TRANSACTION ID (OPTIONAL)</label>

            <input
                type="text"
                id="transaction_id"
                name="transaction_id"
                maxlength="150"
                placeholder="Enter transaction reference if available"
                value="<?php echo htmlspecialchars($_POST["transaction_id"] ?? "", ENT_QUOTES, "UTF-8"); ?>"
            >

            <p class="hint">
                For bank transfers or other external payments,
                enter your transaction reference if available.
            </p>

            <button type="submit" class="submit-btn">
                Submit Payment
            </button>

        </form>

        <div class="notice">
            Your payment request will initially be saved as PENDING.
            The administrator must verify the payment before it is marked as SUCCESS.
            This form records payment details; it does not process a real card transaction.
        </div>

    </div>

</div>

</body>
</html>

<?php
$conn->close();
?>

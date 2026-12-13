
<?php
session_start();

require_once "../db.php";

// Admin access protection
if (
    !isset($_SESSION["admin_id"]) ||
    ($_SESSION["role"] ?? "") !== "ADMIN"
) {
    header("Location: ../login.php");
    exit;
}

// CSRF token
if (empty($_SESSION["payment_csrf"])) {
    $_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
}

// Flash messages
$successMessage = $_SESSION["payment_success"] ?? "";
$errorMessage = $_SESSION["payment_error"] ?? "";

unset($_SESSION["payment_success"], $_SESSION["payment_error"]);

// Update payment status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    $paymentId = filter_input(INPUT_POST, "payment_id", FILTER_VALIDATE_INT);
    $status = $_POST["payment_status"] ?? "";
    $token = $_POST["csrf_token"] ?? "";

    $allowedStatuses = [
        "PENDING",
        "SUCCESS",
        "FAILED",
        "REFUNDED"
    ];

    if (
        !$paymentId ||
        !in_array($status, $allowedStatuses, true) ||
        !is_string($token) ||
        !hash_equals($_SESSION["payment_csrf"], $token)
    ) {
        $_SESSION["payment_error"] = "Invalid request. Please try again.";

    } else {

        // Get existing payment details before updating
        $checkStmt = $conn->prepare("
            SELECT
                pay.customer_id,
                pay.booking_id,
                pay.amount,
                pay.payment_status,
                p.package_name

            FROM payments pay

            INNER JOIN bookings b
                ON pay.booking_id = b.booking_id

            INNER JOIN packages p
                ON b.package_id = p.package_id

            WHERE pay.payment_id = ?
            LIMIT 1
        ");

        if ($checkStmt) {

            $checkStmt->bind_param("i", $paymentId);
            $checkStmt->execute();

            $paymentData = $checkStmt->get_result()->fetch_assoc();

            $checkStmt->close();

            if (!$paymentData) {

                $_SESSION["payment_error"] =
                    "Payment record not found.";

            } else {

                $oldStatus = $paymentData["payment_status"];

                // Update payment status
                $stmt = $conn->prepare(
                    "UPDATE payments
                     SET payment_status = ?
                     WHERE payment_id = ?"
                );

                if ($stmt) {

                    $stmt->bind_param("si", $status, $paymentId);

                    if ($stmt->execute()) {

                        $_SESSION["payment_success"] =
                            "Payment status updated successfully!";

                        // Send customer notification only when status changes to SUCCESS
                        if (
                            $status === "SUCCESS" &&
                            $oldStatus !== "SUCCESS"
                        ) {

                            $customerId = (int)$paymentData["customer_id"];
                            $bookingId = (int)$paymentData["booking_id"];
                            $amount = number_format(
                                (float)$paymentData["amount"],
                                2
                            );

                            $packageName = $paymentData["package_name"];

                            $notificationTitle = "Payment Successful!";

                            $notificationMessage =
                                "Your payment for Booking #" . $bookingId .
                                " (" . $packageName . ") has been successfully verified. " .
                                "Payment ID: #" . $paymentId .
                                ". Amount: Rs. " . $amount .
                                ". Thank you for choosing LUMILENS!";

                            // Insert customer notification
                            $notificationStmt = $conn->prepare("
                                INSERT INTO notifications
                                (
                                    user_id,
                                    title,
                                    message,
                                    notification_type,
                                    is_read
                                )
                                VALUES (?, ?, ?, 'PAYMENT', 0)
                            ");

                            if ($notificationStmt) {

                                $notificationStmt->bind_param(
                                    "iss",
                                    $customerId,
                                    $notificationTitle,
                                    $notificationMessage
                                );

                                $notificationStmt->execute();
                                $notificationStmt->close();
                            }
                        }

                    } else {

                        $_SESSION["payment_error"] =
                            "Database error. Please try again.";
                    }

                    $stmt->close();

                } else {

                    $_SESSION["payment_error"] =
                        "Unable to process payment update.";
                }
            }

        } else {

            $_SESSION["payment_error"] =
                "Unable to retrieve payment details.";
        }
    }

    header("Location: payments.php");
    exit;
}

// Get payment records
$sql = "
    SELECT
        pay.payment_id,
        pay.booking_id,
        pay.customer_id,
        pay.amount,
        pay.payment_method,
        pay.transaction_id,
        pay.payment_status,
        pay.payment_date,

        u.full_name AS customer_name,
        u.email,
        u.phone,

        p.package_name,

        b.booking_date

    FROM payments pay

    INNER JOIN bookings b
        ON pay.booking_id = b.booking_id

    INNER JOIN users u
        ON pay.customer_id = u.user_id

    INNER JOIN packages p
        ON b.package_id = p.package_id

    ORDER BY pay.payment_date DESC, pay.payment_id DESC
";

$result = $conn->query($sql);

if (!$result) {
    $errorMessage = "Unable to load payment records.";
}

// Payment summary
$summarySql = "
    SELECT
        COUNT(*) AS total_payments,

        COALESCE(SUM(payment_status = 'PENDING'), 0)
            AS pending_payments,

        COALESCE(SUM(payment_status = 'SUCCESS'), 0)
            AS successful_payments,

        COALESCE(SUM(payment_status = 'FAILED'), 0)
            AS failed_payments

    FROM payments
";

$summaryResult = $conn->query($summarySql);

$summary = $summaryResult
    ? $summaryResult->fetch_assoc()
    : [];

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function paymentStatusClass($status) {

    switch ($status) {

        case "SUCCESS":
            return "success";

        case "FAILED":
            return "failed";

        case "REFUNDED":
            return "refunded";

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

<title>LUMILENS | Payments Management</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;

    background:
        linear-gradient(rgba(0,0,0,.82), rgba(0,0,0,.88)),
        url("../assets/images/admin-background.png");

    background-size: cover;
    background-position: center;
    background-attachment: fixed;

    color: white;
    min-height: 100vh;
}

header {
    background: rgba(25,25,25,.95);
    padding: 22px 7%;
    border-bottom: 1px solid #b89b62;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d2b477;
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    font-weight: bold;
    letter-spacing: 4px;
}

.back {
    color: #d2b477;
    text-decoration: none;
    transition: .3s;
}

.back:hover {
    color: white;
}

main {
    padding: 45px 7%;
}

h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    margin-bottom: 10px;
    color: #d2b477;
}

.subtitle {
    color: #bbb;
    margin-bottom: 30px;
}

/* Alert messages */

.alert {
    padding: 14px 18px;
    border-radius: 7px;
    margin-bottom: 22px;
    font-size: 14px;
}

.alert.success {
    background: rgba(34, 139, 84, .2);
    border: 1px solid #398b5c;
    color: #8be0a6;
}

.alert.error {
    background: rgba(180, 50, 50, .2);
    border: 1px solid #a64b4b;
    color: #ffaaaa;
}

/* Summary cards */

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.summary-card {
    background: rgba(25,25,25,.95);
    border: 1px solid rgba(210,180,119,.5);
    border-radius: 10px;
    padding: 22px;
    transition: .3s;
}

.summary-card:hover {
    transform: translateY(-4px);
    border-color: #d2b477;
}

.summary-card h2 {
    color: #d2b477;
    font-size: 30px;
    margin-bottom: 5px;
}

.summary-card p {
    color: #bbb;
    font-size: 13px;
}

/* Table */

.table-container {
    background: rgba(25,25,25,.95);
    border: 1px solid rgba(210,180,119,.5);
    border-radius: 12px;
    padding: 22px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1450px;
}

th, td {
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #444;
}

th {
    color: #d2b477;
    font-size: 13px;
    white-space: nowrap;
}

td {
    color: #ddd;
    font-size: 13px;
}

tr:hover {
    background: rgba(210,180,119,.07);
}

.customer-name {
    color: #d2b477;
    font-weight: 600;
}

.transaction {
    color: #aaa;
    overflow-wrap: anywhere;
}

.amount {
    color: #d2b477;
    font-weight: 600;
    white-space: nowrap;
}

/* Status */

.status {
    font-weight: bold;
    font-size: 12px;
    white-space: nowrap;
}

.status.pending {
    color: #f3d58b;
}

.status.success {
    color: #8be0a6;
}

.status.failed {
    color: #ffaaaa;
}

.status.refunded {
    color: #a5d7ff;
}

/* Update form */

.update-form {
    min-width: 125px;
}

select {
    padding: 9px;
    width: 100%;
    border-radius: 5px;
    background: #252525;
    color: white;
    border: 1px solid #b89b62;
    margin-bottom: 7px;
}

button {
    width: 100%;
    padding: 9px 13px;
    background: #b89b62;
    color: #111;
    border: none;
    border-radius: 5px;
    cursor: pointer;
    font-weight: bold;
    transition: .3s;
}

button:hover {
    background: #e0c58f;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #bbb;
}

@media(max-width: 1000px) {

    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {

    main {
        padding: 30px 15px;
    }

    h1 {
        font-size: 27px;
    }

    .summary-grid {
        grid-template-columns: 1fr 1fr;
    }

    header {
        padding: 20px;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">LUMILENS</div>

    <a class="back" href="dashboard.php">
        ← Dashboard
    </a>

</header>

<main>

    <h1>Payments Management</h1>

    <p class="subtitle">
        View, verify and manage customer photography payments.
    </p>

    <?php if ($successMessage): ?>

        <div class="alert success">
            ✓ <?= e($successMessage) ?>
        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="alert error">
            ⚠ <?= e($errorMessage) ?>
        </div>

    <?php endif; ?>

    <!-- Payment Summary -->

    <div class="summary-grid">

        <div class="summary-card">
            <h2><?= (int)($summary["total_payments"] ?? 0) ?></h2>
            <p>Total Payments</p>
        </div>

        <div class="summary-card">
            <h2><?= (int)($summary["pending_payments"] ?? 0) ?></h2>
            <p>Pending Payments</p>
        </div>

        <div class="summary-card">
            <h2><?= (int)($summary["successful_payments"] ?? 0) ?></h2>
            <p>Successful Payments</p>
        </div>

        <div class="summary-card">
            <h2><?= (int)($summary["failed_payments"] ?? 0) ?></h2>
            <p>Failed Payments</p>
        </div>

    </div>

    <!-- Payments Table -->

    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>Payment ID</th>
                    <th>Booking ID</th>
                    <th>Customer</th>
                    <th>Email</th>
                    <th>Package</th>
                    <th>Booking Date</th>
                    <th>Amount</th>
                    <th>Payment Method</th>
                    <th>Transaction ID</th>
                    <th>Payment Date</th>
                    <th>Status</th>
                    <th>Update</th>
                </tr>

            </thead>

            <tbody>

            <?php if ($result && $result->num_rows > 0): ?>

                <?php while ($payment = $result->fetch_assoc()): ?>

                <tr>

                    <td>#<?= e($payment["payment_id"]) ?></td>

                    <td>#<?= e($payment["booking_id"]) ?></td>

                    <td class="customer-name">
                        <?= e($payment["customer_name"]) ?>
                    </td>

                    <td><?= e($payment["email"]) ?></td>

                    <td><?= e($payment["package_name"]) ?></td>

                    <td><?= e($payment["booking_date"]) ?></td>

                    <td class="amount">
                        Rs. <?= number_format((float)$payment["amount"], 2) ?>
                    </td>

                    <td><?= e($payment["payment_method"]) ?></td>

                    <td class="transaction">
                        <?= e($payment["transaction_id"] ?: "N/A") ?>
                    </td>

                    <td><?= e($payment["payment_date"]) ?></td>

                    <td>
                        <span class="status <?= paymentStatusClass($payment["payment_status"]) ?>">
                            <?= e($payment["payment_status"]) ?>
                        </span>
                    </td>

                    <td>

                        <form
                            method="POST"
                            action="payments.php"
                            class="update-form"
                        >

                            <input
                                type="hidden"
                                name="payment_id"
                                value="<?= (int)$payment["payment_id"] ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION["payment_csrf"]) ?>"
                            >

                            <select name="payment_status" required>

                                <?php
                                $statuses = [
                                    "PENDING",
                                    "SUCCESS",
                                    "FAILED",
                                    "REFUNDED"
                                ];

                                foreach ($statuses as $status):
                                ?>

                                    <option
                                        value="<?= e($status) ?>"
                                        <?= $payment["payment_status"] === $status ? "selected" : "" ?>
                                    >
                                        <?= e($status) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button type="submit" name="update_status">
                                Update
                            </button>

                        </form>

                    </td>

                </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="12" class="empty">
                        No payment records available yet.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</main>

</body>
</html>

<?php
$conn->close();
?>

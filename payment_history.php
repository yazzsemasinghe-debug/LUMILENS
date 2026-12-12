
<?php
session_start();
require_once "db.php";

// Customer access protection
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "CUSTOMER"
) {
    header("Location: login.php");
    exit;
}

$customerId = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Get logged-in customer's payment history only
$sql = "
    SELECT
        pay.payment_id,
        pay.booking_id,
        pay.amount,
        pay.payment_method,
        pay.transaction_id,
        pay.payment_status,
        pay.payment_date,
        p.package_name,
        b.booking_date
    FROM payments pay
    INNER JOIN bookings b
        ON pay.booking_id = b.booking_id
    INNER JOIN packages p
        ON b.package_id = p.package_id
    WHERE pay.customer_id = ?
    ORDER BY pay.payment_date DESC, pay.payment_id DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $customerId);
$stmt->execute();
$result = $stmt->get_result();

// Summary
$summarySql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(payment_status = 'SUCCESS'), 0) AS successful,
        COALESCE(SUM(payment_status = 'PENDING'), 0) AS pending,
        COALESCE(SUM(payment_status = 'FAILED'), 0) AS failed,
        COALESCE(SUM(payment_status = 'REFUNDED'), 0) AS refunded,
        COALESCE(SUM(
            CASE WHEN payment_status = 'SUCCESS'
            THEN amount ELSE 0 END
        ), 0) AS total_paid
    FROM payments
    WHERE customer_id = ?
";

$summaryStmt = $conn->prepare($summarySql);
$summaryStmt->bind_param("i", $customerId);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc();

function statusClass($status) {
    switch ($status) {
        case "SUCCESS": return "success";
        case "FAILED": return "failed";
        case "REFUNDED": return "refunded";
        default: return "pending";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | My Payment History</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    background: #080b12;
    color: #fff;
    min-height: 100vh;
}

header {
    padding: 22px 7%;
    background: #171820;
    border-bottom: 1px solid #c6a46a;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d2b477;
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    letter-spacing: 4px;
}

.back {
    color: #d2b477;
    text-decoration: none;
}

.back:hover {
    color: #fff;
}

main {
    max-width: 1450px;
    margin: auto;
    padding: 45px 25px;
}

h1 {
    font-family: 'Playfair Display', serif;
    color: #d2b477;
    font-size: 34px;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.card {
    background: #171820;
    border: 1px solid #65553b;
    border-radius: 10px;
    padding: 22px;
    transition: 0.3s;
}

.card:hover {
    transform: translateY(-4px);
    border-color: #d2b477;
}

.card h2 {
    color: #d2b477;
    font-size: 27px;
    margin-bottom: 7px;
}

.card p {
    color: #bbb;
    font-size: 13px;
}

.table-container {
    background: #171820;
    border: 1px solid #65553b;
    border-radius: 12px;
    padding: 22px;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

th, td {
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #383943;
}

th {
    color: #d2b477;
    white-space: nowrap;
    font-size: 13px;
}

td {
    color: #ddd;
    font-size: 13px;
}

.amount {
    color: #d2b477;
    font-weight: 600;
    white-space: nowrap;
}

.status {
    font-size: 12px;
    font-weight: 600;
}

.success { color: #8be0a6; }
.pending { color: #f3d58b; }
.failed { color: #ffaaaa; }
.refunded { color: #a5d7ff; }

.receipt {
    display: inline-block;
    padding: 8px 12px;
    background: #c6a46a;
    color: #111;
    text-decoration: none;
    border-radius: 5px;
    font-weight: 600;
    white-space: nowrap;
}

.receipt:hover {
    background: #e0c58f;
}

.unavailable {
    color: #888;
}

.empty {
    text-align: center;
    padding: 40px;
    color: #aaa;
}

@media(max-width: 900px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    header {
        padding: 20px;
    }

    main {
        padding: 30px 15px;
    }

    h1 {
        font-size: 27px;
    }

    .summary-grid {
        grid-template-columns: 1fr 1fr;
    }
}
</style>
</head>

<body>

<header>
    <div class="logo">LUMILENS</div>
    <a href="my_bookings.php" class="back">← My Bookings</a>
</header>

<main>

    <h1>My Payment History</h1>

    <p class="subtitle">
        View your photography booking payments and transaction details.
    </p>

    <div class="summary-grid">

        <div class="card">
            <h2><?= (int)$summary["total"] ?></h2>
            <p>Total Payments</p>
        </div>

        <div class="card">
            <h2><?= (int)$summary["successful"] ?></h2>
            <p>Successful Payments</p>
        </div>

        <div class="card">
            <h2><?= (int)$summary["pending"] ?></h2>
            <p>Pending Payments</p>
        </div>

        <div class="card">
            <h2><?= (int)$summary["failed"] ?></h2>
            <p>Failed Payments</p>
        </div>

        <div class="card">
            <h2><?= (int)$summary["refunded"] ?></h2>
            <p>Refunded Payments</p>
        </div>

        <div class="card">
            <h2>Rs. <?= number_format((float)$summary["total_paid"], 2) ?></h2>
            <p>Total Successfully Paid</p>
        </div>

    </div>

    <div class="table-container">

        <table>
            <thead>
                <tr>
                    <th>Payment ID</th>
                    <th>Booking ID</th>
                    <th>Package</th>
                    <th>Booking Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Transaction ID</th>
                    <th>Payment Date</th>
                    <th>Status</th>
                    <th>Receipt</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($result && $result->num_rows > 0): ?>

                <?php while ($payment = $result->fetch_assoc()): ?>

                <tr>
                    <td>#<?= (int)$payment["payment_id"] ?></td>

                    <td>#<?= (int)$payment["booking_id"] ?></td>

                    <td><?= e($payment["package_name"]) ?></td>

                    <td><?= e($payment["booking_date"]) ?></td>

                    <td class="amount">
                        Rs. <?= number_format((float)$payment["amount"], 2) ?>
                    </td>

                    <td><?= e($payment["payment_method"]) ?></td>

                    <td><?= e($payment["transaction_id"] ?: "N/A") ?></td>

                    <td><?= e($payment["payment_date"]) ?></td>

                    <td>
                        <span class="status <?= statusClass($payment["payment_status"]) ?>">
                            <?= e($payment["payment_status"]) ?>
                        </span>
                    </td>

                    <td>
                        <?php if ($payment["payment_status"] === "SUCCESS"): ?>
                            <a class="receipt"
                               href="payment_receipt.php?payment_id=<?= (int)$payment["payment_id"] ?>">
                                View Receipt
                            </a>
                        <?php else: ?>
                            <span class="unavailable">Not available</span>
                        <?php endif; ?>
                    </td>
                </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="10" class="empty">
                        No payment history available yet.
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
$stmt->close();
$summaryStmt->close();
$conn->close();
?>

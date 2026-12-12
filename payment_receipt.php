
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
$paymentId = filter_input(INPUT_GET, "payment_id", FILTER_VALIDATE_INT);

if (!$paymentId) {
    exit("Invalid payment receipt request.");
}

// Get verified successful payment details
$sql = "
    SELECT
        pay.payment_id,
        pay.booking_id,
        pay.amount,
        pay.payment_method,
        pay.transaction_id,
        pay.payment_status,
        pay.payment_date,
        b.booking_date,
        b.start_time,
        b.event_location,
        p.package_name,
        p.duration_hours,
        u.full_name,
        u.email,
        u.phone
    FROM payments pay
    INNER JOIN bookings b
        ON pay.booking_id = b.booking_id
    INNER JOIN packages p
        ON b.package_id = p.package_id
    INNER JOIN users u
        ON pay.customer_id = u.user_id
    WHERE pay.payment_id = ?
      AND pay.customer_id = ?
      AND pay.payment_status = 'SUCCESS'
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $paymentId, $customerId);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    $stmt->close();
    $conn->close();
    http_response_code(404);
    exit("Receipt not found or payment has not been verified.");
}

$receipt = $result->fetch_assoc();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$receiptNumber = "LL-" . str_pad(
    (string)$receipt["payment_id"],
    6,
    "0",
    STR_PAD_LEFT
);

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Payment Receipt | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #0c0c14;
    color: #eee;
    font-family: 'Poppins', sans-serif;
    padding: 40px 15px;
}

.receipt {
    width: 100%;
    max-width: 800px;
    margin: auto;
    background: #17171d;
    border: 1px solid #b89b62;
    border-radius: 12px;
    padding: 45px;
}

.header {
    text-align: center;
    border-bottom: 1px solid #665638;
    padding-bottom: 25px;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    letter-spacing: 5px;
    color: #d2b477;
}

.tagline {
    color: #aaa;
    font-size: 13px;
    margin-top: 8px;
}

.receipt-title {
    text-align: center;
    margin: 30px 0;
}

.receipt-title h1 {
    font-family: 'Playfair Display', serif;
    color: #d2b477;
    font-size: 30px;
}

.receipt-title p {
    color: #aaa;
    margin-top: 8px;
    font-size: 13px;
}

.success {
    text-align: center;
    color: #8be0a6;
    background: #173e2a;
    border: 1px solid #38734d;
    border-radius: 7px;
    padding: 12px;
    margin-bottom: 28px;
    font-weight: 600;
}

.section-title {
    color: #d2b477;
    font-size: 15px;
    margin: 25px 0 15px;
    letter-spacing: 1px;
}

.details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.detail {
    border-bottom: 1px solid #383838;
    padding-bottom: 12px;
    min-width: 0;
}

.detail label {
    display: block;
    color: #aaa;
    font-size: 11px;
    margin-bottom: 6px;
    letter-spacing: 1px;
}

.detail p {
    color: #fff;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.amount-box {
    margin-top: 30px;
    padding: 22px;
    background: #29251c;
    border: 1px solid #8a7045;
    border-radius: 8px;
    text-align: center;
}

.amount-box p {
    color: #ccc;
    font-size: 13px;
}

.amount-box h2 {
    color: #d2b477;
    font-size: 30px;
    margin-top: 8px;
}

.footer {
    border-top: 1px solid #665638;
    margin-top: 35px;
    padding-top: 22px;
    text-align: center;
    color: #aaa;
    font-size: 12px;
    line-height: 2;
}

.actions {
    display: flex;
    justify-content: center;
    gap: 15px;
    margin: 25px auto;
}

.btn {
    border: none;
    padding: 13px 24px;
    border-radius: 6px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    font-family: 'Poppins', sans-serif;
}

.print-btn {
    background: #d2b477;
    color: #111;
}

.back-btn {
    background: #292929;
    color: #d2b477;
    border: 1px solid #8a7045;
}

@media(max-width: 550px) {
    .receipt {
        padding: 25px 18px;
    }

    .details {
        grid-template-columns: 1fr;
    }

    .logo {
        font-size: 29px;
    }

    .actions {
        flex-direction: column;
    }

    .btn {
        text-align: center;
    }
}

/* =================================
   A4 SINGLE PAGE PRINT OPTIMIZATION
================================= */

@media print {

    @page {
        size: A4 portrait;
        margin: 8mm;
    }

    html, body {
        width: 100%;
        margin: 0 !important;
        padding: 0 !important;
        background: #17171d !important;
        color: #eee !important;
        print-color-adjust: exact !important;
        -webkit-print-color-adjust: exact !important;
    }

    body {
        font-size: 9px;
    }

    .receipt {
        width: 100%;
        max-width: none;
        margin: 0;
        padding: 7mm 9mm;
        border: 1px solid #b89b62;
        border-radius: 0;
        box-shadow: none;
        background: #17171d !important;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .header {
        padding-bottom: 9px;
    }

    .logo {
        font-size: 25px;
        letter-spacing: 4px;
    }

    .tagline {
        font-size: 9px;
        margin-top: 3px;
    }

    .receipt-title {
        margin: 12px 0;
    }

    .receipt-title h1 {
        font-size: 21px;
    }

    .receipt-title p {
        font-size: 9px;
        margin-top: 3px;
    }

    .success {
        padding: 7px;
        margin-bottom: 12px;
        font-size: 10px;
    }

    .section-title {
        font-size: 10px;
        margin: 12px 0 7px;
        letter-spacing: 0.8px;
    }

    .details {
        grid-template-columns: 1fr 1fr !important;
        column-gap: 18px;
        row-gap: 8px;
    }

    .detail {
        padding-bottom: 6px;
        min-width: 0;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .detail label {
        font-size: 7.5px;
        margin-bottom: 3px;
        letter-spacing: 0.7px;
    }

    .detail p {
        font-size: 9px;
        line-height: 1.35;
    }

    .amount-box {
        margin-top: 12px;
        padding: 10px;
        border-radius: 5px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .amount-box p {
        font-size: 9px;
    }

    .amount-box h2 {
        font-size: 20px;
        margin-top: 3px;
    }

    .footer {
        margin-top: 14px;
        padding-top: 8px;
        font-size: 8px;
        line-height: 1.5;
    }

    .actions {
        display: none !important;
    }

}

</style>
</head>

<body>

<div class="receipt">

    <div class="header">
        <div class="logo">LUMILENS</div>
        <p class="tagline">Capture Moments. Create Memories.</p>
    </div>

    <div class="receipt-title">
        <h1>Payment Receipt</h1>
        <p>Receipt No: <?= e($receiptNumber) ?></p>
    </div>

    <div class="success">
        ✓ PAYMENT SUCCESSFULLY VERIFIED
    </div>

    <h3 class="section-title">CUSTOMER DETAILS</h3>

    <div class="details">

        <div class="detail">
            <label>CUSTOMER NAME</label>
            <p><?= e($receipt["full_name"]) ?></p>
        </div>

        <div class="detail">
            <label>EMAIL ADDRESS</label>
            <p><?= e($receipt["email"]) ?></p>
        </div>

        <div class="detail">
            <label>PHONE NUMBER</label>
            <p><?= e($receipt["phone"] ?: "N/A") ?></p>
        </div>

        <div class="detail">
            <label>PAYMENT DATE</label>
            <p><?= e(date("d M Y, h:i A", strtotime($receipt["payment_date"]))) ?></p>
        </div>

    </div>

    <h3 class="section-title">BOOKING DETAILS</h3>

    <div class="details">

        <div class="detail">
            <label>BOOKING ID</label>
            <p>#<?= e($receipt["booking_id"]) ?></p>
        </div>

        <div class="detail">
            <label>PACKAGE</label>
            <p><?= e($receipt["package_name"]) ?></p>
        </div>

        <div class="detail">
            <label>EVENT DATE</label>
            <p><?= e($receipt["booking_date"]) ?></p>
        </div>

        <div class="detail">
            <label>START TIME</label>
            <p><?= e(date("h:i A", strtotime($receipt["start_time"]))) ?></p>
        </div>

        <div class="detail">
            <label>EVENT LOCATION</label>
            <p><?= e($receipt["event_location"] ?: "N/A") ?></p>
        </div>

        <div class="detail">
            <label>DURATION</label>
            <p><?= (int)$receipt["duration_hours"] ?> Hours</p>
        </div>

    </div>

    <h3 class="section-title">PAYMENT DETAILS</h3>

    <div class="details">

        <div class="detail">
            <label>PAYMENT ID</label>
            <p>#<?= e($receipt["payment_id"]) ?></p>
        </div>

        <div class="detail">
            <label>PAYMENT METHOD</label>
            <p><?= e($receipt["payment_method"]) ?></p>
        </div>

        <div class="detail">
            <label>TRANSACTION ID</label>
            <p><?= e($receipt["transaction_id"] ?: "N/A") ?></p>
        </div>

        <div class="detail">
            <label>PAYMENT STATUS</label>
            <p style="color:#8be0a6;font-weight:600;">
                <?= e($receipt["payment_status"]) ?>
            </p>
        </div>

    </div>

    <div class="amount-box">
        <p>TOTAL AMOUNT PAID</p>
        <h2>Rs. <?= number_format((float)$receipt["amount"], 2) ?></h2>
    </div>

    <div class="footer">
        <p>Thank you for choosing LUMILENS!</p>
        <p>This receipt confirms the payment recorded in the LUMILENS system.</p>
        <p>LUMILENS | Capture Moments. Create Memories.</p>
    </div>

</div>

<div class="actions">

    <button class="btn print-btn" onclick="window.print()">
        Download PDF / Print
    </button>

    <a href="my_bookings.php" class="btn back-btn">
        Back to My Bookings
    </a>

</div>

</body>
</html>

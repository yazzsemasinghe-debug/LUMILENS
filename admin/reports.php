<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Optional date filter
$fromDate = trim($_GET["from"] ?? "");
$toDate = trim($_GET["to"] ?? "");

$dateValid = true;
if ($fromDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $dateValid = false;
if ($toDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) $dateValid = false;
if ($fromDate !== "" && $toDate !== "" && $fromDate > $toDate) $dateValid = false;

if (!$dateValid) {
    $fromDate = "";
    $toDate = "";
}

$where = [];
$params = [];
$types = "";

if ($fromDate !== "") {
    $where[] = "b.booking_date >= ?";
    $params[] = $fromDate;
    $types .= "s";
}
if ($toDate !== "") {
    $where[] = "b.booking_date <= ?";
    $params[] = $toDate;
    $types .= "s";
}
$dateCondition = $where ? " AND " . implode(" AND ", $where) : "";

// Booking summary
$bookingSql = "
    SELECT
        COUNT(*) AS total_bookings,
        COALESCE(SUM(b.booking_status = 'PENDING'), 0) AS pending_bookings,
        COALESCE(SUM(b.booking_status = 'CONFIRMED'), 0) AS confirmed_bookings,
        COALESCE(SUM(b.booking_status = 'COMPLETED'), 0) AS completed_bookings,
        COALESCE(SUM(b.booking_status = 'CANCELLED'), 0) AS cancelled_bookings
    FROM bookings b
    WHERE 1=1 $dateCondition
";
$bookingStmt = $conn->prepare($bookingSql);
if ($types !== "") $bookingStmt->bind_param($types, ...$params);
$bookingStmt->execute();
$bookingStats = $bookingStmt->get_result()->fetch_assoc() ?: [];
$bookingStmt->close();

// Payment summary within selected booking date range
$paymentSql = "
    SELECT
        COUNT(pay.payment_id) AS total_payments,
        COALESCE(SUM(pay.payment_status = 'PENDING'), 0) AS pending_payments,
        COALESCE(SUM(pay.payment_status = 'SUCCESS'), 0) AS successful_payments,
        COALESCE(SUM(pay.payment_status = 'FAILED'), 0) AS failed_payments,
        COALESCE(SUM(pay.payment_status = 'REFUNDED'), 0) AS refunded_payments,
        COALESCE(SUM(CASE WHEN pay.payment_status = 'SUCCESS' THEN pay.amount ELSE 0 END), 0) AS total_revenue
    FROM payments pay
    INNER JOIN bookings b ON pay.booking_id = b.booking_id
    WHERE 1=1 $dateCondition
";
$paymentStmt = $conn->prepare($paymentSql);
if ($types !== "") $paymentStmt->bind_param($types, ...$params);
$paymentStmt->execute();
$paymentStats = $paymentStmt->get_result()->fetch_assoc() ?: [];
$paymentStmt->close();

// Overall registered customers and photographers
$customerResult = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'CUSTOMER'");
$photographerResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM photographers ph
    INNER JOIN users u ON ph.user_id = u.user_id
    WHERE u.role = 'PHOTOGRAPHER'
");
$totalCustomers = (int)($customerResult->fetch_assoc()["total"] ?? 0);
$totalPhotographers = (int)($photographerResult->fetch_assoc()["total"] ?? 0);

// Monthly successful revenue for last 6 months
$monthlySql = "
    SELECT
        DATE_FORMAT(pay.payment_date, '%Y-%m') AS month_key,
        DATE_FORMAT(pay.payment_date, '%b %Y') AS month_label,
        COALESCE(SUM(pay.amount), 0) AS revenue
    FROM payments pay
    WHERE pay.payment_status = 'SUCCESS'
      AND pay.payment_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
    GROUP BY DATE_FORMAT(pay.payment_date, '%Y-%m'), DATE_FORMAT(pay.payment_date, '%b %Y')
    ORDER BY month_key
";
$monthlyResult = $conn->query($monthlySql);
$monthlyRows = [];
if ($monthlyResult) {
    while ($row = $monthlyResult->fetch_assoc()) $monthlyRows[] = $row;
}

// Popular packages by number of bookings
$popularSql = "
    SELECT p.package_name, COUNT(b.booking_id) AS booking_count
    FROM bookings b
    INNER JOIN packages p ON b.package_id = p.package_id
    WHERE 1=1 $dateCondition
    GROUP BY p.package_id, p.package_name
    ORDER BY booking_count DESC, p.package_name ASC
    LIMIT 5
";
$popularStmt = $conn->prepare($popularSql);
if ($types !== "") $popularStmt->bind_param($types, ...$params);
$popularStmt->execute();
$popularResult = $popularStmt->get_result();
$popularRows = [];
while ($row = $popularResult->fetch_assoc()) $popularRows[] = $row;
$popularStmt->close();

// Recent bookings
$recentSql = "
    SELECT b.booking_id, b.booking_date, b.booking_status, b.total_amount,
           customer.full_name AS customer_name, p.package_name
    FROM bookings b
    INNER JOIN users customer ON b.customer_id = customer.user_id
    INNER JOIN packages p ON b.package_id = p.package_id
    WHERE 1=1 $dateCondition
    ORDER BY b.created_at DESC
    LIMIT 8
";
$recentStmt = $conn->prepare($recentSql);
if ($types !== "") $recentStmt->bind_param($types, ...$params);
$recentStmt->execute();
$recentResult = $recentStmt->get_result();

$maxRevenue = 0;
foreach ($monthlyRows as $row) $maxRevenue = max($maxRevenue, (float)$row["revenue"]);
$maxPackageBookings = 0;
foreach ($popularRows as $row) $maxPackageBookings = max($maxPackageBookings, (int)$row["booking_count"]);

function statusClass($status) {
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
<title>LUMILENS | Reports & Analytics</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Poppins',sans-serif;background:linear-gradient(rgba(5,7,12,.91),rgba(5,7,12,.94)),url("../assets/images/admin-background.png") center/cover fixed;color:#fff;min-height:100vh}
header{background:rgba(23,24,32,.97);padding:21px 6%;border-bottom:1px solid #b89b62;display:flex;justify-content:space-between;align-items:center}
.logo{font-family:'Playfair Display',serif;color:#d2b477;font-size:25px;letter-spacing:4px}
header a{color:#d2b477;text-decoration:none}
main{max-width:1500px;margin:auto;padding:42px 5%}
h1{font-family:'Playfair Display',serif;color:#e0c58f;font-size:36px;margin-bottom:8px}
.subtitle{color:#aaa;margin-bottom:28px}
.filter{display:flex;gap:14px;align-items:end;flex-wrap:wrap;background:#171820;border:1px solid #554a36;border-radius:11px;padding:18px;margin-bottom:25px}
.filter label{display:flex;flex-direction:column;gap:7px;color:#d2b477;font-size:12px}
.filter input{background:#0d0e15;color:#fff;border:1px solid #514b40;border-radius:5px;padding:10px}
.btn{background:#c6a46a;color:#111;border:0;border-radius:5px;padding:11px 18px;font-weight:600;text-decoration:none;cursor:pointer}
.btn:hover{background:#e0c58f}
.reset{color:#d2b477;text-decoration:none;padding:10px}
.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:17px;margin-bottom:25px}
.card,.panel{background:rgba(23,24,32,.96);border:1px solid rgba(198,164,106,.42);border-radius:11px;padding:21px}
.card .label{color:#aaa;font-size:13px}
.card .value{font-size:29px;font-weight:600;color:#e0c58f;margin:7px 0}
.card .note{font-size:11px;color:#888}
.panel-grid{display:grid;grid-template-columns:1.3fr 1fr;gap:20px;margin-bottom:22px}
h2{font-family:'Playfair Display',serif;color:#e0c58f;font-size:22px;margin-bottom:20px}
.bar-list{display:flex;flex-direction:column;gap:16px}
.bar-row{display:grid;grid-template-columns:100px 1fr 130px;gap:12px;align-items:center;font-size:12px;color:#ccc}
.track{height:13px;background:#292a32;border-radius:20px;overflow:hidden}
.fill{height:100%;background:linear-gradient(90deg,#947544,#e0c58f);border-radius:20px;min-width:2px}
.empty{color:#999;font-size:13px;padding:12px 0}
.legend{display:flex;flex-wrap:wrap;gap:12px;margin-top:18px}
.legend span{font-size:12px;color:#bbb}
.dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px}
.status-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.status-box{background:#20212a;border-radius:8px;padding:15px}
.status-box strong{display:block;color:#e0c58f;font-size:22px}
.status-box span{font-size:11px;color:#aaa}
.table-wrap{overflow-x:auto;background:rgba(23,24,32,.96);border:1px solid rgba(198,164,106,.42);border-radius:11px;padding:20px;margin-top:22px}
table{width:100%;border-collapse:collapse;min-width:750px}
th,td{text-align:left;padding:14px 12px;border-bottom:1px solid #383943;font-size:12px}
th{color:#d2b477;white-space:nowrap}
td{color:#ddd}
.status{font-size:11px;font-weight:600}
.pending{color:#f3d58b}.confirmed{color:#8be0a6}.completed{color:#a5d7ff}.cancelled{color:#ffaaaa}
@media(max-width:1050px){.grid{grid-template-columns:repeat(2,1fr)}.panel-grid{grid-template-columns:1fr}}
@media(max-width:600px){main{padding:28px 14px}header{padding:18px}.grid{grid-template-columns:1fr 1fr}.card{padding:15px}.card .value{font-size:23px}.bar-row{grid-template-columns:75px 1fr 90px}.status-grid{grid-template-columns:1fr 1fr}h1{font-size:29px}}
</style>
</head>
<body>
<header><div class="logo">LUMILENS</div><a href="dashboard.php">← Admin Dashboard</a></header>
<main>
<h1>Reports & Analytics</h1>
<p class="subtitle">Monitor bookings, customer activity and verified payment revenue.</p>

<form class="filter" method="GET">
    <label>From date<input type="date" name="from" value="<?=e($fromDate)?>"></label>
    <label>To date<input type="date" name="to" value="<?=e($toDate)?>"></label>
    <button class="btn" type="submit">Apply Filter</button>
    <a class="reset" href="reports.php">Reset</a>
</form>

<section class="grid">
    <div class="card"><div class="label">Total Bookings</div><div class="value"><?=number_format((int)($bookingStats["total_bookings"]??0))?></div><div class="note">Within selected booking dates</div></div>
    <div class="card"><div class="label">Successful Revenue</div><div class="value">Rs. <?=number_format((float)($paymentStats["total_revenue"]??0),2)?></div><div class="note">Successful payments only</div></div>
    <div class="card"><div class="label">Total Customers</div><div class="value"><?=number_format($totalCustomers)?></div><div class="note">Registered customer accounts</div></div>
    <div class="card"><div class="label">Photographers</div><div class="value"><?=number_format($totalPhotographers)?></div><div class="note">Registered photographer profiles</div></div>
</section>

<section class="panel-grid">
    <div class="panel">
        <h2>Monthly Revenue – Last 6 Months</h2>
        <?php if ($monthlyRows): ?>
        <div class="bar-list">
            <?php foreach ($monthlyRows as $row): $width = $maxRevenue > 0 ? ((float)$row["revenue"]/$maxRevenue)*100 : 0; ?>
            <div class="bar-row">
                <span><?=e($row["month_label"])?></span>
                <div class="track"><div class="fill" style="width:<?=$width?>%"></div></div>
                <strong>Rs. <?=number_format((float)$row["revenue"],0)?></strong>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?><p class="empty">No successful payment revenue recorded in the last six months.</p><?php endif; ?>
        <div class="legend"><span><i class="dot" style="background:#c6a46a"></i>Successful payments</span></div>
    </div>

    <div class="panel">
        <h2>Booking Status Overview</h2>
        <div class="status-grid">
            <div class="status-box"><strong><?= (int)($bookingStats["pending_bookings"]??0) ?></strong><span>Pending</span></div>
            <div class="status-box"><strong><?= (int)($bookingStats["confirmed_bookings"]??0) ?></strong><span>Confirmed</span></div>
            <div class="status-box"><strong><?= (int)($bookingStats["completed_bookings"]??0) ?></strong><span>Completed</span></div>
            <div class="status-box"><strong><?= (int)($bookingStats["cancelled_bookings"]??0) ?></strong><span>Cancelled</span></div>
        </div>
        <h2 style="margin-top:25px">Payment Status</h2>
        <div class="status-grid">
            <div class="status-box"><strong><?= (int)($paymentStats["successful_payments"]??0) ?></strong><span>Successful</span></div>
            <div class="status-box"><strong><?= (int)($paymentStats["pending_payments"]??0) ?></strong><span>Pending</span></div>
            <div class="status-box"><strong><?= (int)($paymentStats["failed_payments"]??0) ?></strong><span>Failed</span></div>
            <div class="status-box"><strong><?= (int)($paymentStats["refunded_payments"]??0) ?></strong><span>Refunded</span></div>
        </div>
    </div>
</section>

<section class="panel">
    <h2>Most Popular Packages</h2>
    <?php if ($popularRows): ?>
    <div class="bar-list">
        <?php foreach ($popularRows as $row): $width = $maxPackageBookings > 0 ? ((int)$row["booking_count"]/$maxPackageBookings)*100 : 0; ?>
        <div class="bar-row">
            <span><?=e($row["package_name"])?></span>
            <div class="track"><div class="fill" style="width:<?=$width?>%"></div></div>
            <strong><?=number_format((int)$row["booking_count"])?> bookings</strong>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?><p class="empty">No package booking data available.</p><?php endif; ?>
</section>

<section class="table-wrap">
    <h2>Recent Bookings</h2>
    <table>
        <thead><tr><th>Booking ID</th><th>Customer</th><th>Package</th><th>Booking Date</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php if ($recentResult && $recentResult->num_rows): ?>
            <?php while ($row = $recentResult->fetch_assoc()): ?>
            <tr>
                <td>#<?= (int)$row["booking_id"] ?></td>
                <td><?=e($row["customer_name"])?></td>
                <td><?=e($row["package_name"])?></td>
                <td><?=e($row["booking_date"])?></td>
                <td>Rs. <?=number_format((float)$row["total_amount"],2)?></td>
                <td><span class="status <?=statusClass($row["booking_status"])?>"><?=e($row["booking_status"])?></span></td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?><tr><td colspan="6" class="empty">No bookings found for the selected dates.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
</main>
</body>
</html>
<?php
$recentStmt->close();
$conn->close();
?>

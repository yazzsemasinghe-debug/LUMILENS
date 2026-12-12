
<?php
session_start();
require_once 'db.php';

// Only logged-in customers can submit bookings
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'CUSTOMER'
) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php#booking");
    exit();
}

$customer_id = (int) $_SESSION['user_id'];

$package_id = filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT);
$photographer_id = filter_input(INPUT_POST, 'photographer_id', FILTER_VALIDATE_INT);

$booking_date = trim($_POST['booking_date'] ?? '');
$start_time = trim($_POST['start_time'] ?? '');
$event_location = trim($_POST['event_location'] ?? '');
$special_requests = trim($_POST['special_requests'] ?? '');


// Validate required fields
if (
    !$package_id ||
    !$photographer_id ||
    !$booking_date ||
    !$start_time ||
    !$event_location
) {
    header("Location: index.php?booking=error#booking");
    exit();
}


// Validate date and time
$dateObject = DateTime::createFromFormat('!Y-m-d', $booking_date);

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $booking_date ||
    $booking_date < date('Y-m-d') ||
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start_time)
) {
    header("Location: index.php?booking=error#booking");
    exit();
}


// Verify customer account and get customer name
$userStmt = $conn->prepare(
    "SELECT user_id, full_name
     FROM users
     WHERE user_id = ? AND role = 'CUSTOMER'"
);

$userStmt->bind_param("i", $customer_id);
$userStmt->execute();

$userResult = $userStmt->get_result();
$customer = $userResult->fetch_assoc();

if (!$customer) {
    $userStmt->close();
    header("Location: logout.php");
    exit();
}

$customerName = $customer['full_name'];
$userStmt->close();


// Verify selected photographer
$photographerStmt = $conn->prepare(
    "SELECT p.photographer_id
     FROM photographers p
     JOIN users u ON p.user_id = u.user_id
     WHERE p.photographer_id = ?
       AND p.is_available = 1
       AND u.role = 'PHOTOGRAPHER'"
);

$photographerStmt->bind_param("i", $photographer_id);
$photographerStmt->execute();

$photographerResult = $photographerStmt->get_result();

if ($photographerResult->num_rows !== 1) {
    $photographerStmt->close();
    header("Location: index.php?booking=error#booking");
    exit();
}

$photographerStmt->close();


// Get package price, duration and name
$packageStmt = $conn->prepare(
    "SELECT package_name, price, duration_hours
     FROM packages
     WHERE package_id = ?"
);

$packageStmt->bind_param("i", $package_id);
$packageStmt->execute();

$packageResult = $packageStmt->get_result();
$package = $packageResult->fetch_assoc();
$packageStmt->close();

if (!$package || (int)$package['duration_hours'] <= 0) {
    header("Location: index.php?booking=error#booking");
    exit();
}

$packageName = $package['package_name'];
$total_amount = (float) $package['price'];
$duration_hours = (int) $package['duration_hours'];


// Check overlapping bookings for the selected photographer
$checkStmt = $conn->prepare(
    "SELECT b.booking_id
     FROM bookings b
     JOIN packages existing_package
       ON b.package_id = existing_package.package_id
     WHERE b.photographer_id = ?
       AND b.booking_status IN ('PENDING', 'CONFIRMED')
       AND TIMESTAMP(b.booking_date, b.start_time)
           < DATE_ADD(TIMESTAMP(?, ?), INTERVAL ? HOUR)
       AND DATE_ADD(
           TIMESTAMP(b.booking_date, b.start_time),
           INTERVAL existing_package.duration_hours HOUR
       ) > TIMESTAMP(?, ?)
     LIMIT 1"
);

$checkStmt->bind_param(
    "ississ",
    $photographer_id,
    $booking_date,
    $start_time,
    $duration_hours,
    $booking_date,
    $start_time
);

$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    $checkStmt->close();
    header("Location: index.php?booking=unavailable#booking");
    exit();
}

$checkStmt->close();


// Save booking
$bookingStmt = $conn->prepare(
    "INSERT INTO bookings
    (
        customer_id,
        photographer_id,
        package_id,
        booking_date,
        start_time,
        event_location,
        special_requests,
        total_amount,
        booking_status
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')"
);

$bookingStmt->bind_param(
    "iiissssd",
    $customer_id,
    $photographer_id,
    $package_id,
    $booking_date,
    $start_time,
    $event_location,
    $special_requests,
    $total_amount
);

if ($bookingStmt->execute()) {

    // Get newly created booking ID
    $bookingId = (int)$conn->insert_id;
    $bookingStmt->close();


    // ==========================================
    // CUSTOMER NOTIFICATION
    // ==========================================

    $customerTitle = "Booking Submitted Successfully";

    $customerMessage =
        "Your booking #{$bookingId} for the {$packageName} package " .
        "has been submitted successfully. Booking date: {$booking_date} " .
        "at {$start_time}. Your booking is currently pending confirmation.";

    $customerNotificationStmt = $conn->prepare(
        "INSERT INTO notifications
        (user_id, title, message, notification_type, is_read)
        VALUES (?, ?, ?, 'BOOKING', 0)"
    );

    if ($customerNotificationStmt) {
        $customerNotificationStmt->bind_param(
            "iss",
            $customer_id,
            $customerTitle,
            $customerMessage
        );

        $customerNotificationStmt->execute();
        $customerNotificationStmt->close();
    }


    // ==========================================
    // ADMIN NOTIFICATION
    // ==========================================

    $adminTitle = "New Booking Received";

    $adminMessage =
        "A new booking has been received. " .
        "Booking ID: #{$bookingId}. " .
        "Customer: {$customerName}. " .
        "Package: {$packageName}. " .
        "Date: {$booking_date}. " .
        "Time: {$start_time}. " .
        "Amount: Rs. " . number_format($total_amount, 2) . ".";

    // Send notification to every registered admin
    $adminNotificationStmt = $conn->prepare(
        "INSERT INTO admin_notifications
        (admin_id, title, message, notification_type, is_read)
        SELECT id, ?, ?, 'BOOKING', 0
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


    // Redirect after successful booking
    header("Location: index.php?booking=success#booking");
    exit();
}

$bookingStmt->close();

header("Location: index.php?booking=error#booking");
exit();
?>

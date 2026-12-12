
<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

function respond($available, $message) {
    echo json_encode([
        'available' => $available,
        'message' => $message
    ]);
    exit;
}

// Only customers can check availability
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'CUSTOMER'
) {
    respond(false, 'Please login to check availability.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request.');
}

$photographer_id = filter_input(INPUT_POST, 'photographer_id', FILTER_VALIDATE_INT);
$package_id = filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT);

$booking_date = trim($_POST['booking_date'] ?? '');
$start_time = trim($_POST['start_time'] ?? '');

$dateObject = DateTime::createFromFormat('!Y-m-d', $booking_date);

// Validate inputs
if (
    !$photographer_id ||
    !$package_id ||
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $booking_date ||
    $booking_date < date('Y-m-d') ||
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start_time)
) {
    respond(false, 'Please select valid booking details.');
}

// Check photographer
$stmt = $conn->prepare(
    "SELECT photographer_id
     FROM photographers
     WHERE photographer_id = ?
       AND is_available = 1"
);

$stmt->bind_param("i", $photographer_id);
$stmt->execute();

$photographer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$photographer) {
    respond(false, 'This photographer is currently unavailable.');
}

// Get package duration
$stmt = $conn->prepare(
    "SELECT duration_hours
     FROM packages
     WHERE package_id = ?"
);

$stmt->bind_param("i", $package_id);
$stmt->execute();

$package = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$package || (int)$package['duration_hours'] <= 0) {
    respond(false, 'Invalid photography package.');
}

$duration = (int)$package['duration_hours'];

// Check overlapping bookings
$stmt = $conn->prepare(
    "SELECT b.booking_id
     FROM bookings b

     JOIN packages existing_package
       ON b.package_id = existing_package.package_id

     WHERE b.photographer_id = ?
       AND b.booking_date = ?
       AND b.booking_status IN ('PENDING', 'CONFIRMED')

       AND TIMESTAMP(b.booking_date, b.start_time)
           < DATE_ADD(TIMESTAMP(?, ?), INTERVAL ? HOUR)

       AND DATE_ADD(
           TIMESTAMP(b.booking_date, b.start_time),
           INTERVAL existing_package.duration_hours HOUR
       ) > TIMESTAMP(?, ?)

     LIMIT 1"
);

$stmt->bind_param(
    "isssiss",
    $photographer_id,
    $booking_date,
    $booking_date,
    $start_time,
    $duration,
    $booking_date,
    $start_time
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {

    $stmt->close();
    $conn->close();

    respond(
        false,
        'Sorry! This photographer is already booked during this time.'
    );

} else {

    $stmt->close();
    $conn->close();

    respond(
        true,
        'Great! This photographer is available for your selected date and time.'
    );

}
?>

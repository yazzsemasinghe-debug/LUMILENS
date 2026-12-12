
<?php
session_start();
require_once "db.php";

// Only logged-in customers
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "CUSTOMER"
) {
    header("Location: login.php");
    exit();
}

// Only POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: my_bookings.php");
    exit();
}

$customerId = (int) $_SESSION["user_id"];
$bookingId = filter_input(INPUT_POST, "booking_id", FILTER_VALIDATE_INT);
$csrfToken = $_POST["csrf_token"] ?? "";

// Validate booking ID and CSRF token
if (
    !$bookingId ||
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrfToken)
) {
    header("Location: my_bookings.php?cancel=error");
    exit();
}

// Cancel only this customer's PENDING booking
$stmt = $conn->prepare(
    "UPDATE bookings
     SET booking_status = 'CANCELLED'
     WHERE booking_id = ?
       AND customer_id = ?
       AND booking_status = 'PENDING'"
);

$stmt->bind_param("ii", $bookingId, $customerId);
$stmt->execute();

if ($stmt->affected_rows === 1) {
    $stmt->close();
    $conn->close();

    header("Location: my_bookings.php?cancel=success");
    exit();
}

$stmt->close();
$conn->close();

header("Location: my_bookings.php?cancel=error");
exit();
?>

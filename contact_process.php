
<?php

require_once "db.php";

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php#contact");
    exit;
}

// Get form data
$name = trim($_POST["name"] ?? "");
$email = trim($_POST["email"] ?? "");
$subject = trim($_POST["subject"] ?? "");
$message = trim($_POST["message"] ?? "");

// Validate form data
if (
    $name === "" ||
    $email === "" ||
    $subject === "" ||
    $message === "" ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    header("Location: index.php?contact=error#contact");
    exit;
}

// Insert data into database
$sql = "INSERT INTO contact_messages
        (name, email, subject, message)
        VALUES (?, ?, ?, ?)";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    header("Location: index.php?contact=error#contact");
    exit;
}

$stmt->bind_param(
    "ssss",
    $name,
    $email,
    $subject,
    $message
);

// Execute query
if ($stmt->execute()) {

    $stmt->close();
    $conn->close();

    header("Location: index.php?contact=success#contact");
    exit;

} else {

    $stmt->close();
    $conn->close();

    header("Location: index.php?contact=error#contact");
    exit;
}

?>

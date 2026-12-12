
<?php
session_start();
require_once "db.php";

if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "CUSTOMER"
) {
    header("Location: login.php");
    exit();
}

$customerId = (int)$_SESSION["user_id"];

if (empty($_SESSION["review_csrf"])) {
    $_SESSION["review_csrf"] = bin2hex(random_bytes(32));
}

$bookingId = filter_input(INPUT_GET, "booking_id", FILTER_VALIDATE_INT);

if (!$bookingId) {
    header("Location: my_bookings.php");
    exit();
}

$error = "";
$rating = 5;
$comment = "";

// Verify booking belongs to customer and is completed
$stmt = $conn->prepare(
    "SELECT b.booking_id, b.booking_status,
            b.photographer_id, p.package_name,
            u.full_name AS photographer_name
     FROM bookings b
     INNER JOIN packages p ON b.package_id = p.package_id
     INNER JOIN photographers ph ON b.photographer_id = ph.photographer_id
     INNER JOIN users u ON ph.user_id = u.user_id
     WHERE b.booking_id = ?
       AND b.customer_id = ?
     LIMIT 1"
);

$stmt->bind_param("ii", $bookingId, $customerId);
$stmt->execute();

$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (
    !$booking ||
    $booking["booking_status"] !== "COMPLETED"
) {
    header("Location: my_bookings.php");
    exit();
}

// Check existing review
$stmt = $conn->prepare(
    "SELECT review_id FROM reviews
     WHERE booking_id = ? AND customer_id = ?
     LIMIT 1"
);

$stmt->bind_param("ii", $bookingId, $customerId);
$stmt->execute();

$existingReview = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existingReview) {
    header("Location: my_bookings.php");
    exit();
}

// Submit review
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $rating = filter_input(INPUT_POST, "rating", FILTER_VALIDATE_INT);
    $comment = trim($_POST["comment"] ?? "");
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["review_csrf"]) ||
        !hash_equals($_SESSION["review_csrf"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh and try again.";

    } elseif (!$rating || $rating < 1 || $rating > 5) {
        $error = "Please select a rating between 1 and 5.";

    } elseif (strlen($comment) < 5 || strlen($comment) > 2000) {
        $error = "Your review must contain between 5 and 2000 characters.";

    } else {

        // Check again before inserting
        $check = $conn->prepare(
            "SELECT review_id FROM reviews
             WHERE booking_id = ? AND customer_id = ?
             LIMIT 1"
        );

        $check->bind_param("ii", $bookingId, $customerId);
        $check->execute();

        $alreadyReviewed = $check->get_result()->fetch_assoc();
        $check->close();

        if ($alreadyReviewed) {
            header("Location: my_bookings.php");
            exit();
        }

        $photographerId = (int)$booking["photographer_id"];

        $insert = $conn->prepare(
            "INSERT INTO reviews
             (booking_id, customer_id, photographer_id, rating, comment)
             VALUES (?, ?, ?, ?, ?)"
        );

        $insert->bind_param(
            "iiiis",
            $bookingId,
            $customerId,
            $photographerId,
            $rating,
            $comment
        );

        if ($insert->execute()) {
            $insert->close();
            $conn->close();

            unset($_SESSION["review_csrf"]);

            header("Location: my_bookings.php?review=success");
            exit();

        } else {
            $error = "Unable to save your review. Please try again.";
            $insert->close();
        }
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Write a Review | LUMILENS</title>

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

.container {
    width: 90%;
    max-width: 700px;
    margin: 55px auto;
}

h1 {
    font-family: 'Playfair Display', serif;
    color: #d6b77b;
    font-size: 36px;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

.review-card {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 30px;
}

.booking-info {
    border-bottom: 1px solid #39343a;
    padding-bottom: 22px;
    margin-bottom: 25px;
}

.booking-info p {
    margin-top: 8px;
    color: #ddd;
}

.booking-info strong {
    color: #d6b77b;
}

label {
    display: block;
    color: #d6b77b;
    font-size: 13px;
    margin-bottom: 12px;
}

.rating-options {
    display: flex;
    gap: 12px;
    margin-bottom: 28px;
    flex-wrap: wrap;
}

.rating-options label {
    margin: 0;
    cursor: pointer;
}

.rating-options input {
    display: none;
}

.rating-options span {
    display: block;
    border: 1px solid #665638;
    border-radius: 8px;
    padding: 12px 16px;
    color: #d6b77b;
    transition: .2s;
}

.rating-options input:checked + span {
    background: #d6b77b;
    color: #111;
}

textarea {
    width: 100%;
    min-height: 150px;
    resize: vertical;
    padding: 15px;
    background: #101014;
    color: white;
    border: 1px solid #665638;
    border-radius: 7px;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
    outline: none;
}

textarea:focus {
    border-color: #d6b77b;
}

.submit-btn {
    margin-top: 22px;
    background: #d6b77b;
    color: #111;
    border: none;
    padding: 13px 25px;
    border-radius: 6px;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
    cursor: pointer;
}

.submit-btn:hover {
    background: #f0d69f;
}

.error {
    background: #512626;
    border: 1px solid #a34c4c;
    color: #ffaaaa;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.back-link {
    display: inline-block;
    margin-top: 22px;
    color: #d6b77b;
    text-decoration: none;
}

</style>
</head>

<body>

<header>
    <div class="logo">LUMILENS</div>
    <a href="my_bookings.php">← My Bookings</a>
</header>

<div class="container">

    <h1>Share Your Experience</h1>

    <p class="subtitle">
        Your feedback helps us improve our photography services.
    </p>

    <div class="review-card">

        <div class="booking-info">

            <p>
                <strong>Booking ID:</strong>
                #<?= (int)$booking["booking_id"] ?>
            </p>

            <p>
                <strong>Package:</strong>
                <?= e($booking["package_name"]) ?>
            </p>

            <p>
                <strong>Photographer:</strong>
                <?= e($booking["photographer_name"]) ?>
            </p>

        </div>

        <?php if ($error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["review_csrf"]) ?>"
            >

            <label>YOUR RATING</label>

            <div class="rating-options">

                <?php for ($i = 1; $i <= 5; $i++): ?>

                    <label>
                        <input
                            type="radio"
                            name="rating"
                            value="<?= $i ?>"
                            <?= ((int)$rating === $i) ? "checked" : "" ?>
                            required
                        >

                        <span><?= $i ?> ★</span>
                    </label>

                <?php endfor; ?>

            </div>

            <label for="comment">YOUR FEEDBACK</label>

            <textarea
                id="comment"
                name="comment"
                minlength="5"
                maxlength="2000"
                placeholder="Tell us about your photography experience..."
                required
            ><?= e($comment) ?></textarea>

            <button type="submit" class="submit-btn">
                Submit Review
            </button>

        </form>

    </div>

    <a href="my_bookings.php" class="back-link">
        ← Back to My Bookings
    </a>

</div>

</body>
</html>

<?php
$conn->close();
?>

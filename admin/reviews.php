
<?php
session_start();
require_once "../db.php";

// Admin login check
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

// CSRF token
if (empty($_SESSION["reviews_csrf"])) {
    $_SESSION["reviews_csrf"] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Delete review
if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "delete") {

    $reviewId = filter_input(INPUT_POST, "review_id", FILTER_VALIDATE_INT);
    $token = $_POST["csrf_token"] ?? "";

    if (
        $reviewId &&
        hash_equals($_SESSION["reviews_csrf"], $token)
    ) {
        $deleteStmt = $conn->prepare(
            "DELETE FROM reviews WHERE review_id = ?"
        );

        $deleteStmt->bind_param("i", $reviewId);
        $deleteStmt->execute();

        if ($deleteStmt->affected_rows === 1) {
            $message = "Review deleted successfully!";
            $messageType = "success";
        } else {
            $message = "Review could not be deleted.";
            $messageType = "error";
        }

        $deleteStmt->close();
    } else {
        $message = "Invalid request. Please try again.";
        $messageType = "error";
    }
}

// Get reviews
$sql = "SELECT
            r.review_id,
            r.booking_id,
            r.rating,
            r.comment,
            r.created_at,
            customer.full_name AS customer_name,
            photographer_user.full_name AS photographer_name,
            p.package_name
        FROM reviews r
        INNER JOIN users customer
            ON r.customer_id = customer.user_id
        INNER JOIN photographers ph
            ON r.photographer_id = ph.photographer_id
        INNER JOIN users photographer_user
            ON ph.user_id = photographer_user.user_id
        INNER JOIN bookings b
            ON r.booking_id = b.booking_id
        INNER JOIN packages p
            ON b.package_id = p.package_id
        ORDER BY r.created_at DESC";

$result = $conn->query($sql);

$totalReviews = $result ? $result->num_rows : 0;

// Average rating
$ratingResult = $conn->query(
    "SELECT AVG(rating) AS average_rating FROM reviews"
);

$averageRating = 0;

if ($ratingResult) {
    $ratingData = $ratingResult->fetch_assoc();
    $averageRating = (float)($ratingData["average_rating"] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Reviews | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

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
    border-bottom: 1px solid #665638;
    padding: 20px 5%;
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
    max-width: 1350px;
    margin: 45px auto;
}

h1 {
    color: #d6b77b;
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

.summary {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 30px;
}

.summary-card {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 22px;
    min-width: 220px;
}

.summary-card h2 {
    color: #d6b77b;
    font-size: 32px;
}

.summary-card p {
    color: #aaa;
}

.message {
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 25px;
}

.success {
    background: #173e2a;
    color: #8be0a6;
    border: 1px solid #38734d;
}

.error {
    background: #512626;
    color: #ffaaaa;
    border: 1px solid #a34c4c;
}

.review-card {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 22px;
}

.review-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    border-bottom: 1px solid #38343a;
    padding-bottom: 18px;
    margin-bottom: 20px;
}

.review-top h2 {
    color: #d6b77b;
    font-size: 21px;
}

.rating {
    color: #e2bd71;
    font-size: 20px;
    letter-spacing: 3px;
}

.details {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.detail label {
    display: block;
    color: #c7aa73;
    font-size: 12px;
    letter-spacing: 1px;
    margin-bottom: 7px;
}

.detail p {
    color: #eee;
    overflow-wrap: anywhere;
}

.comment {
    margin-top: 22px;
    padding: 18px;
    background: #101014;
    border-radius: 8px;
    border-left: 3px solid #d6b77b;
}

.comment label {
    display: block;
    color: #c7aa73;
    font-size: 12px;
    margin-bottom: 8px;
}

.comment p {
    color: #ddd;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.delete-btn {
    margin-top: 20px;
    padding: 11px 20px;
    background: #512626;
    color: #ffaaaa;
    border: 1px solid #a34c4c;
    border-radius: 6px;
    cursor: pointer;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
}

.delete-btn:hover {
    background: #743333;
}

.empty {
    background: #17171d;
    border: 1px solid #665638;
    border-radius: 12px;
    padding: 50px 20px;
    text-align: center;
    color: #aaa;
}

@media(max-width: 750px) {
    .details {
        grid-template-columns: 1fr 1fr;
    }

    h1 {
        font-size: 30px;
    }
}

@media(max-width: 480px) {
    .details {
        grid-template-columns: 1fr;
    }

    .container {
        width: 92%;
    }
}
</style>
</head>

<body>

<header>
    <div class="logo">LUMILENS</div>
    <a href="dashboard.php">← Back to Dashboard</a>
</header>

<div class="container">

    <h1>Customer Reviews</h1>

    <p class="subtitle">
        View and manage customer feedback and photography ratings.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $messageType; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="summary">

        <div class="summary-card">
            <h2><?php echo $totalReviews; ?></h2>
            <p>Total Reviews</p>
        </div>

        <div class="summary-card">
            <h2><?php echo number_format($averageRating, 1); ?> / 5</h2>
            <p>Average Rating</p>
        </div>

    </div>

    <?php if ($result && $totalReviews > 0): ?>

        <?php while ($review = $result->fetch_assoc()): ?>

            <div class="review-card">

                <div class="review-top">

                    <h2>
                        Review #<?php echo (int)$review["review_id"]; ?>
                        – Booking #<?php echo (int)$review["booking_id"]; ?>
                    </h2>

                    <div class="rating">
                        <?php
                        echo str_repeat("★", (int)$review["rating"]);
                        echo str_repeat("☆", 5 - (int)$review["rating"]);
                        ?>
                    </div>

                </div>

                <div class="details">

                    <div class="detail">
                        <label>CUSTOMER</label>
                        <p>
                            <?php echo htmlspecialchars($review["customer_name"]); ?>
                        </p>
                    </div>

                    <div class="detail">
                        <label>PHOTOGRAPHER</label>
                        <p>
                            <?php echo htmlspecialchars($review["photographer_name"]); ?>
                        </p>
                    </div>

                    <div class="detail">
                        <label>PACKAGE</label>
                        <p>
                            <?php echo htmlspecialchars($review["package_name"]); ?>
                        </p>
                    </div>

                    <div class="detail">
                        <label>RATING</label>
                        <p>
                            <?php echo (int)$review["rating"]; ?> / 5
                        </p>
                    </div>

                    <div class="detail">
                        <label>SUBMITTED DATE</label>
                        <p>
                            <?php echo htmlspecialchars($review["created_at"]); ?>
                        </p>
                    </div>

                </div>

                <div class="comment">
                    <label>CUSTOMER COMMENT</label>
                    <p>
                        <?php
                        echo !empty($review["comment"])
                            ? nl2br(htmlspecialchars($review["comment"]))
                            : "No comment provided.";
                        ?>
                    </p>
                </div>

                <form method="POST"
                      action="reviews.php"
                      onsubmit="return confirm('Are you sure you want to delete this review?');">

                    <input type="hidden" name="action" value="delete">

                    <input type="hidden"
                           name="review_id"
                           value="<?php echo (int)$review["review_id"]; ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?php echo htmlspecialchars($_SESSION["reviews_csrf"]); ?>">

                    <button type="submit" class="delete-btn">
                        Delete Review
                    </button>

                </form>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h2>No Reviews Available</h2>
            <p>Customer reviews will appear here after submission.</p>
        </div>

    <?php endif; ?>

</div>

</body>
</html>

<?php
$conn->close();
?>

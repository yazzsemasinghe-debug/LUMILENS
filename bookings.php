
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";


// Update booking status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    $bookingId = (int)($_POST["booking_id"] ?? 0);
    $status = $_POST["status"] ?? "";

    $allowedStatuses = [
        "PENDING",
        "CONFIRMED",
        "COMPLETED",
        "CANCELLED"
    ];

    if ($bookingId > 0 && in_array($status, $allowedStatuses, true)) {

        $stmt = $conn->prepare(
            "UPDATE bookings
             SET booking_status = ?
             WHERE booking_id = ?"
        );

        $stmt->bind_param("si", $status, $bookingId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: bookings.php");
    exit;
}


// Get bookings with customer, photographer and package details
$sql = "
    SELECT
        b.booking_id,
        b.booking_date,
        b.start_time,
        b.event_location,
        b.special_requests,
        b.total_amount,
        b.booking_status,

        u.full_name AS customer_name,
        u.email,
        u.phone,

        p.package_name,

        photographer_user.full_name AS photographer_name

    FROM bookings b

    INNER JOIN users u
        ON b.customer_id = u.user_id

    INNER JOIN packages p
        ON b.package_id = p.package_id

    LEFT JOIN photographers ph
        ON b.photographer_id = ph.photographer_id

    LEFT JOIN users photographer_user
        ON ph.user_id = photographer_user.user_id

    ORDER BY b.created_at DESC
";

$result = $conn->query($sql);


function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | Bookings</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;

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
    font-size: 25px;
    font-weight: bold;
    letter-spacing: 4px;
}

.back {
    color: #d2b477;
    text-decoration: none;
}

main {
    padding: 45px 7%;
}

h1 {
    font-size: 34px;
    margin-bottom: 10px;
}

.subtitle {
    color: #bbb;
    margin-bottom: 30px;
}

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
    min-width: 1250px;
}

th, td {
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #444;
}

th {
    color: #d2b477;
    font-size: 14px;
}

td {
    color: #ddd;
    font-size: 14px;
}

tr:hover {
    background: rgba(210,180,119,.07);
}

.photographer-name {
    color: #d2b477;
    font-weight: bold;
}

.not-assigned {
    color: #aaa;
    font-style: italic;
}

select {
    padding: 9px;
    border-radius: 5px;

    background: #252525;
    color: white;

    border: 1px solid #b89b62;
}

button {
    padding: 9px 13px;

    background: #b89b62;
    color: #111;

    border: none;
    border-radius: 5px;

    cursor: pointer;
    font-weight: bold;
}

button:hover {
    background: #e0c58f;
}

.status {
    font-weight: bold;
    color: #d2b477;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #bbb;
}

@media(max-width: 600px) {

    main {
        padding: 30px 15px;
    }

    h1 {
        font-size: 27px;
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

    <h1>Bookings Management</h1>

    <p class="subtitle">
        View and manage customer photography bookings.
    </p>


    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Photographer</th>
                    <th>Package</th>
                    <th>Event Date</th>
                    <th>Time</th>
                    <th>Location</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Update</th>
                </tr>

            </thead>


            <tbody>

            <?php if ($result && $result->num_rows > 0): ?>

                <?php while ($booking = $result->fetch_assoc()): ?>

                <tr>

                    <td>
                        <?= e($booking["booking_id"]) ?>
                    </td>

                    <td>
                        <?= e($booking["customer_name"]) ?>
                    </td>

                    <td>
                        <?= e($booking["email"]) ?>
                    </td>

                    <td>
                        <?= e($booking["phone"]) ?>
                    </td>


                    <!-- Photographer Name -->

                    <td>

                        <?php if (!empty($booking["photographer_name"])): ?>

                            <span class="photographer-name">
                                <?= e($booking["photographer_name"]) ?>
                            </span>

                        <?php else: ?>

                            <span class="not-assigned">
                                Not Assigned
                            </span>

                        <?php endif; ?>

                    </td>


                    <td>
                        <?= e($booking["package_name"]) ?>
                    </td>

                    <td>
                        <?= e($booking["booking_date"]) ?>
                    </td>

                    <td>
                        <?= e($booking["start_time"]) ?>
                    </td>

                    <td>
                        <?= e($booking["event_location"]) ?>
                    </td>

                    <td>
                        Rs. <?= number_format((float)$booking["total_amount"], 2) ?>
                    </td>

                    <td class="status">
                        <?= e($booking["booking_status"]) ?>
                    </td>


                    <!-- Update Booking Status -->

                    <td>

                        <form method="POST" action="bookings.php">

                            <input
                                type="hidden"
                                name="booking_id"
                                value="<?= e($booking["booking_id"]) ?>"
                            >

                            <select name="status">

                                <?php
                                $statuses = [
                                    "PENDING",
                                    "CONFIRMED",
                                    "COMPLETED",
                                    "CANCELLED"
                                ];

                                foreach ($statuses as $status):
                                ?>

                                    <option
                                        value="<?= e($status) ?>"
                                        <?= $booking["booking_status"] === $status ? "selected" : "" ?>
                                    >
                                        <?= e($status) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button
                                type="submit"
                                name="update_status"
                            >
                                Update
                            </button>

                        </form>

                    </td>

                </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="12" class="empty">
                        No bookings available yet.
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


<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";

$message = "";

// DELETE MESSAGE
if (isset($_POST["delete_message"])) {

    $id = (int) $_POST["message_id"];

    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM contact_messages WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        header("Location: messages.php?success=deleted");
        exit;
    } else {
        $message = "Unable to delete message.";
    }
}

// GET ALL MESSAGES
$sql = "SELECT * FROM contact_messages ORDER BY created_at DESC";
$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Database Error: " . mysqli_error($conn));
}

$totalMessages = mysqli_num_rows($result);

$success = $_GET["success"] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Messages Management | LUMILENS</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    background: #101010;
    color: white;
}

header {
    background: #181818;
    padding: 22px 4%;
    border-bottom: 1px solid #b99a62;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d2b477;
    font-size: 27px;
    font-weight: 700;
    letter-spacing: 4px;
}

header a {
    color: #d2b477;
    text-decoration: none;
}

.container {
    padding: 45px 4%;
}

h1 {
    font-size: 35px;
    margin-bottom: 8px;
}

.subtitle {
    color: #bbb;
    margin-bottom: 30px;
}

.summary {
    background: #1b1b1b;
    border: 1px solid #766344;
    border-radius: 12px;
    padding: 22px;
    width: 250px;
    margin-bottom: 30px;
}

.summary h2 {
    color: #d2b477;
    font-size: 30px;
}

.summary p {
    color: #bbb;
}

.panel {
    background: #1b1b1b;
    border: 1px solid #766344;
    border-radius: 14px;
    padding: 25px;
}

.panel h2 {
    color: #d2b477;
    margin-bottom: 20px;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

th {
    text-align: left;
    color: #d2b477;
    padding: 16px 12px;
    border-bottom: 1px solid #444;
}

td {
    padding: 18px 12px;
    border-bottom: 1px solid #444;
    vertical-align: top;
}

.message-content {
    max-width: 350px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    color: #ccc;
}

.delete-btn {
    background: #742d2d;
    color: white;
    border: none;
    padding: 10px 16px;
    border-radius: 5px;
    cursor: pointer;
    font-family: inherit;
    font-weight: 600;
}

.delete-btn:hover {
    background: #963b3b;
}

.alert {
    padding: 14px;
    background: #253b2a;
    color: #bce5c3;
    border-radius: 6px;
    margin-bottom: 20px;
}

.error {
    background: #482525;
    color: #ffcaca;
}

.empty {
    text-align: center;
    color: #aaa;
    padding: 30px;
}

@media(max-width: 600px) {
    .container {
        padding: 30px 4%;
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
    <a href="dashboard.php">← Dashboard</a>
</header>

<div class="container">

    <h1>Messages Management</h1>

    <p class="subtitle">
        View and manage customer inquiries and contact messages.
    </p>

    <?php if ($success === "deleted"): ?>
        <div class="alert">
            Message deleted successfully!
        </div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="alert error">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        <h2><?php echo $totalMessages; ?></h2>
        <p>Total Contact Messages</p>
    </div>

    <div class="panel">

        <h2>Customer Messages</h2>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer Name</th>
                        <th>Email Address</th>
                        <th>Subject</th>
                        <th>Message</th>
                        <th>Received Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalMessages > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <tr>

                            <td>
                                <?php echo (int)$row["id"]; ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row["name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row["email"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row["subject"]); ?>
                            </td>

                            <td class="message-content">
                                <?php echo htmlspecialchars($row["message"]); ?>
                            </td>

                            <td>
                                <?php
                                echo date(
                                    "Y-m-d",
                                    strtotime($row["created_at"])
                                );
                                ?>
                            </td>

                            <td>

                                <form method="POST"
                                onsubmit="return confirm('Are you sure you want to delete this message?');">

                                    <input type="hidden"
                                    name="message_id"
                                    value="<?php echo (int)$row["id"]; ?>">

                                    <button type="submit"
                                    name="delete_message"
                                    class="delete-btn">
                                        Delete
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty">
                            No contact messages found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>

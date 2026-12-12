
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";

// Get all registered customers
$sql = "SELECT user_id, full_name, email, phone, created_at
        FROM users
        WHERE role = 'CUSTOMER'
        ORDER BY user_id DESC";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Database Error: " . mysqli_error($conn));
}

$totalCustomers = mysqli_num_rows($result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers Management | LUMILENS</title>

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
            color: #fff;
            min-height: 100vh;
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
            font-size: 36px;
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

        .table-container {
            background: #1b1b1b;
            border: 1px solid #766344;
            border-radius: 14px;
            padding: 25px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th {
            color: #d2b477;
            text-align: left;
            padding: 18px 15px;
            border-bottom: 1px solid #444;
        }

        td {
            padding: 20px 15px;
            border-bottom: 1px solid #444;
            color: #eee;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .empty {
            text-align: center;
            color: #aaa;
            padding: 35px;
        }

        @media (max-width: 600px) {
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

    <h1>Customers Management</h1>
    <p class="subtitle">View registered customers and their account details.</p>

    <div class="summary">
        <h2><?php echo $totalCustomers; ?></h2>
        <p>Total Registered Customers</p>
    </div>

    <div class="table-container">

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Customer Name</th>
                    <th>Email Address</th>
                    <th>Phone Number</th>
                    <th>Registered Date</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($totalCustomers > 0): ?>

                    <?php while ($customer = mysqli_fetch_assoc($result)): ?>

                        <tr>
                            <td><?php echo htmlspecialchars($customer["user_id"]); ?></td>

                            <td><?php echo htmlspecialchars($customer["full_name"]); ?></td>

                            <td><?php echo htmlspecialchars($customer["email"]); ?></td>

                            <td><?php echo htmlspecialchars($customer["phone"] ?? "N/A"); ?></td>

                            <td><?php echo date("Y-m-d", strtotime($customer["created_at"])); ?></td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No registered customers found.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>
        </table>

    </div>

</div>

</body>
</html>


<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../db.php";

$message = "";

// ADD PACKAGE
if (isset($_POST["add_package"])) {
    $name = trim($_POST["package_name"]);
    $description = trim($_POST["description"]);
    $price = (float) $_POST["price"];
    $duration = (int) $_POST["duration_hours"];
    $services = trim($_POST["included_services"]);

    $stmt = mysqli_prepare($conn,
        "INSERT INTO packages
        (photographer_id, package_name, description, price, duration_hours, included_services)
        VALUES (1, ?, ?, ?, ?, ?)");

    mysqli_stmt_bind_param(
        $stmt, "ssdis",
        $name, $description, $price, $duration, $services
    );

    if (mysqli_stmt_execute($stmt)) {
        header("Location: packages.php?success=added");
        exit;
    }

    $message = "Error adding package.";
}

// UPDATE PACKAGE
if (isset($_POST["update_package"])) {
    $id = (int) $_POST["package_id"];
    $name = trim($_POST["package_name"]);
    $description = trim($_POST["description"]);
    $price = (float) $_POST["price"];
    $duration = (int) $_POST["duration_hours"];
    $services = trim($_POST["included_services"]);

    $stmt = mysqli_prepare($conn,
        "UPDATE packages
         SET package_name=?, description=?, price=?,
             duration_hours=?, included_services=?
         WHERE package_id=?");

    mysqli_stmt_bind_param(
        $stmt, "ssdisi",
        $name, $description, $price, $duration, $services, $id
    );

    if (mysqli_stmt_execute($stmt)) {
        header("Location: packages.php?success=updated");
        exit;
    }

    $message = "Error updating package.";
}

// DELETE PACKAGE
if (isset($_POST["delete_package"])) {
    $id = (int) $_POST["package_id"];

    // Prevent deleting a package already used in a booking
    $check = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM bookings WHERE package_id=?");

    mysqli_stmt_bind_param($check, "i", $id);
    mysqli_stmt_execute($check);
    mysqli_stmt_bind_result($check, $bookingCount);
    mysqli_stmt_fetch($check);
    mysqli_stmt_close($check);

    if ($bookingCount > 0) {
        $message = "This package cannot be deleted because it has existing bookings.";
    } else {
        $stmt = mysqli_prepare($conn,
            "DELETE FROM packages WHERE package_id=?");

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            header("Location: packages.php?success=deleted");
            exit;
        }

        $message = "Error deleting package.";
    }
}

// GET PACKAGE FOR EDITING
$editPackage = null;

if (isset($_GET["edit"])) {
    $id = (int) $_GET["edit"];

    $stmt = mysqli_prepare($conn,
        "SELECT * FROM packages WHERE package_id=?");

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $resultEdit = mysqli_stmt_get_result($stmt);
    $editPackage = mysqli_fetch_assoc($resultEdit);
}

// GET ALL PACKAGES
$result = mysqli_query($conn,
    "SELECT * FROM packages ORDER BY package_id DESC");

if (!$result) {
    die("Database Error: " . mysqli_error($conn));
}

$totalPackages = mysqli_num_rows($result);

$success = $_GET["success"] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Packages Management | LUMILENS</title>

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
    padding: 40px 4%;
}

h1 {
    font-size: 35px;
    margin-bottom: 8px;
}

.subtitle {
    color: #bbb;
    margin-bottom: 25px;
}

.summary {
    background: #1b1b1b;
    border: 1px solid #766344;
    border-radius: 12px;
    padding: 20px;
    width: 240px;
    margin-bottom: 25px;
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
    margin-bottom: 30px;
}

.panel h2 {
    color: #d2b477;
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    color: #d2b477;
    font-size: 13px;
    font-weight: 600;
}

input, textarea {
    width: 100%;
    padding: 13px;
    background: #101014;
    border: 1px solid #444;
    border-radius: 6px;
    color: white;
    font-family: inherit;
}

textarea {
    resize: vertical;
    min-height: 85px;
}

button {
    border: none;
    cursor: pointer;
    font-family: inherit;
    font-weight: 600;
    border-radius: 5px;
    padding: 11px 18px;
}

.gold-btn {
    background: #c5a56b;
    color: #111;
    margin-top: 18px;
}

.edit-btn {
    background: #c5a56b;
    color: #111;
}

.delete-btn {
    background: #742d2d;
    color: white;
}

.cancel-btn {
    color: #d2b477;
    text-decoration: none;
    margin-left: 15px;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th {
    text-align: left;
    color: #d2b477;
    padding: 15px 12px;
    border-bottom: 1px solid #444;
}

td {
    padding: 17px 12px;
    border-bottom: 1px solid #444;
}

.actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.actions form {
    display: inline;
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

.price {
    color: #d2b477;
    font-weight: 600;
}

@media(max-width: 650px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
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

    <h1>Packages Management</h1>
    <p class="subtitle">Create and manage photography packages.</p>

    <?php if ($success): ?>
        <div class="alert">
            <?php
            if ($success === "added") echo "Package added successfully!";
            elseif ($success === "updated") echo "Package updated successfully!";
            elseif ($success === "deleted") echo "Package deleted successfully!";
            ?>
        </div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="alert error">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        <h2><?php echo $totalPackages; ?></h2>
        <p>Total Photography Packages</p>
    </div>

    <div class="panel">

        <h2>
            <?php echo $editPackage ? "Edit Package" : "Add New Package"; ?>
        </h2>

        <form method="POST">

            <?php if ($editPackage): ?>
                <input type="hidden" name="package_id"
                value="<?php echo (int)$editPackage["package_id"]; ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">
                    <label>Package Name</label>
                    <input type="text" name="package_name"
                    required maxlength="150"
                    value="<?php echo htmlspecialchars($editPackage["package_name"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Price (LKR)</label>
                    <input type="number" name="price"
                    required min="0" step="0.01"
                    value="<?php echo htmlspecialchars($editPackage["price"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Duration (Hours)</label>
                    <input type="number" name="duration_hours"
                    min="1" required
                    value="<?php echo htmlspecialchars($editPackage["duration_hours"] ?? ""); ?>">
                </div>

                <div class="form-group full">
                    <label>Description</label>
                    <textarea name="description"><?php
                    echo htmlspecialchars($editPackage["description"] ?? "");
                    ?></textarea>
                </div>

                <div class="form-group full">
                    <label>Included Services</label>
                    <textarea name="included_services"><?php
                    echo htmlspecialchars($editPackage["included_services"] ?? "");
                    ?></textarea>
                </div>

            </div>

            <?php if ($editPackage): ?>

                <button type="submit" name="update_package" class="gold-btn">
                    Update Package
                </button>

                <a href="packages.php" class="cancel-btn">Cancel</a>

            <?php else: ?>

                <button type="submit" name="add_package" class="gold-btn">
                    + Add Package
                </button>

            <?php endif; ?>

        </form>

    </div>

    <div class="panel">

        <h2>All Photography Packages</h2>

        <div class="table-container">

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Package Name</th>
                        <th>Price</th>
                        <th>Duration</th>
                        <th>Description</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalPackages > 0): ?>

                    <?php while ($package = mysqli_fetch_assoc($result)): ?>

                        <tr>
                            <td><?php echo (int)$package["package_id"]; ?></td>

                            <td><?php echo htmlspecialchars($package["package_name"]); ?></td>

                            <td class="price">
                                Rs. <?php echo number_format((float)$package["price"], 2); ?>
                            </td>

                            <td><?php echo (int)$package["duration_hours"]; ?> Hours</td>

                            <td><?php echo htmlspecialchars($package["description"] ?? ""); ?></td>

                            <td>
                                <div class="actions">

                                    <a href="packages.php?edit=<?php echo (int)$package["package_id"]; ?>">
                                        <button type="button" class="edit-btn">Edit</button>
                                    </a>

                                    <form method="POST"
                                    onsubmit="return confirm('Are you sure you want to delete this package?');">

                                        <input type="hidden" name="package_id"
                                        value="<?php echo (int)$package["package_id"]; ?>">

                                        <button type="submit" name="delete_package"
                                        class="delete-btn">
                                            Delete
                                        </button>

                                    </form>

                                </div>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6">No packages found.</td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

    </div>

</div>

</body>
</html>

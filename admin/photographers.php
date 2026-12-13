
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$message = '';
$error = '';

/* SPECIALIZATION OPTIONS */
$specializations = [
    'Wedding Photography',
    'Portrait Photography',
    'Event Photography',
    'Nature Photography',
    'Fashion Photography',
    'Product Photography',
    'Food Photography',
    'Travel Photography',
    'Wildlife Photography',
    'Sports Photography',
    'Concert Photography',
    'Commercial Photography'
];

/* HOURLY RATE OPTIONS */
$rates = [2500, 3500, 5000, 7500, 10000, 15000];

/* ADD PHOTOGRAPHER */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_photographer'])) {

    $name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $specialization = trim($_POST['specialization']);
    $location = trim($_POST['location']);
    $experience = (int) $_POST['experience_years'];

    // FIX: Convert hourly rate to integer
    $hourlyRate = (int) $_POST['hourly_rate'];

    $bio = trim($_POST['bio']);

    if (
        $name === '' || $email === '' || $password === '' ||
        $specialization === '' || $location === '' ||
        $experience < 0 || !in_array($hourlyRate, $rates, true)
    ) {
        $error = "Please complete all required fields correctly.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } else {

        $check = $conn->prepare(
            "SELECT user_id FROM users WHERE email = ?"
        );
        $check->bind_param("s", $email);
        $check->execute();

        $exists = $check->get_result()->num_rows > 0;
        $check->close();

        if ($exists) {
            $error = "This email address is already registered.";
        } else {

            $conn->begin_transaction();

            try {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $role = "PHOTOGRAPHER";

                $userStmt = $conn->prepare(
                    "INSERT INTO users
                    (full_name, email, password, phone, role)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $userStmt->bind_param(
                    "sssss",
                    $name,
                    $email,
                    $hashedPassword,
                    $phone,
                    $role
                );

                $userStmt->execute();
                $userId = $conn->insert_id;
                $userStmt->close();

                $photoStmt = $conn->prepare(
                    "INSERT INTO photographers
                    (user_id, bio, experience_years, location,
                     specialization, hourly_rate, is_available)
                    VALUES (?, ?, ?, ?, ?, ?, 1)"
                );

                $photoStmt->bind_param(
                    "isissd",
                    $userId,
                    $bio,
                    $experience,
                    $location,
                    $specialization,
                    $hourlyRate
                );

                $photoStmt->execute();
                $photoStmt->close();

                $conn->commit();
                $message = "Photographer added successfully!";

            } catch (Throwable $e) {
                $conn->rollback();
                $error = "Unable to add photographer. Please check the database details.";
            }
        }
    }
}

/* UPDATE PHOTOGRAPHER */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_photographer'])) {

    $photographerId = (int) $_POST['photographer_id'];
    $userId = (int) $_POST['user_id'];

    $name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $specialization = trim($_POST['specialization']);
    $location = trim($_POST['location']);
    $experience = (int) $_POST['experience_years'];

    // FIX: Convert hourly rate to integer
    $hourlyRate = (int) $_POST['hourly_rate'];

    $bio = trim($_POST['bio']);

    if (
        $name === '' || $email === '' ||
        $specialization === '' || $location === '' ||
        $experience < 0 || !in_array($hourlyRate, $rates, true)
    ) {
        $error = "Please enter valid photographer details.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {

        $check = $conn->prepare(
            "SELECT user_id FROM users
             WHERE email = ? AND user_id != ?"
        );

        $check->bind_param("si", $email, $userId);
        $check->execute();

        $exists = $check->get_result()->num_rows > 0;
        $check->close();

        if ($exists) {
            $error = "This email address is already used by another account.";
        } else {

            $conn->begin_transaction();

            try {
                $userStmt = $conn->prepare(
                    "UPDATE users
                     SET full_name = ?, email = ?, phone = ?
                     WHERE user_id = ? AND role = 'PHOTOGRAPHER'"
                );

                $userStmt->bind_param(
                    "sssi",
                    $name,
                    $email,
                    $phone,
                    $userId
                );

                $userStmt->execute();
                $userStmt->close();

                $photoStmt = $conn->prepare(
                    "UPDATE photographers
                     SET bio = ?, experience_years = ?, location = ?,
                         specialization = ?, hourly_rate = ?
                     WHERE photographer_id = ? AND user_id = ?"
                );

                $photoStmt->bind_param(
                    "sissdii",
                    $bio,
                    $experience,
                    $location,
                    $specialization,
                    $hourlyRate,
                    $photographerId,
                    $userId
                );

                $photoStmt->execute();
                $photoStmt->close();

                $conn->commit();
                $message = "Photographer details updated successfully!";

            } catch (Throwable $e) {
                $conn->rollback();
                $error = "Unable to update photographer details.";
            }
        }
    }
}

/* CHANGE AVAILABILITY */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_photographer'])) {

    $photographerId = (int) $_POST['photographer_id'];
    $newStatus = (int) $_POST['new_status'];

    if (in_array($newStatus, [0, 1], true)) {

        $stmt = $conn->prepare(
            "UPDATE photographers
             SET is_available = ?
             WHERE photographer_id = ?"
        );

        $stmt->bind_param("ii", $newStatus, $photographerId);
        $stmt->execute();
        $stmt->close();

        $message = $newStatus
            ? "Photographer activated successfully!"
            : "Photographer deactivated successfully!";
    }
}

/* GET PHOTOGRAPHER FOR EDIT */
$editPhotographer = null;

if (isset($_GET['edit'])) {

    $editId = (int) $_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT p.*, u.full_name, u.email, u.phone
         FROM photographers p
         JOIN users u ON p.user_id = u.user_id
         WHERE p.photographer_id = ?
           AND u.role = 'PHOTOGRAPHER'"
    );

    $stmt->bind_param("i", $editId);
    $stmt->execute();

    $editPhotographer = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

/* GET ALL PHOTOGRAPHERS */
$photographers = $conn->query(
    "SELECT p.*, u.full_name, u.email, u.phone
     FROM photographers p
     JOIN users u ON p.user_id = u.user_id
     WHERE u.role = 'PHOTOGRAPHER'
     ORDER BY p.photographer_id DESC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>LUMILENS | Photographer Management</title>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    background: #0b0d16;
    color: white;
    font-family: 'Poppins', sans-serif;
    min-height: 100vh;
}

header {
    padding: 22px 7%;
    background: #17171d;
    border-bottom: 1px solid #b89b62;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #d2b477;
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    letter-spacing: 4px;
    font-weight: bold;
}

.back-btn {
    color: #111;
    background: #d2b477;
    padding: 10px 20px;
    text-decoration: none;
    border-radius: 5px;
    font-size: 13px;
    font-weight: 600;
}

main {
    padding: 45px 7%;
}

h1, h2 {
    font-family: 'Playfair Display', serif;
}

h1 {
    font-size: 38px;
    margin-bottom: 10px;
}

.subtitle {
    color: #aaa;
    margin-bottom: 30px;
}

.panel {
    background: #17171d;
    border: 1px solid rgba(210,180,119,.4);
    border-radius: 10px;
    padding: 28px;
    margin-bottom: 30px;
}

.panel h2 {
    color: #d2b477;
    margin-bottom: 25px;
    font-size: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.field label {
    color: #d2b477;
    font-size: 12px;
    letter-spacing: 1px;
}

.field input,
.field textarea,
.field select {
    width: 100%;
    padding: 13px;
    border-radius: 5px;
    border: 1px solid #444;
    background: #0b0d16;
    color: white;
    font-family: inherit;
    font-size: 14px;
}

.field select {
    cursor: pointer;
}

.field select option {
    background: #17171d;
    color: white;
}

.field input:focus,
.field textarea:focus,
.field select:focus {
    outline: none;
    border-color: #d2b477;
}

.field textarea {
    resize: vertical;
}

.full {
    grid-column: 1 / -1;
}

.submit-btn {
    border: none;
    background: #d2b477;
    color: #111;
    padding: 13px 25px;
    border-radius: 5px;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
}

.submit-btn:hover {
    background: #e0c48b;
}

.cancel-btn {
    color: #ccc;
    text-decoration: none;
    margin-left: 15px;
}

.message {
    padding: 14px;
    margin-bottom: 20px;
    border-radius: 5px;
    background: #173b2b;
    color: #9ee6b8;
}

.error {
    padding: 14px;
    margin-bottom: 20px;
    border-radius: 5px;
    background: #461e25;
    color: #ffb5b5;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #333;
    font-size: 13px;
}

th {
    color: #d2b477;
    font-weight: 600;
}

td {
    color: #ddd;
}

.status {
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
}

.active {
    background: #173b2b;
    color: #9ee6b8;
}

.inactive {
    background: #462126;
    color: #ffaaaa;
}

.action {
    display: inline-block;
    border: none;
    cursor: pointer;
    text-decoration: none;
    padding: 7px 11px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    margin: 2px;
}

.edit {
    background: #d2b477;
    color: #111;
}

.toggle {
    background: #343b50;
    color: white;
}

@media(max-width: 700px) {

    header {
        padding: 20px;
    }

    main {
        padding: 30px 18px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: 1;
    }

    h1 {
        font-size: 29px;
    }
}

</style>
</head>

<body>

<header>
    <div class="logo">LUMILENS</div>
    <a href="dashboard.php" class="back-btn">← DASHBOARD</a>
</header>

<main>

<h1>Photographer Management</h1>

<p class="subtitle">
    Add, update and manage your photography team.
</p>

<?php if ($message): ?>
    <div class="message">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<!-- ADD / EDIT PHOTOGRAPHER FORM -->

<section class="panel">

    <h2>
        <?= $editPhotographer ? 'Edit Photographer' : 'Add New Photographer' ?>
    </h2>

    <form method="POST"
          action="photographers.php<?= $editPhotographer ? '?edit=' . (int)$editPhotographer['photographer_id'] : '' ?>">

        <?php if ($editPhotographer): ?>

            <input type="hidden" name="photographer_id"
                   value="<?= (int)$editPhotographer['photographer_id'] ?>">

            <input type="hidden" name="user_id"
                   value="<?= (int)$editPhotographer['user_id'] ?>">

        <?php endif; ?>

        <div class="form-grid">

            <div class="field">
                <label>FULL NAME *</label>
                <input type="text"
                       name="full_name"
                       required
                       value="<?= htmlspecialchars($editPhotographer['full_name'] ?? '') ?>">
            </div>

            <div class="field">
                <label>EMAIL ADDRESS *</label>
                <input type="email"
                       name="email"
                       required
                       value="<?= htmlspecialchars($editPhotographer['email'] ?? '') ?>">
            </div>

            <div class="field">
                <label>PHONE NUMBER</label>
                <input type="text"
                       name="phone"
                       value="<?= htmlspecialchars($editPhotographer['phone'] ?? '') ?>">
            </div>

            <?php if (!$editPhotographer): ?>
                <div class="field">
                    <label>LOGIN PASSWORD *</label>
                    <input type="password"
                           name="password"
                           minlength="8"
                           required>
                </div>
            <?php endif; ?>

            <div class="field">
                <label>SPECIALIZATION *</label>

                <select name="specialization" required>
                    <option value="">Select Specialization</option>

                    <?php foreach ($specializations as $spec): ?>
                        <option value="<?= htmlspecialchars($spec) ?>"
                            <?= (($editPhotographer['specialization'] ?? '') === $spec) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($spec) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="field">
                <label>LOCATION *</label>
                <input type="text"
                       name="location"
                       placeholder="Colombo"
                       required
                       value="<?= htmlspecialchars($editPhotographer['location'] ?? '') ?>">
            </div>

            <div class="field">
                <label>EXPERIENCE (YEARS) *</label>

                <select name="experience_years" required>
                    <option value="">Select Experience</option>

                    <?php
                    $experienceOptions = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 15, 20];
                    $currentExperience = (int)($editPhotographer['experience_years'] ?? -1);

                    foreach ($experienceOptions as $years):
                    ?>
                        <option value="<?= $years ?>"
                            <?= $currentExperience === $years ? 'selected' : '' ?>>
                            <?= $years ?> <?= $years === 1 ? 'Year' : 'Years' ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="field">
                <label>HOURLY RATE (LKR) *</label>

                <select name="hourly_rate" required>
                    <option value="">Select Hourly Rate</option>

                    <?php
                    $currentRate = (float)($editPhotographer['hourly_rate'] ?? 0);

                    foreach ($rates as $rate):
                    ?>
                        <option value="<?= $rate ?>"
                            <?= $currentRate == $rate ? 'selected' : '' ?>>
                            LKR <?= number_format($rate, 2) ?>
                        </option>
                    <?php endforeach; ?>

                    <?php if ($editPhotographer && !in_array($currentRate, $rates)): ?>
                        <option value="<?= $currentRate ?>" selected>
                            LKR <?= number_format($currentRate, 2) ?>
                        </option>
                    <?php endif; ?>

                </select>
            </div>

            <div class="field full">
                <label>PHOTOGRAPHER BIO</label>

                <textarea name="bio"
                          rows="4"
                          placeholder="Write about the photographer..."><?= htmlspecialchars($editPhotographer['bio'] ?? '') ?></textarea>
            </div>

            <div class="full">

                <?php if ($editPhotographer): ?>

                    <button type="submit"
                            name="update_photographer"
                            class="submit-btn">
                        UPDATE PHOTOGRAPHER
                    </button>

                    <a href="photographers.php" class="cancel-btn">
                        Cancel
                    </a>

                <?php else: ?>

                    <button type="submit"
                            name="add_photographer"
                            class="submit-btn">
                        ADD PHOTOGRAPHER
                    </button>

                <?php endif; ?>

            </div>

        </div>

    </form>

</section>

<!-- PHOTOGRAPHER LIST -->

<section class="panel">

    <h2>Our Photographers</h2>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Specialization</th>
                    <th>Location</th>
                    <th>Experience</th>
                    <th>Hourly Rate</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($photographers && $photographers->num_rows > 0): ?>

                <?php while ($p = $photographers->fetch_assoc()): ?>

                    <tr>
                        <td><?= (int)$p['photographer_id'] ?></td>

                        <td>
                            <?= htmlspecialchars($p['full_name']) ?>
                            <br>
                            <small><?= htmlspecialchars($p['email']) ?></small>
                        </td>

                        <td><?= htmlspecialchars($p['specialization']) ?></td>

                        <td><?= htmlspecialchars($p['location']) ?></td>

                        <td><?= (int)$p['experience_years'] ?> years</td>

                        <td>
                            LKR <?= number_format((float)$p['hourly_rate'], 2) ?>
                        </td>

                        <td>
                            <?php if ($p['is_available']): ?>
                                <span class="status active">ACTIVE</span>
                            <?php else: ?>
                                <span class="status inactive">INACTIVE</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <a class="action edit"
                               href="photographers.php?edit=<?= (int)$p['photographer_id'] ?>">
                                EDIT
                            </a>

                            <form method="POST"
                                  action="photographers.php"
                                  style="display:inline;"
                                  onsubmit="return confirm('Change this photographer availability?');">

                                <input type="hidden"
                                       name="photographer_id"
                                       value="<?= (int)$p['photographer_id'] ?>">

                                <input type="hidden"
                                       name="new_status"
                                       value="<?= $p['is_available'] ? 0 : 1 ?>">

                                <button type="submit"
                                        name="toggle_photographer"
                                        class="action toggle">
                                    <?= $p['is_available'] ? 'DEACTIVATE' : 'ACTIVATE' ?>
                                </button>

                            </form>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8">No photographers found.</td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

</main>

</body>
</html>

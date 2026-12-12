
<?php
session_start();

// Remove admin session only
unset($_SESSION['admin_id']);
unset($_SESSION['admin_name']);

// Regenerate session ID without destroying customer session
session_regenerate_id(true);

// Redirect to admin login
header("Location: login.php");
exit();
?>

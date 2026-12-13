
<?php
session_start();

unset(
    $_SESSION["user_id"],
    $_SESSION["full_name"],
    $_SESSION["email"],
    $_SESSION["photographer_id"],
    $_SESSION["role"]
);

session_regenerate_id(true);

header("Location: ../login.php");
exit();
?>

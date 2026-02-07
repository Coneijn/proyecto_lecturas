<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Validación opcional de tiempo de inactividad (30 mins)
if (time() - $_SESSION['last_activity'] > 1800) {
    header("Location: ../logout.php");
    exit;
}
$_SESSION['last_activity'] = time();
?>
<?php
session_start();

// 1. Verificación de sesión existente
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// 2. Timeout de inactividad (30 min)
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    session_unset();
    session_destroy();
    header("Location: ../login.php");
    exit;
}
$_SESSION['last_activity'] = time();

// 3. GENERACIÓN DE TOKEN CSRF (NUEVO)
if (empty($_SESSION['csrf_token'])) {
    // Genera un string aleatorio criptográficamente seguro de 32 bytes (64 caracteres hex)
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
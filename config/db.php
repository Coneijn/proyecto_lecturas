<?php
// Configuración de la base de datos
$db_host = "localhost";
$db_user = "alexisa4_root";
$db_pass = 'O3$in@+wWUq3';
$db_name = "alexisa4_proyecto_lecturas";

try {
    // Establecer conexión con charset utf8mb4 para soportar acentos y caracteres médicos
    $dsn = "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
    
} catch (PDOException $e) {
    // En producción, no deberías mostrar el error detallado, solo un mensaje genérico
    die("Error de conexión a la base de datos: " . $e->getMessage());
}
?>
<?php
// 1. CARGADOR DE VARIABLES DE ENTORNO (.ENV)
// Función ligera para leer el .env sin librerías externas
(function() {
    $path = __DIR__ . '/../.env';
    if (!file_exists($path)) {
        // Si no existe el .env, no detenemos todo, pero las variables estarán vacías.
        // En producción real, a veces las variables se ponen directo en el servidor.
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Ignorar comentarios
        if (strpos(trim($line), '#') === 0) continue;

        // Separar clave=valor
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        // Si no existe en el entorno del servidor, la agregamos
        if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
})();

// 2. CONFIGURACIÓN DE CONEXIÓN
$db_host = $_ENV['DB_HOST'] ?? 'localhost';
$db_name = $_ENV['DB_NAME'] ?? '';
$db_user = $_ENV['DB_USER'] ?? '';
$db_pass = $_ENV['DB_PASS'] ?? '';
$charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

try {
    $dsn = "mysql:host=$db_host;dbname=$db_name;charset=$charset";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

} catch (PDOException $e) {
    // Manejo de errores según el entorno
    $debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
    
    if ($debug) {
        die("Error de Conexión: " . $e->getMessage());
    } else {
        // Mensaje genérico para el usuario final (Seguridad por oscuridad)
        error_log("Error DB: " . $e->getMessage()); // Guardar el error real en el log del servidor
        die("<h1>Error del Sistema</h1><p>No se pudo conectar a la base de datos. Por favor notifica al administrador.</p>");
    }
}

// 3. ACTIVAR PROTOCOLO SCOUT (Si existe sesión)
// Solo si hay sesión activa para identificar al usuario "curioso"
if (session_status() === PHP_SESSION_NONE) {
    // A veces db.php se carga antes de session_start, verificamos
    // No iniciamos sesión aquí para no interferir con auth_check,
    // pero si ya hay una cookie de sesión, asumimos que puede haber datos.
}

// Incluimos el scout solo si está definida la constante o la sesión está activa
if (isset($_SESSION['user_id']) && file_exists(__DIR__ . '/../includes/scout.php')) {
    require_once __DIR__ . '/../includes/scout.php';
}
?>
<?php
require_once '../includes/auth_check.php'; 
require_once '../config/db.php';

// 1. Verificación estricta de Rol
if ($_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$tipo_mensaje = ""; // 'success' o 'error'
$errores = [];

// --- LÓGICA CENTRAL DE PROCESAMIENTO (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // A. ESCUDO DE SEGURIDAD CSRF (CRÍTICO)
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("❌ Error de seguridad: La solicitud fue bloqueada por protección CSRF. Recarga la página.");
    }

    // B. LÓGICA: RESTAURAR CONTRASEÑA
    if (isset($_POST['reset_id'])) {
        $id_reset = $_POST['reset_id'];
        
        // Verificamos que sea un profesor para no resetear a otros admins por error
        $stmt = $pdo->prepare("SELECT email FROM usuarios WHERE id = ? AND tipo = 'profesor'");
        $stmt->execute([$id_reset]);
        $user_data = $stmt->fetch();

        if ($user_data) {
            $nueva_pass = substr($user_data['email'], 0, 8); // Pass temporal
            $hash_nuevo = password_hash($nueva_pass, PASSWORD_DEFAULT);
            
            $update = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
            $update->execute([$hash_nuevo, $id_reset]);
            
            $mensaje = "✅ Contraseña restaurada. Nueva clave: <strong>" . htmlspecialchars($nueva_pass) . "</strong>";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "❌ No se encontró el usuario o no es un profesor.";
            $tipo_mensaje = "error";
        }
    }

    // C. LÓGICA: REGISTRO INDIVIDUAL
    if (isset($_POST['registro_individual'])) {
        $nombre = trim($_POST['nombre']);
        $apellido = trim($_POST['apellido']);
        $email = trim($_POST['email']);
        $tipo = $_POST['tipo']; 
        
        if(empty($nombre) || empty($email)) {
            $errores[] = "Nombre y correo son obligatorios.";
        } else {
            $pass_inicial = substr($email, 0, 8);
            $password_hash = password_hash($pass_inicial, PASSWORD_DEFAULT);

            try {
                $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo, nivel_acceso) VALUES (?, ?, ?, ?, ?, ?)");
                $nivel = ($tipo === 'admin') ? 3 : 2;
                $stmt->execute([$nombre, $apellido, $email, $password_hash, $tipo, $nivel]);
                
                $mensaje = "✅ Usuario <strong>" . htmlspecialchars($email) . "</strong> creado. Clave: " . htmlspecialchars($pass_inicial);
                $tipo_mensaje = "success";
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $errores[] = "El correo electrónico ya está registrado.";
                } else {
                    $errores[] = "Error de base de datos: " . $e->getMessage();
                }
            }
        }
    }

    // D. LÓGICA: CARGA MASIVA (CSV)
    if (isset($_POST['registro_bulk'])) {
        if (isset($_FILES['archivo_csv']) && $_FILES['archivo_csv']['error'] == 0) {
            $file = $_FILES['archivo_csv']['tmp_name'];
            $handle = fopen($file, "r");
            $insertados = 0;
            $fila = 0;

            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $fila++;
                if ($fila == 1) continue; 
                if(count($data) < 4) continue;

                try {
                    $pass_bulk = substr($data[2], 0, 8);
                    $hash_bulk = password_hash($pass_bulk, PASSWORD_DEFAULT);
                    $nivel_bulk = ($data[3] === 'admin') ? 3 : 2;

                    $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo, nivel_acceso) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$data[0], $data[1], $data[2], $hash_bulk, $data[3], $nivel_bulk]);
                    $insertados++;
                } catch (Exception $e) { }
            }
            fclose($handle);
            $mensaje = "✅ Carga masiva completada. $insertados usuarios nuevos creados.";
            $tipo_mensaje = "success";
        } else {
            $errores[] = "Error al subir el archivo CSV.";
        }
    }
}

// --- CONSULTAS DE VISTA ---
// 1. Estadísticas Generales
$stats = $pdo->query("SELECT tipo, COUNT(*) as total FROM usuarios GROUP BY tipo")->fetchAll();

// 2. Lista de Profesores
$profesores = $pdo->query("SELECT id, nombre, apellido, email FROM usuarios WHERE tipo = 'profesor' ORDER BY apellido ASC")->fetchAll();

// 3. CONSULTA DE TALENTO (SCOUT - SECURITY LOGS)
// Agrupamos por usuario y tipo de ataque para no llenar la tabla si spamean
$talentos = $pdo->query("
    SELECT u.nombre, u.apellido, u.tipo, s.tipo_ataque, s.payload, s.fecha, COUNT(*) as intentos 
    FROM security_logs s 
    JOIN usuarios u ON s.user_id = u.id 
    GROUP BY s.user_id, s.tipo_ataque 
    ORDER BY s.fecha DESC 
    LIMIT 10
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Admin - SLCFM | UMSNH</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; margin: 0; display: flex; background: #f0f2f5; color: #333; }
        
        /* Sidebar */
        .sidebar { width: 250px; background: #1a202c; color: white; min-height: 100vh; padding: 20px; position: fixed; }
        .nav-link { color: #a0aec0; text-decoration: none; display: block; padding: 10px 0; transition: 0.3s; }
        .nav-link:hover { color: white; }
        
        /* Contenido */
        .content { flex: 1; padding: 40px; margin-left: 250px; }
        
        /* Cards */
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        
        /* Botones y Formas */
        .btn { padding: 12px 18px; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-block; font-weight: bold; font-size: 0.9rem; }
        .btn-primary { background: #3182ce; color: white; width: 100%; }
        .btn-warning { background: #f6ad55; color: white; padding: 6px 12px; font-size: 0.8rem; }
        .btn-dark { background: #2d3748; color: white; width: 100%; }
        
        /* Alertas */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #c6f6d5; color: #22543d; border-left: 5px solid #48bb78; }
        .alert-error { background: #fed7d7; color: #822727; border-left: 5px solid #f56565; }
        
        /* Tabla */
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 12px; border-bottom: 1px solid #edf2f7; }
        input, select { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #e2e8f0; border-radius: 6px; box-sizing: border-box; }
        
        /* Badge para Scout */
        .badge-scout { background: #ddd6fe; color: #5b21b6; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2 style="font-size: 1.2rem;">SLCFM | Administración</h2>
        <p style="font-size: 0.8rem; opacity: 0.7;">Admin: <?php echo htmlspecialchars($_SESSION['nombre']); ?></p>
        <hr style="border-color: #2d3748;">
        <nav>
            <a href="admin.php" class="nav-link" style="color: white;"><i class="fa-solid fa-users"></i> Gestión de Usuarios</a>
            <a href="lecturas_gestion.php" class="nav-link"><i class="fa-solid fa-book-medical"></i> Lecturas</a>
            <hr style="border-color: #2d3748; margin: 20px 0;">
            <a href="../logout.php" class="nav-link" style="color: #feb2b2;"><i class="fa-solid fa-power-off"></i> Cerrar Sesión</a>
        </nav>
    </div>

    <div class="content">
        <h1>Centro de Control de Usuarios</h1>

        <?php if ($mensaje): ?> 
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div> 
        <?php endif; ?>
        
        <?php if (!empty($errores)): ?>
            <div class="alert alert-error">
                <ul style="margin:0; padding-left:20px;">
                    <?php foreach ($errores as $err) echo "<li>" . htmlspecialchars($err) . "</li>"; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($talentos)): ?>
        <div class="card" style="border-left: 5px solid #8b5cf6; background: #fbfaff;">
            <h3 style="color: #6d28d9; margin-top: 0;">
                <i class="fa-solid fa-user-secret"></i> Radar de Talento (Security Logs)
            </h3>
            <p style="font-size: 0.9rem; color: #5b21b6; margin-bottom: 15px;">
                Actividad inusual detectada. Estos usuarios demuestran habilidades técnicas avanzadas.
            </p>
            <div style="overflow-x: auto;">
                <table style="font-size: 0.9rem;">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Patrón Detectado</th>
                            <th>Muestra (Payload)</th>
                            <th>Intentos</th>
                            <th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($talentos as $t): ?>
                        <tr>
                            <td style="font-weight:bold; color: #4c1d95;">
                                <?php echo htmlspecialchars($t['nombre'] . ' ' . $t['apellido']); ?>
                            </td>
                            <td><span style="font-size: 0.8rem; color: #666;"><?php echo ucfirst($t['tipo']); ?></span></td>
                            <td><span class="badge-scout"><?php echo htmlspecialchars($t['tipo_ataque']); ?></span></td>
                            <td style="font-family: monospace; color: #dc2626; background: #fee2e2; padding: 4px; border-radius: 4px; font-size: 0.8rem;">
                                <?php echo htmlspecialchars(substr($t['payload'], 0, 40)) . (strlen($t['payload'])>40 ? '...' : ''); ?>
                            </td>
                            <td style="text-align: center; font-weight: bold;"><?php echo $t['intentos']; ?></td>
                            <td style="font-size: 0.8rem; color: #666;"><?php echo date('d/m H:i', strtotime($t['fecha'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        <div class="card">
            <h3><i class="fa-solid fa-user-doctor"></i> Docentes Activos</h3>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Email</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($profesores as $p): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($p['apellido'] . ", " . $p['nombre']); ?></strong></td>
                            <td><?php echo htmlspecialchars($p['email']); ?></td>
                            <td>
                                <form method="POST" onsubmit="return confirm('¿Estás seguro de restaurar la contraseña de este usuario?');" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="reset_id" value="<?php echo $p['id']; ?>">
                                    <button type="submit" class="btn btn-warning">
                                        <i class="fa-solid fa-key"></i> Reset
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid">
            <div class="card">
                <h3><i class="fa-solid fa-user-plus"></i> Registro Individual</h3>
                <form method="POST" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="registro_individual" value="1">
                    
                    <label>Nombre(s)</label>
                    <input type="text" name="nombre" required>
                    <label>Apellido(s)</label>
                    <input type="text" name="apellido" required>
                    <label>Email Institucional</label>
                    <input type="email" name="email" required>
                    <label>Rol del Usuario</label>
                    <select name="tipo">
                        <option value="profesor">Profesor</option>
                        <option value="admin">Administrador</option>
                    </select>
                    <button type="submit" class="btn btn-primary">Crear Usuario</button>
                </form>
            </div>

            <div class="card">
                <h3><i class="fa-solid fa-file-import"></i> Carga Masiva (CSV)</h3>
                <p style="font-size: 0.8rem; color: #666;">
                    Formato: <code>nombre, apellido, email, tipo</code>
                </p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="registro_bulk" value="1">
                    <div style="border: 2px dashed #cbd5e0; padding: 30px; text-align: center; border-radius: 10px; margin-bottom: 20px;">
                        <input type="file" name="archivo_csv" accept=".csv" required style="border:none; margin:0;">
                    </div>
                    <button type="submit" class="btn btn-dark">Procesar Archivo CSV</button>
                </form>
            </div>
        </div>

        <div class="card">
            <h3>Resumen de la Plataforma</h3>
            <div class="grid" style="grid-template-columns: repeat(3, 1fr);">
                <?php foreach ($stats as $s): ?>
                <div style="text-align: center; padding: 15px; background: #f8fafc; border-radius: 8px;">
                    <div style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;"><?php echo htmlspecialchars($s['tipo']); ?></div>
                    <div style="font-size: 1.5rem; font-weight: bold; color: #2d3748;"><?php echo $s['total']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</body>
</html>
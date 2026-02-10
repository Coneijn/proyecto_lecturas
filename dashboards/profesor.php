<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. Verificación de Rol
if (!in_array($_SESSION['tipo'], ['profesor', 'admin'])) {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$tipo_mensaje = ""; 
$errores = [];

// --- LÓGICA DE PROCESAMIENTO (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verificación CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error de seguridad. Por favor recarga la página.");
    }

    // A. REGISTRO INDIVIDUAL
    if (isset($_POST['reg_estudiante'])) {
        $nombre = trim($_POST['nombre']);
        $apellido = trim($_POST['apellido']);
        $email = trim($_POST['email']);
        
        $pass_inicial = substr($email, 0, 8); 
        $hash = password_hash($pass_inicial, PASSWORD_DEFAULT);

        try {
            $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo, nivel_acceso) VALUES (?, ?, ?, ?, 'estudiante', 1)");
            $stmt->execute([$nombre, $apellido, $email, $hash]);
            $mensaje = "✅ Alumno registrado: <strong>" . htmlspecialchars($email) . "</strong> (Clave: $pass_inicial)";
            $tipo_mensaje = "success";
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) $errores[] = "El correo ya está registrado.";
            else $errores[] = "Error: " . $e->getMessage();
        }
    }

    // B. CARGA MASIVA
    if (isset($_POST['bulk_estudiantes'])) {
        if (isset($_FILES['archivo_csv']) && $_FILES['archivo_csv']['error'] == 0) {
            $handle = fopen($_FILES['archivo_csv']['tmp_name'], "r");
            $cont = 0; $fila = 0;
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $fila++;
                if (count($data) < 3) continue; 
                if ($fila == 1 && stripos($data[2], 'email') !== false) continue; // Skip header

                try {
                    $pass = substr($data[2], 0, 8);
                    $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo) VALUES (?, ?, ?, ?, 'estudiante')");
                    $stmt->execute([$data[0], $data[1], $data[2], password_hash($pass, PASSWORD_DEFAULT)]);
                    $cont++;
                } catch (Exception $e) {}
            }
            fclose($handle);
            $mensaje = "✅ Carga masiva exitosa: $cont alumnos nuevos.";
            $tipo_mensaje = "success";
        } else {
            $errores[] = "Error al subir el archivo.";
        }
    }

    // C. CAMBIO DE CONTRASEÑA PROPIA
    if (isset($_POST['cambiar_pass'])) {
        $actual = $_POST['pass_actual'];
        $nueva = $_POST['pass_nueva'];
        $confirma = $_POST['pass_confirma'];

        $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if ($user && password_verify($actual, $user['password'])) {
            if ($nueva === $confirma && strlen($nueva) >= 6) {
                $upd = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
                $upd->execute([password_hash($nueva, PASSWORD_DEFAULT), $_SESSION['user_id']]);
                $mensaje = "✅ Tu contraseña ha sido actualizada.";
                $tipo_mensaje = "success";
            } else {
                $errores[] = "Las contraseñas no coinciden o son muy cortas.";
            }
        } else {
            $errores[] = "Contraseña actual incorrecta.";
        }
    }

    // D. RESET PASSWORD ALUMNO
    if (isset($_POST['reset_student_id'])) {
        $id = $_POST['reset_student_id'];
        $stmt = $pdo->prepare("SELECT email FROM usuarios WHERE id = ? AND tipo = 'estudiante'");
        $stmt->execute([$id]);
        $u = $stmt->fetch();
        
        if ($u) {
            $nueva = substr($u['email'], 0, 8);
            $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?")->execute([password_hash($nueva, PASSWORD_DEFAULT), $id]);
            $mensaje = "✅ Clave restaurada para " . htmlspecialchars($u['email']) . " a: <strong>$nueva</strong>";
            $tipo_mensaje = "warning";
        }
    }
}

// --- CONSULTAS ---
$alumnos = $pdo->query("SELECT * FROM usuarios WHERE tipo = 'estudiante' ORDER BY id DESC LIMIT 20")->fetchAll();

// Consulta Scout
$talentos = [];
try {
    $talentos = $pdo->query("
        SELECT u.nombre, u.apellido, s.tipo_ataque, COUNT(*) as intentos 
        FROM security_logs s JOIN usuarios u ON s.user_id = u.id 
        GROUP BY s.user_id ORDER BY s.fecha DESC LIMIT 5
    ")->fetchAll();
} catch (Exception $e) { }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Docente - SLCFM</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --umsnh-blue: #10316b;
            --accent: #00b4d8;
            --bg-gray: #f7fafc;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #16a34a;
            --warning: #f59e0b;
            --danger: #dc2626;
            --scout: #7c3aed;
        }

        body { font-family: 'Segoe UI', system-ui, sans-serif; margin: 0; background: var(--bg-gray); color: var(--text-dark); }

        /* --- SIDEBAR (Menú Izquierdo Consistente) --- */
        .sidebar { 
            width: 260px; background: #1a202c; color: white; 
            min-height: 100vh; padding: 20px; position: fixed; 
            display: none; flex-direction: column; z-index: 1000;
        }
        
        .nav-link { 
            color: #cbd5e0; text-decoration: none; display: block; padding: 12px 15px; 
            border-radius: 8px; margin-bottom: 5px; transition: 0.2s; 
        }
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        /* Estado Activo: Azul Institucional */
        .nav-link.active { background: var(--umsnh-blue); color: white; border-left: 4px solid var(--accent); }
        .nav-link i { margin-right: 10px; width: 20px; text-align: center; }

        /* --- HEADER MÓVIL --- */
        .mobile-header {
            background: var(--umsnh-blue); color: white; padding: 15px; 
            display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 50;
        }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 20px; width: 100%; box-sizing: border-box; }

        /* Responsive */
        @media (min-width: 900px) {
            .sidebar { display: flex; }
            .mobile-header { display: none; }
            .main-content { margin-left: 300px; padding: 40px; width: auto; }
        }

        /* --- ESTILOS DE COMPONENTES --- */
        /* Logos Institucionales */
        .institutional-header {
            display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; align-items: center;
            border-bottom: 2px solid #e2e8f0; padding-bottom: 15px;
        }
        .logo-small { height: 40px; width: auto; object-fit: contain; }

        /* Tarjetas */
        .card { 
            background: var(--white); padding: 25px; border-radius: 12px; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; 
        }
        h2, h3 { margin-top: 0; color: var(--umsnh-blue); display: flex; align-items: center; gap: 10px; }

        /* Radar Scout */
        .card-scout { border-top: 4px solid var(--scout); background: #fbfaff; }
        .scout-title { color: var(--scout); }
        .badge-scout { background: #ede9fe; color: var(--scout); padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }

        /* Tablas */
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; font-size: 0.9rem; }
        th { text-align: left; padding: 12px; background: #f8fafc; color: #64748b; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px; border-bottom: 1px solid #f1f5f9; }
        .student-link { color: var(--umsnh-blue); font-weight: bold; text-decoration: none; }
        .student-link:hover { text-decoration: underline; }

        /* Formularios */
        .grid-forms { display: grid; grid-template-columns: 1fr; gap: 25px; }
        @media(min-width: 900px) { .grid-forms { grid-template-columns: 1fr 1fr; } }

        label { display: block; font-size: 0.85rem; font-weight: 700; color: #475569; margin-bottom: 5px; }
        input { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; margin-bottom: 15px; }
        input:focus { outline: none; border-color: var(--umsnh-blue); }

        .btn { width: 100%; padding: 12px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; color: white; transition: 0.2s; }
        .btn-primary { background: var(--umsnh-blue); } .btn-primary:hover { background: #0f172a; }
        .btn-success { background: var(--success); } .btn-success:hover { background: #15803d; }
        .btn-warning { background: var(--warning); } .btn-warning:hover { background: #b45309; }
        .btn-icon { background: none; border: none; cursor: pointer; color: var(--warning); font-size: 1rem; width: auto; padding: 5px; }

        /* Alertas */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 25px; border-left: 4px solid; }
        .alert-success { background: #dcfce7; color: #166534; border-color: #16a34a; }
        .alert-warning { background: #fef3c7; color: #92400e; border-color: #f59e0b; }
        .alert-error { background: #fee2e2; color: #991b1b; border-color: #ef4444; }
    </style>
</head>
<body>

<div class="mobile-header">
    <strong>SLCFM | Docente</strong>
    <a href="../logout.php" style="color: white;"><i class="fa-solid fa-power-off"></i></a>
</div>

<div style="display: flex;">
    
    <div class="sidebar">
        <h3 style="color:white; margin-bottom:5px;">Panel Docente</h3>
        <p style="font-size:0.8rem; opacity:0.7; margin-bottom:30px;">
            <?php echo htmlspecialchars($_SESSION['nombre']); ?>
        </p>
        
        <nav>
            <a href="profesor.php" class="nav-link active">
                <i class="fa-solid fa-users"></i> Gestión Alumnos
            </a>
            <a href="lecturas_gestion_profesor.php" class="nav-link">
                <i class="fa-solid fa-book-medical"></i> Mis Lecturas
            </a>
            
            <div style="margin-top: 40px; border-top: 1px solid #2d3748; padding-top: 20px;">
                <a href="../logout.php" class="nav-link" style="color: #fc8181;">
                    <i class="fa-solid fa-right-from-bracket"></i> Cerrar Sesión
                </a>
            </div>
        </nav>
    </div>

    <div class="main-content">
        
        <div class="institutional-header">
            <img src="../assets/img/logo_umsnh.svg" class="logo-small" alt="UMSNH">
            <img src="../assets/img/logo_idiomas.png" class="logo-small" alt="Idiomas">
            <h2 style="margin: 0 0 0 auto; font-size: 1.2rem; color: #475569;">Control de Estudiantes</h2>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-error">
                <?php foreach ($errores as $err) echo "<div>• $err</div>"; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($talentos)): ?>
        <div class="card card-scout">
            <h3 class="scout-title"><i class="fa-solid fa-user-astronaut"></i> Radar de Talento Digital</h3>
            <p style="font-size: 0.9rem; color: #5b21b6; margin-bottom: 15px;">
                Se han detectado alumnos con curiosidad técnica avanzada. 
                <strong style="text-decoration: underline;">Considerar para reclutamiento en investigación.</strong>
            </p>
            <div class="table-container">
                <table>
                    <thead><tr><th>Alumno</th><th>Patrón</th><th>Intentos</th><th>Acción</th></tr></thead>
                    <tbody>
                        <?php foreach($talentos as $t): ?>
                        <tr>
                            <td style="font-weight:bold; color: var(--scout);">
                                <?php echo htmlspecialchars($t['nombre'] . ' ' . $t['apellido']); ?>
                            </td>
                            <td><span class="badge-scout"><?php echo htmlspecialchars($t['tipo_ataque']); ?></span></td>
                            <td style="text-align: center;"><?php echo $t['intentos']; ?></td>
                            <td><a href="#" style="color: var(--scout); font-weight:bold; text-decoration:none;">📧 Contactar</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                <h3><i class="fa-solid fa-users"></i> Listado de Alumnos</h3>
                <small style="color:#64748b;">Mostrando últimos 20 registros</small>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nombre Completo</th>
                            <th>Correo Institucional</th>
                            <th>Último Acceso</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($alumnos as $al): ?>
                        <tr>
                            <td>
                                <a href="rendimiento_alumno.php?id=<?php echo $al['id']; ?>" class="student-link">
                                    <?php echo htmlspecialchars($al['apellido'] . ", " . $al['nombre']); ?>
                                </a>
                            </td>
                            <td><?php echo htmlspecialchars($al['email']); ?></td>
                            <td>
                                <?php echo $al['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($al['ultimo_acceso'])) : '<span style="color:#cbd5e1">--</span>'; ?>
                            </td>
                            <td style="text-align:center;">
                                <form method="POST" onsubmit="return confirm('¿Restaurar contraseña a los primeros 8 dígitos del correo?');" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="reset_student_id" value="<?php echo $al['id']; ?>">
                                    <button type="submit" class="btn-icon" title="Resetear Contraseña"><i class="fa-solid fa-key"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid-forms">
            <div class="card">
                <h3><i class="fa-solid fa-user-plus"></i> Registro Individual</h3>
                <form method="POST" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="reg_estudiante" value="1">
                    
                    <label>Nombre(s)</label>
                    <input type="text" name="nombre" required placeholder="Ej. Juan Pablo">
                    
                    <label>Apellidos</label>
                    <input type="text" name="apellido" required placeholder="Ej. Pérez López">
                    
                    <label>Email Institucional</label>
                    <input type="email" name="email" required placeholder="@umich.mx">
                    
                    <button type="submit" class="btn btn-primary">Registrar Alumno</button>
                </form>
            </div>

            <div>
                <div class="card">
                    <h3><i class="fa-solid fa-file-csv"></i> Carga Masiva</h3>
                    <p style="font-size:0.85rem; color:#64748b; margin-bottom:15px;">
                        Sube un archivo CSV con el formato: <code>Nombre, Apellido, Email</code>
                    </p>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="bulk_estudiantes" value="1">
                        
                        <input type="file" name="archivo_csv" accept=".csv" required style="border: 2px dashed #cbd5e1; padding: 20px; text-align: center; background: #f8fafc;">
                        <button type="submit" class="btn btn-success" style="margin-top:15px;">Procesar Archivo</button>
                    </form>
                </div>

                <div class="card" style="border-top: 4px solid var(--warning);">
                    <h3 style="color: var(--warning);"><i class="fa-solid fa-lock"></i> Mi Seguridad</h3>
                    <form method="POST" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="cambiar_pass" value="1">
                        
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                            <div><label>Nueva Clave</label><input type="password" name="pass_nueva" required></div>
                            <div><label>Confirmar</label><input type="password" name="pass_confirma" required></div>
                        </div>
                        <label>Clave Actual</label>
                        <input type="password" name="pass_actual" required>
                        
                        <button type="submit" class="btn btn-warning" style="color:#fff;">Actualizar Contraseña</button>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

</body>
</html>
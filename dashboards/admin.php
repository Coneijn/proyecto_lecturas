<?php
require_once '../includes/auth_check.php'; 
require_once '../config/db.php';

// 1. Verificación estricta de Rol
if ($_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$errores = [];

// --- LÓGICA: RESTAURAR CONTRASEÑA ---
if (isset($_GET['reset_id'])) {
    $id_reset = $_GET['reset_id'];
    $stmt = $pdo->prepare("SELECT email FROM usuarios WHERE id = ? AND tipo = 'profesor'");
    $stmt->execute([$id_reset]);
    $user_data = $stmt->fetch();

    if ($user_data) {
        $nueva_pass = substr($user_data['email'], 0, 8);
        $hash_nuevo = password_hash($nueva_pass, PASSWORD_DEFAULT);
        $update = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
        $update->execute([$hash_nuevo, $id_reset]);
        $mensaje = "✅ Contraseña restaurada con éxito para " . $user_data['email'] . ". Nueva clave: " . $nueva_pass;
    } else {
        $errores[] = "No se pudo encontrar al profesor.";
    }
}

// --- LÓGICA: REGISTRO INDIVIDUAL ---
if (isset($_POST['registro_individual'])) {
    $nombre = trim($_POST['nombre']);
    $apellido = trim($_POST['apellido']);
    $email = trim($_POST['email']);
    $tipo = $_POST['tipo']; 
    $pass_inicial = substr($email, 0, 8);
    $password_hash = password_hash($pass_inicial, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo, nivel_acceso) VALUES (?, ?, ?, ?, ?, ?)");
        $nivel = ($tipo === 'admin') ? 3 : 2;
        $stmt->execute([$nombre, $apellido, $email, $password_hash, $tipo, $nivel]);
        $mensaje = "✅ Usuario $tipo creado con éxito. Clave temporal: $pass_inicial";
    } catch (PDOException $e) {
        $errores[] = "Error: " . ($e->getCode() == 23000 ? "El correo ya existe." : $e->getMessage());
    }
}

// --- LÓGICA: CARGA MASIVA (CSV) ---
if (isset($_POST['registro_bulk'])) {
    if ($_FILES['archivo_csv']['error'] == 0) {
        $file = $_FILES['archivo_csv']['tmp_name'];
        $handle = fopen($file, "r");
        $insertados = 0;
        $fila = 0;

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $fila++;
            if ($fila == 1) continue; // Saltar cabecera
            
            try {
                $pass_bulk = substr($data[2], 0, 8);
                $hash_bulk = password_hash($pass_bulk, PASSWORD_DEFAULT);
                $nivel_bulk = ($data[3] === 'admin') ? 3 : 2;

                $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo, nivel_acceso) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$data[0], $data[1], $data[2], $hash_bulk, $data[3], $nivel_bulk]);
                $insertados++;
            } catch (Exception $e) {
                $errores[] = "Fila $fila: Error en " . $data[2] . " (Duplicado u omisión)";
            }
        }
        fclose($handle);
        $mensaje = "✅ Carga masiva completada. $insertados usuarios creados.";
    }
}

// Consultas para la vista
$stats = $pdo->query("SELECT tipo, COUNT(*) as total FROM usuarios GROUP BY tipo")->fetchAll();
$profesores = $pdo->query("SELECT id, nombre, apellido, email FROM usuarios WHERE tipo = 'profesor' ORDER BY apellido ASC")->fetchAll();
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
        .sidebar { width: 250px; background: #1a202c; color: white; min-height: 100vh; padding: 20px; position: fixed; }
        .content { flex: 1; padding: 40px; margin-left: 250px; }
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .btn { padding: 12px 18px; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-block; font-weight: bold; }
        .btn-primary { background: #3182ce; color: white; width: 100%; }
        .btn-warning { background: #f6ad55; color: white; padding: 8px 12px; font-size: 0.8rem; }
        .btn-dark { background: #2d3748; color: white; width: 100%; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #c6f6d5; color: #22543d; border-left: 5px solid #48bb78; }
        .alert-error { background: #fed7d7; color: #822727; border-left: 5px solid #f56565; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 12px; border-bottom: 1px solid #edf2f7; }
        input, select { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #e2e8f0; border-radius: 6px; box-sizing: border-box; }
        .nav-link { color: #a0aec0; text-decoration: none; display: block; padding: 10px 0; transition: 0.3s; }
        .nav-link:hover { color: white; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2 style="font-size: 1.2rem;">SLCFM | Administración</h2>
        <p style="font-size: 0.8rem; opacity: 0.7;">Admin: <?php echo $_SESSION['nombre']; ?></p>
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

        <?php if ($mensaje): ?> <div class="alert alert-success"><?php echo $mensaje; ?></div> <?php endif; ?>
        <?php if (!empty($errores)): ?>
            <div class="alert alert-error">
                <ul style="margin:0; padding-left:20px;">
                    <?php foreach ($errores as $err) echo "<li>$err</li>"; ?>
                </ul>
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
                                <a href="admin.php?reset_id=<?php echo $p['id']; ?>" class="btn btn-warning" onclick="return confirm('¿Restaurar contraseña?')">
                                    <i class="fa-solid fa-key"></i> Reset
                                </a>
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
                <form method="POST">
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
                    El archivo debe tener el formato: <code>nombre, apellido, email, tipo</code>.
                </p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="registro_bulk" value="1">
                    <div style="border: 2px dashed #cbd5e0; padding: 30px; text-align: center; border-radius: 10px; margin-bottom: 20px;">
                        <input type="file" name="archivo_csv" accept=".csv" required>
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
                    <div style="font-size: 0.7rem; color: #64748b; text-transform: uppercase;"><?php echo $s['tipo']; ?></div>
                    <div style="font-size: 1.5rem; font-weight: bold; color: #2d3748;"><?php echo $s['total']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</body>
</html>
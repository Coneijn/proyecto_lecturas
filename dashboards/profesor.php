<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// Verificación de Rol
if ($_SESSION['tipo'] !== 'profesor' && $_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$errores = [];

// 1. LÓGICA: CAMBIO DE CONTRASEÑA
if (isset($_POST['cambiar_pass'])) {
    $actual = $_POST['pass_actual'];
    $nueva = $_POST['pass_nueva'];
    $confirma = $_POST['pass_confirma'];

    $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if ($user && password_verify($actual, $user['password'])) {
        if ($nueva === $confirma) {
            $nuevo_hash = password_hash($nueva, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
            $update->execute([$nuevo_hash, $_SESSION['user_id']]);
            $mensaje = "✅ Contraseña actualizada correctamente.";
        } else {
            $errores[] = "Las nuevas contraseñas no coinciden.";
        }
    } else {
        $errores[] = "La contraseña actual es incorrecta.";
    }
}

// Registro Individual
if (isset($_POST['reg_estudiante'])) {
    $email = trim($_POST['email']);
    $pass_inicial = substr($email, 0, 8); 
    $hash = password_hash($pass_inicial, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo) VALUES (?, ?, ?, ?, 'estudiante')");
        $stmt->execute([$_POST['nombre'], $_POST['apellido'], $email, $hash]);
        $mensaje = "✅ Estudiante registrado. Clave inicial: $pass_inicial";
    } catch (PDOException $e) {
        $errores[] = "Error: " . ($e->getCode() == 23000 ? "El correo ya existe." : $e->getMessage());
    }
}

// Registro Masivo CSV
if (isset($_POST['bulk_estudiantes'])) {
    if ($_FILES['archivo_csv']['error'] == 0) {
        $handle = fopen($_FILES['archivo_csv']['tmp_name'], "r");
        $fila = 0; $cont = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $fila++; if ($fila == 1) continue;
            try {
                $pass = substr($data[2], 0, 8);
                $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, apellido, email, password, tipo) VALUES (?, ?, ?, ?, 'estudiante')");
                $stmt->execute([$data[0], $data[1], $data[2], password_hash($pass, PASSWORD_DEFAULT)]);
                $cont++;
            } catch (Exception $e) { $errores[] = "Fila $fila: Error en " . $data[2]; }
        }
        fclose($handle);
        $mensaje = "✅ Se importaron $cont estudiantes con éxito.";
    }
}

// Reset de Password
if (isset($_GET['reset_id'])) {
    $stmt = $pdo->prepare("SELECT email FROM usuarios WHERE id = ?");
    $stmt->execute([$_GET['reset_id']]);
    $u = $stmt->fetch();
    if ($u) {
        $nueva_p = substr($u['email'], 0, 8);
        $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?")->execute([password_hash($nueva_p, PASSWORD_DEFAULT), $_GET['reset_id']]);
        $mensaje = "✅ Password reseteado a: $nueva_p";
    }
}

// --- CONSULTAS ---
$alumnos = $pdo->query("SELECT id, nombre, apellido, email, ultimo_acceso FROM usuarios WHERE tipo = 'estudiante' ORDER BY apellido ASC LIMIT 10")->fetchAll();
$num_lecturas = $pdo->query("SELECT COUNT(*) FROM lecturas")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Docente - SLCFM | UMSNH</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --dark-blue: #1a202c;
            --accent-blue: #3498db;
            --bg-gray: #f4f7f6;
            --white: #ffffff;
            --danger: #e74c3c;
        }

        body { 
            font-family: 'Segoe UI', system-ui, sans-serif; 
            margin: 0; 
            background: var(--bg-gray); 
            color: #333;
        }

        /* --- Sidebar (Solo Desktop) --- */
        .sidebar { 
            display: none; /* Oculto por defecto (Mobile First) */
        }

        /* --- Header Móvil --- */
        .mobile-header {
            background: var(--dark-blue);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        /* --- Contenido Principal --- */
        .main { 
            padding: 20px; 
            box-sizing: border-box;
        }

        .card { 
            background: var(--white); 
            padding: 20px; 
            border-radius: 12px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.05); 
            margin-bottom: 25px; 
        }

        .grid { 
            display: grid; 
            grid-template-columns: 1fr; /* 1 columna en móvil */
            gap: 20px; 
        }

        /* Tablas responsivas */
        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table { width: 100%; border-collapse: collapse; min-width: 500px; }
        th { background: #f8f9fa; padding: 12px; text-align: left; font-size: 0.85rem; color: #666; }
        td { padding: 12px; border-bottom: 1px solid #eee; font-size: 0.9rem; }

        input, select { 
            width: 100%; padding: 12px; margin-bottom: 15px; 
            border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box; 
        }

        .btn { 
            padding: 12px 20px; border-radius: 8px; border: none; 
            cursor: pointer; text-decoration: none; display: inline-block; 
            font-weight: bold; font-size: 0.9rem; text-align: center;
        }
        .btn-blue { background: var(--accent-blue); color: white; width: 100%; }
        .btn-green { background: #27ae60; color: white; width: 100%; }

        /* --- BOTONES FLOTANTES (FAB) --- */
        .fab-container {
            position: fixed;
            bottom: 25px;
            right: 25px;
            display: flex;
            flex-direction: column;
            gap: 15px;
            z-index: 999;
        }

        .fab {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            text-decoration: none;
            font-size: 1.2rem;
            transition: transform 0.2s;
        }

        .fab:active { transform: scale(0.9); }
        .fab-calificar { background: var(--accent-blue); }
        .fab-logout { background: var(--danger); }

        /* --- MEDIA QUERIES (ESCRITORIO) --- */
        @media (min-width: 1024px) {
            .mobile-header { display: none; }
            
            .sidebar { 
                display: block;
                width: 260px; 
                background: var(--dark-blue); 
                color: white; 
                min-height: 100vh; 
                padding: 30px 20px; 
                position: fixed; 
            }

            .main { margin-left: 300px; padding: 40px; }
            
            .grid { grid-template-columns: 1fr 1fr; }
            
            .nav-link { 
                color: #a0aec0; text-decoration: none; display: block; 
                padding: 12px 10px; border-radius: 8px; margin-bottom: 5px;
                transition: 0.3s;
            }
            .nav-link:hover { background: rgba(255,255,255,0.05); color: white; }
            .nav-link.active { background: var(--accent-blue); color: white; }

            .fab-container { display: none; } /* Ocultar FABs en PC */
            
            .btn-blue, .btn-green { width: auto; }
        }
        .student-link { 
    color: var(--accent-blue); 
    text-decoration: none; 
}
.student-link:hover { 
    text-decoration: underline; 
}
    </style>
</head>
<body>

<div class="mobile-header">
    <div style="font-weight: 800;">SLCFM | UMSNH</div>
    <div style="font-size: 0.8rem; opacity: 0.8;">Docente: <?php echo explode(' ', $_SESSION['nombre'])[0]; ?></div>
</div>

<div class="sidebar">
    <h3 style="margin-top: 0;">Panel Docente</h3>
    <p style="font-size: 0.8rem; color: #718096;">UMSNH Facultad de Medicina</p>
    <hr style="border: 0; border-top: 1px solid #2d3748; margin: 20px 0;">
    <nav>
        <a href="profesor.php" class="nav-link active"><i class="fa-solid fa-house"></i> Inicio / Alumnos</a>
        <a href="lecturas_gestion_profesor.php" class="nav-link"><i class="fa-solid fa-book"></i> Gestionar Lecturas</a>
        <div style="margin-top: 50px;">
            <a href="../logout.php" style="color: var(--danger);" class="nav-link"><i class="fa-solid fa-right-from-bracket"></i> Cerrar Sesión</a>
        </div>
    </nav>
</div>

<div class="main">
    <h1 style="margin-top: 0; font-size: 1.8rem;">Control de Estudiantes</h1>

    <?php if ($mensaje): ?> 
        <div style="background: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border-radius: 8px; border-left: 5px solid #27ae60;">
            <?php echo $mensaje; ?>
        </div> 
    <?php endif; ?>

    <?php if ($errores): ?> 
        <div style="background: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 8px; border-left: 5px solid #e74c3c;">
            <?php echo implode("<br>", $errores); ?>
        </div> 
    <?php endif; ?>

    <div class="card">
        <h3 style="margin-top: 0;"><i class="fa-solid fa-users"></i> Últimos Alumnos Registrados</h3>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>Correo Institucional</th>
                        <th>Último Acceso</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($alumnos as $al): ?>
                    <tr>
                        <td><a href="rendimiento_alumno.php?id=<?php echo $al['id']; ?>" class="student-link">
            <strong><?php echo $al['apellido'] . ", " . $al['nombre']; ?></strong>
        </a></td>
                        <td><?php echo $al['email']; ?></td>
                        <td><small><?php echo $al['ultimo_acceso'] ?: 'Sin acceso'; ?></small></td>
                        <td>
                            <a href="profesor.php?reset_id=<?php echo $al['id']; ?>" class="btn" style="background: #f39c12; color: white; padding: 8px 12px; font-size: 0.75rem;" onclick="return confirm('¿Resetear clave a matrícula?')">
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
                <input type="hidden" name="reg_estudiante" value="1">
                <input type="text" name="nombre" placeholder="Nombre(s)" required>
                <input type="text" name="apellido" placeholder="Apellidos" required>
                <input type="email" name="email" placeholder="Correo institucional" required>
                <button type="submit" class="btn btn-blue">Registrar Estudiante</button>
            </form>
        </div>

        <div class="card">
            <h3><i class="fa-solid fa-file-csv"></i> Carga Masiva (CSV)</h3>
            <p style="font-size: 0.8rem; color: #666;">Formato requerido: <code>nombre, apellido, email</code></p>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="bulk_estudiantes" value="1">
                <input type="file" name="archivo_csv" accept=".csv" required style="border: 1px dashed #ccc; padding: 20px; width: 100%; text-align: center; border-radius: 8px; margin-bottom: 15px;">
                <button type="submit" class="btn btn-green">Procesar Archivo</button>
            </form>
        </div>
    </div>

    <div class="card" style="border-top: 4px solid #e67e22;">
        <h3><i class="fa-solid fa-shield-halved"></i> Seguridad de mi Cuenta</h3>
        <form method="POST">
            <div class="grid">
                <div>
                    <label style="font-size: 0.85rem; font-weight: bold;">Contraseña Actual</label>
                    <input type="password" name="pass_actual" required>
                </div>
                <div>
                    <label style="font-size: 0.85rem; font-weight: bold;">Nueva Contraseña</label>
                    <input type="password" name="pass_nueva" required>
                    <label style="font-size: 0.85rem; font-weight: bold;">Confirmar Nueva</label>
                    <input type="password" name="pass_confirma" required>
                </div>
            </div>
            <button type="submit" name="cambiar_pass" class="btn" style="background: #e67e22; color: white;">Actualizar Credenciales</button>
        </form>
    </div>
</div>

<div class="fab-container">
    <a href="calificar_abiertas.php" class="fab fab-calificar" title="Calificar">
        <i class="fa-solid fa-pen-clip"></i>
    </a>
    <a href="../logout.php" class="fab fab-logout" title="Cerrar Sesión">
        <i class="fa-solid fa-power-off"></i>
    </a>
</div>

</body>
</html>
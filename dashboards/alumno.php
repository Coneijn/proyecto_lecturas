<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. Verificación de Rol (Solo estudiantes)
if ($_SESSION['tipo'] !== 'estudiante') {
    header("Location: ../index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$mensaje = "";
$tipo_mensaje = ""; // 'success' o 'error'

// 2. LÓGICA PARA CAMBIO DE CONTRASEÑA (Protegido con CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    
    // Verificación CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error de seguridad (CSRF). Por favor recarga la página.");
    }

    $current_pwd = $_POST['current_password'];
    $new_pwd     = $_POST['new_password'];
    $conf_pwd    = $_POST['confirm_password'];

    $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if ($user && password_verify($current_pwd, $user['password'])) {
        if ($new_pwd === $conf_pwd) {
            if (strlen($new_pwd) < 6) {
                $mensaje = "La nueva contraseña debe tener al menos 6 caracteres.";
                $tipo_mensaje = "error";
            } else {
                $hashed_pwd = password_hash($new_pwd, PASSWORD_DEFAULT);
                $update = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
                $update->execute([$hashed_pwd, $user_id]);
                
                $mensaje = "✅ Contraseña actualizada correctamente.";
                $tipo_mensaje = "success";
            }
        } else {
            $mensaje = "❌ Las nuevas contraseñas no coinciden.";
            $tipo_mensaje = "error";
        }
    } else {
        $mensaje = "❌ La contraseña actual es incorrecta.";
        $tipo_mensaje = "error";
    }
}

// 3. OBTENER ESTADÍSTICAS
$stats_query = "SELECT 
                    COUNT(*) as total_asignadas,
                    SUM(CASE WHEN estado IN ('completada', 'evaluada') THEN 1 ELSE 0 END) as completadas,
                    AVG(CASE WHEN puntuacion_maxima > 0 THEN (puntuacion_total / puntuacion_maxima) * 10 ELSE 0 END) as promedio_gral
                FROM progreso_estudiantes 
                WHERE estudiante_id = ? AND estado IN ('completada', 'evaluada')";
$stmt_stats = $pdo->prepare($stats_query);
$stmt_stats->execute([$user_id]);
$stats = $stmt_stats->fetch();

$porcentaje_avance = ($stats['total_asignadas'] > 0) ? ($stats['completadas'] / $stats['total_asignadas']) * 100 : 0;

// 4. OBTENER HISTORIAL
$list_query = "SELECT 
                    l.titulo, 
                    pe.lectura_id,
                    pe.estado, 
                    pe.puntuacion_total, 
                    pe.puntuacion_maxima,
                    pe.fecha_finalizacion
                FROM progreso_estudiantes pe
                JOIN lecturas l ON pe.lectura_id = l.id
                WHERE pe.estudiante_id = ?
                ORDER BY pe.fecha_actualizacion DESC";
$stmt_list = $pdo->prepare($list_query);
$stmt_list->execute([$user_id]);
$actividades = $stmt_list->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Panel - SLCFM</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --umsnh-blue: #10316b; /* Color Institucional */
            --accent: #00b4d8;
            --bg-light: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #27ae60;
            --warning: #f59e0b;
        }

        body { 
            font-family: 'Segoe UI', system-ui, sans-serif; 
            margin: 0; 
            background: var(--bg-light); 
            color: var(--text-dark);
            padding-bottom: 40px;
        }
        
        /* --- HEADER INSTITUCIONAL --- */
        header { 
            background: var(--white); 
            padding: 10px 5%; 
            display: flex; 
            flex-direction: column;
            border-bottom: 4px solid var(--umsnh-blue);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 10px;
            border-bottom: 1px solid #f0f0f0;
            margin-bottom: 10px;
        }

        .logos-area {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .logo-img {
            height: 45px;
            width: auto;
            object-fit: contain;
        }

        .user-controls {
            display: flex;
            align-items: center;
            gap: 15px;
            font-size: 0.9rem;
        }

        .btn-logout {
            color: #ef4444;
            text-decoration: none;
            font-weight: bold;
            border: 1px solid #fee2e2;
            padding: 5px 10px;
            border-radius: 4px;
            transition: 0.2s;
        }
        .btn-logout:hover { background: #fee2e2; }

        .nav-bar {
            display: flex;
            gap: 20px;
        }

        .nav-item {
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 600;
            padding: 5px 0;
            border-bottom: 2px solid transparent;
            transition: 0.2s;
        }
        .nav-item:hover, .nav-item.active {
            color: var(--umsnh-blue);
            border-bottom-color: var(--umsnh-blue);
        }

        /* --- CONTENEDOR --- */
        .container { padding: 20px; max-width: 1200px; margin: 0 auto; }

        /* Alertas */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; font-weight: bold; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        /* Grid Stats */
        .grid-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
        
        .card { 
            background: var(--white); 
            padding: 25px; 
            border-radius: 12px; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.05); 
            transition: transform 0.2s;
        }
        .card:hover { transform: translateY(-2px); }

        .stat-val { font-size: 2rem; font-weight: bold; color: var(--umsnh-blue); display: block; margin-top: 5px; }
        .stat-label { font-size: 0.8rem; color: #64748b; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; }

        /* Layout Principal */
        .main-grid { display: grid; grid-template-columns: 1fr; gap: 25px; }
        @media (min-width: 900px) {
            .main-grid { grid-template-columns: 2fr 1fr; } 
            header { flex-direction: column; }
            .header-top { flex-direction: row; }
        }

        /* Formulario */
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 8px; font-size: 0.85rem; font-weight: 600; color: #475569; }
        input { width: 100%; padding: 10px; border: 1px solid #cbd5e0; border-radius: 6px; box-sizing: border-box; }
        input:focus { outline: none; border-color: var(--umsnh-blue); box-shadow: 0 0 0 3px rgba(16, 49, 107, 0.1); }
        
        .btn-save { background: var(--umsnh-blue); color: white; border: none; padding: 12px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold; transition: background 0.2s; }
        .btn-save:hover { background: #0a214a; }

        /* Tabla */
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; }
        th { background: #f8fafc; text-align: left; padding: 12px; font-size: 0.8rem; text-transform: uppercase; color: #64748b; border-bottom: 2px solid #e2e8f0; }
        td { padding: 15px 12px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }

        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: bold; }
        .bg-finalizada { background: #dcfce7; color: #166534; }
        .bg-progreso { background: #fef9c3; color: #854d0e; }

        .btn-view { color: var(--umsnh-blue); text-decoration: none; font-weight: bold; font-size: 0.85rem; background: #e0f2fe; padding: 6px 12px; border-radius: 6px; }
        .btn-view:hover { background: #bae6fd; }

        h2 { font-size: 1.2rem; margin: 0 0 20px 0; color: var(--umsnh-blue); display: flex; align-items: center; gap: 10px; }
    </style>
</head>
<body>

<header>
    <div class="header-top">
        <div class="logos-area">
            <img src="../assets/img/logo_umsnh.svg" alt="UMSNH" class="logo-img" title="Universidad Michoacana">
            <img src="../assets/img/logo_idiomas.png" alt="Idiomas" class="logo-img" title="Coordinación de Idiomas">
        </div>
        
        <div class="user-controls">
            <span>Hola, <strong><?php echo htmlspecialchars(explode(' ', $_SESSION['nombre'])[0]); ?></strong></span>
            <a href="../logout.php" class="btn-logout">Cerrar Sesión</a>
        </div>
    </div>
    
    <div class="nav-bar">
        <a href="alumno.php" class="nav-item active">📊 Mi Dashboard</a>
        <a href="../catalogo.php" class="nav-item">📚 Biblioteca de Lecturas</a>
    </div>
</header>

<div class="container">
    
    <?php if($mensaje): ?>
        <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="grid-stats">
        <div class="card" style="border-top: 4px solid var(--umsnh-blue);">
            <span class="stat-label">Promedio de Comprensión</span>
            <span class="stat-val">
                <?php echo number_format($stats['promedio_gral'] ?: 0, 1); ?> 
                <small style="font-size: 1rem; color: #94a3b8; font-weight: normal;">/ 10</small>
            </span>
        </div>
        <div class="card" style="border-top: 4px solid var(--success);">
            <span class="stat-label">Lecturas Finalizadas</span>
            <span class="stat-val"><?php echo $stats['completadas'] ?? 0; ?></span>
        </div>
        <div class="card" style="border-top: 4px solid var(--warning);">
            <span class="stat-label">Avance del Programa</span>
            <span class="stat-val"><?php echo round($porcentaje_avance); ?>%</span>
        </div>
    </div>

    <div class="main-grid">
        
        <div>
            <div class="card" style="margin-bottom: 25px;">
                <h2>📈 Curva de Aprendizaje</h2>
                <div style="height: 250px; position: relative;">
                    <canvas id="performanceChart"></canvas>
                </div>
            </div>

            <div class="card">
                <h2>📝 Historial Académico</h2>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Artículo</th>
                                <th>Estado</th>
                                <th>Calificación</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($actividades)): ?>
                                <tr><td colspan="4" style="text-align:center; color: #999; padding: 20px;">Aún no has iniciado ninguna lectura. <a href="../catalogo.php" style="color:var(--umsnh-blue);">Ir al catálogo</a></td></tr>
                            <?php else: ?>
                                <?php foreach($actividades as $act): 
                                    $calif = ($act['puntuacion_maxima'] > 0) 
                                             ? ($act['puntuacion_total'] / $act['puntuacion_maxima']) * 10 
                                             : 0;
                                    
                                    $esFinalizada = ($act['estado'] == 'completada' || $act['estado'] == 'evaluada');
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($act['titulo']); ?></strong><br>
                                        <small style="color: #94a3b8;">
                                            <?php echo ($act['fecha_finalizacion']) ? date('d/m/Y', strtotime($act['fecha_finalizacion'])) : 'Pendiente'; ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $esFinalizada ? 'finalizada' : 'progreso'; ?>">
                                            <?php echo $esFinalizada ? 'Finalizada' : 'En Curso'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($esFinalizada): ?>
                                            <span style="font-weight: bold; color: <?php echo $calif >= 6 ? '#166534' : '#dc2626'; ?>">
                                                <?php echo number_format($calif, 1); ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #cbd5e1;">--</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <?php if ($esFinalizada): ?>
                                            <a href="ver_resultado.php?id=<?php echo $act['lectura_id']; ?>" class="btn-view">Resultados</a>
                                        <?php else: ?>
                                            <a href="../actividades.php?id=<?php echo $act['lectura_id']; ?>" style="color: var(--warning); text-decoration: none; font-weight: bold; font-size: 0.85rem;">Continuar ▶</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <h2>🔒 Seguridad de la Cuenta</h2>
                <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 20px;">
                    Actualiza tu contraseña periódicamente.
                </p>
                <form method="POST" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="form-group">
                        <label>Contraseña Actual</label>
                        <input type="password" name="current_password" required>
                    </div>
                    <div class="form-group">
                        <label>Nueva Contraseña</label>
                        <input type="password" name="new_password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label>Confirmar Nueva</label>
                        <input type="password" name="confirm_password" required minlength="6">
                    </div>
                    <button type="submit" name="change_password" class="btn-save">Actualizar Datos</button>
                </form>
            </div>
        </div>

    </div>
</div>

<script>
    const ctx = document.getElementById('performanceChart').getContext('2d');
    
    const labels = [<?php 
        $ultimas = array_slice($actividades, 0, 6);
        foreach(array_reverse($ultimas) as $u) {
            $titulo_corto = substr(htmlspecialchars($u['titulo']), 0, 15) . '...';
            echo "'$titulo_corto',"; 
        }
    ?>];
    
    const dataPoints = [<?php 
        foreach(array_reverse($ultimas) as $u) {
            $val = ($u['puntuacion_maxima'] > 0) ? ($u['puntuacion_total'] / $u['puntuacion_maxima']) * 10 : 0;
            echo number_format($val, 1) . ",";
        }
    ?>];

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Calificación (0-10)',
                data: dataPoints,
                borderColor: '#10316b',
                backgroundColor: 'rgba(16, 49, 107, 0.1)',
                fill: true,
                tension: 0.4,
                borderWidth: 2,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#10316b',
                pointRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { min: 0, max: 10, ticks: { stepSize: 2 } },
                x: { ticks: { font: { size: 10 } } }
            },
            plugins: { legend: { display: false } }
        }
    });
</script>

</body>
</html>
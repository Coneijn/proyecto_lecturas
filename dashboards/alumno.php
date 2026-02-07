<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

$user_id = $_SESSION['user_id'];
$mensaje = "";
$tipo_mensaje = "";

// 1. LÓGICA PARA CAMBIO DE CONTRASEÑA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_pwd = $_POST['current_password'];
    $new_pwd     = $_POST['new_password'];
    $conf_pwd    = $_POST['confirm_password'];

    $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if ($user && password_verify($current_pwd, $user['password'])) {
        if ($new_pwd === $conf_pwd) {
            $hashed_pwd = password_hash($new_pwd, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
            $update->execute([$hashed_pwd, $user_id]);
            $mensaje = "Contraseña actualizada correctamente.";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Las nuevas contraseñas no coinciden.";
            $tipo_mensaje = "error";
        }
    } else {
        $mensaje = "La contraseña actual es incorrecta.";
        $tipo_mensaje = "error";
    }
}

// 2. OBTENER ESTADÍSTICAS GENERALES (CORREGIDO)
// Calculamos el promedio sobre una base de 10
$stats_query = "SELECT 
                    COUNT(*) as total_asignadas,
                    SUM(CASE WHEN estado IN ('completada', 'evaluada') THEN 1 ELSE 0 END) as completadas,
                    AVG((puntuacion_total / puntuacion_maxima) * 10) as promedio_gral
                FROM progreso_estudiantes 
                WHERE estudiante_id = ? AND puntuacion_maxima > 0";
$stmt_stats = $pdo->prepare($stats_query);
$stmt_stats->execute([$user_id]);
$stats = $stmt_stats->fetch();

$porcentaje_avance = ($stats['total_asignadas'] > 0) ? ($stats['completadas'] / $stats['total_asignadas']) * 100 : 0;

// 3. OBTENER DESGLOSE PARA LA TABLA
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
                ORDER BY pe.fecha_finalizacion DESC";
$stmt_list = $pdo->prepare($list_query);
$stmt_list->execute([$user_id]);
$actividades = $stmt_list->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Panel - Proyecto Lecturas</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #3498db;
            --secondary: #2c3e50;
            --bg: #f8fafc;
            --white: #ffffff;
            --success: #27ae60;
        }

        body { font-family: 'Segoe UI', system-ui, sans-serif; margin: 0; background: var(--bg); color: var(--secondary); }
        header { background: var(--secondary); color: white; padding: 1rem; display: flex; justify-content: space-between; align-items: center; }
        .container { padding: 15px; max-width: 1000px; margin: 0 auto; }

        /* Alertas */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; }
        .alert-success { background: #d4edda; color: #166534; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Grid de Stats */
        .grid-stats { display: grid; grid-template-columns: 1fr; gap: 15px; margin-bottom: 25px; }
        @media (min-width: 600px) { .grid-stats { grid-template-columns: repeat(3, 1fr); } }

        .card { background: var(--white); padding: 20px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .stat-val { font-size: 1.8rem; font-weight: bold; color: var(--primary); display: block; }
        .stat-label { font-size: 0.75rem; color: #64748b; text-transform: uppercase; font-weight: bold; }

        /* Formulario */
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-size: 0.85rem; font-weight: 600; }
        input { width: 100%; padding: 12px; border: 1px solid #cbd5e0; border-radius: 8px; box-sizing: border-box; }
        .btn-save { background: var(--primary); color: white; border: none; padding: 12px; border-radius: 8px; cursor: pointer; width: 100%; font-weight: bold; font-size: 1rem; transition: background 0.3s; }
        .btn-save:hover { background: #2980b9; }

        /* Tabla Responsiva */
        .table-container { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        table { width: 100%; border-collapse: collapse; min-width: 500px; }
        th { background: #f1f5f9; text-align: left; padding: 12px; font-size: 0.8rem; text-transform: uppercase; color: #64748b; }
        td { padding: 15px 12px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }

        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; font-weight: bold; }
        .bg-finalizada { background: #dcfce7; color: #166534; }
        .bg-progreso { background: #fef9c3; color: #854d0e; }

        .btn-view { color: var(--primary); text-decoration: none; font-weight: bold; font-size: 0.85rem; }

        h2 { font-size: 1.1rem; margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px; }
    </style>
</head>
<body>

<header>
    <div style="font-weight: bold;">UMSNH | Dashboard</div>
    <a href="../catalogo.php" style="color: white; text-decoration: none; font-size: 0.85rem; background: rgba(255,255,255,0.1); padding: 5px 12px; border-radius: 4px;">Volver</a>
</header>

<div class="container">
    
    <h1 style="font-size: 1.5rem; margin-bottom: 25px;">Hola, <?php echo explode(' ', $_SESSION['nombre'])[0]; ?></h1>

    <?php if($mensaje): ?>
        <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="grid-stats">
        <div class="card" style="border-left: 4px solid var(--primary);">
            <span class="stat-label">Promedio General</span>
            <span class="stat-val"><?php echo number_format($stats['promedio_gral'] ?: 0, 1); ?> <small style="font-size: 0.8rem; color: #999;">/ 10</small></span>
        </div>
        <div class="card" style="border-left: 4px solid var(--success);">
            <span class="stat-label">Completadas</span>
            <span class="stat-val"><?php echo $stats['completadas']; ?></span>
        </div>
        <div class="card" style="border-left: 4px solid #f59e0b;">
            <span class="stat-label">% de Avance</span>
            <span class="stat-val"><?php echo round($porcentaje_avance); ?>%</span>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr; gap: 20px; margin-bottom: 20px;">
        
        <div class="card">
            <h2>📊 Rendimiento Reciente</h2>
            <div style="height: 250px;">
                <canvas id="performanceChart"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>🔒 Seguridad</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Contraseña Actual</label>
                    <input type="password" name="current_password" required>
                </div>
                <div class="form-group">
                    <label>Nueva Contraseña</label>
                    <input type="password" name="new_password" required>
                </div>
                <div class="form-group">
                    <label>Confirmar Nueva</label>
                    <input type="password" name="confirm_password" required>
                </div>
                <button type="submit" name="change_password" class="btn-save">Actualizar Datos</button>
            </form>
        </div>
    </div>

    <div class="card">
        <h2>📝 Historial de Lecturas</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Artículo</th>
                        <th>Estado</th>
                        <th>Resultado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($actividades)): ?>
                        <tr><td colspan="4" style="text-align:center; color: #999;">Aún no has iniciado ninguna lectura.</td></tr>
                    <?php endif; ?>
                    
                    <?php foreach($actividades as $act): 
                        // Cálculo de calificación sobre 10 para la tabla
                        $calif = ($act['puntuacion_maxima'] > 0) 
                                 ? ($act['puntuacion_total'] / $act['puntuacion_maxima']) * 10 
                                 : 0;
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($act['titulo']); ?></strong></td>
                        <td>
                            <span class="badge bg-<?php echo ($act['estado'] == 'en_progreso') ? 'progreso' : 'finalizada'; ?>">
                                <?php echo ($act['estado'] == 'en_progreso') ? 'En curso' : 'Finalizada'; ?>
                            </span>
                        </td>
                        <td>
                            <span style="font-weight: bold; color: <?php echo $calif >= 6 ? '#27ae60' : '#e74c3c'; ?>">
                                <?php echo ($act['puntuacion_total'] !== null) ? number_format($calif, 1) : '-'; ?>
                            </span>
                        </td>
                        <td>
                            <a href="ver_resultado.php?id=<?php echo $act['lectura_id']; ?>" class="btn-view">Detalles →</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    const ctx = document.getElementById('performanceChart').getContext('2d');
    
    // Preparar datos para la gráfica (calificaciones sobre 10)
    const labels = [<?php 
        $ultimas = array_slice($actividades, 0, 6);
        foreach(array_reverse($ultimas) as $u) echo "'" . substr($u['titulo'], 0, 12) . "...',"; 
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
                borderColor: '#3498db',
                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                fill: true,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 5,
                pointBackgroundColor: '#3498db'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { min: 0, max: 10, ticks: { stepSize: 2 } }
            },
            plugins: {
                legend: { display: false }
            }
        }
    });
</script>

</body>
</html>
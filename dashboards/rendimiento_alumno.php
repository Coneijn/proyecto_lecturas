<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// Seguridad: Solo profesores y admins
if ($_SESSION['tipo'] !== 'profesor' && $_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$estudiante_id = $_GET['id'] ?? null;
if (!$estudiante_id) { header("Location: profesor.php"); exit; }

// 1. Obtener datos básicos del alumno
$stmt_user = $pdo->prepare("SELECT nombre, apellido, email FROM usuarios WHERE id = ? AND tipo = 'estudiante'");
$stmt_user->execute([$estudiante_id]);
$alumno = $stmt_user->fetch();

if (!$alumno) { die("Estudiante no encontrado."); }

// 2. Estadísticas normalizadas (Escala 0-10)
$stats_query = "SELECT 
                    COUNT(*) as total_asignadas,
                    SUM(CASE WHEN estado IN ('completada', 'evaluada') THEN 1 ELSE 0 END) as completadas,
                    AVG((puntuacion_total / puntuacion_maxima) * 10) as promedio_gral
                FROM progreso_estudiantes 
                WHERE estudiante_id = ? AND puntuacion_maxima > 0";
$stmt_stats = $pdo->prepare($stats_query);
$stmt_stats->execute([$estudiante_id]);
$stats = $stmt_stats->fetch();

$porcentaje_avance = ($stats['total_asignadas'] > 0) ? ($stats['completadas'] / $stats['total_asignadas']) * 100 : 0;

// 3. Desglose de actividades
$list_query = "SELECT l.titulo, pe.lectura_id, pe.estado, pe.puntuacion_total, pe.puntuacion_maxima, pe.fecha_finalizacion
               FROM progreso_estudiantes pe
               JOIN lecturas l ON pe.lectura_id = l.id
               WHERE pe.estudiante_id = ?
               ORDER BY pe.fecha_finalizacion DESC";
$stmt_list = $pdo->prepare($list_query);
$stmt_list->execute([$estudiante_id]);
$actividades = $stmt_list->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rendimiento: <?php echo $alumno['nombre']; ?> - SLCFM</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { --primary: #3498db; --secondary: #2c3e50; --bg: #f4f7f6; --white: #ffffff; }
        body { font-family: 'Segoe UI', sans-serif; background: var(--bg); margin: 0; color: #333; }
        header { background: var(--secondary); color: white; padding: 1.5rem; display: flex; justify-content: space-between; align-items: center; }
        .container { padding: 20px; max-width: 1000px; margin: 0 auto; }
        .card { background: var(--white); padding: 20px; border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
        
        .grid-stats { display: grid; grid-template-columns: 1fr; gap: 15px; margin-bottom: 20px; }
        @media (min-width: 600px) { .grid-stats { grid-template-columns: repeat(3, 1fr); } }
        
        .stat-val { font-size: 1.8rem; font-weight: bold; color: var(--primary); display: block; }
        .stat-label { font-size: 0.7rem; color: #7f8c8d; text-transform: uppercase; font-weight: bold; }
        
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th { background: #f8f9fa; text-align: left; padding: 12px; font-size: 0.8rem; color: #666; }
        td { padding: 12px; border-bottom: 1px solid #eee; font-size: 0.9rem; }
        
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: bold; }
        .bg-success { background: #dcfce7; color: #166534; }
        .bg-warning { background: #fef9c3; color: #854d0e; }
        
        .btn-back { color: white; text-decoration: none; font-size: 0.9rem; border: 1px solid rgba(255,255,255,0.3); padding: 8px 15px; border-radius: 6px; }
        /* Estilo para el botón de acción en la tabla */
.btn-view {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px; /* Espacio entre el icono y el texto */
    background: var(--primary);
    color: white;
    text-decoration: none;
    padding: 10px 16px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 600;
    transition: all 0.3s ease;
    border: none;
    box-shadow: 0 2px 4px rgba(52, 152, 219, 0.2);
    width: 100%; /* Ancho completo en móvil para facilitar el toque */
    box-sizing: border-box;
}

.btn-view:hover {
    background: #2980b9;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(52, 152, 219, 0.3);
    color: white;
}

.btn-view:active {
    transform: translateY(0);
}

/* Ajuste para pantallas más grandes (Escritorio) */
@media (min-width: 600px) {
    .btn-view {
        width: auto; /* El botón recupera su tamaño natural */
        padding: 8px 14px;
    }
}

/* Estilo adicional para los iconos dentro del botón */
.btn-view i {
    font-size: 0.9rem;
}
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<header>
    <div>
        <div style="font-size: 0.8rem; opacity: 0.8;">Expediente del Alumno</div>
        <div style="font-size: 1.2rem; font-weight: bold;"><?php echo $alumno['apellido'] . ", " . $alumno['nombre']; ?></div>
    </div>
    <a href="profesor.php" class="btn-back">← Volver</a>
</header>

<div class="container">
    <div class="grid-stats">
        <div class="card" style="border-left: 4px solid var(--primary);">
            <span class="stat-label">Promedio de Comprensión</span>
            <span class="stat-val"><?php echo number_format($stats['promedio_gral'] ?: 0, 1); ?> <small style="font-size: 0.8rem;">/ 10</small></span>
        </div>
        <div class="card" style="border-left: 4px solid #27ae60;">
            <span class="stat-label">Lecturas Finalizadas</span>
            <span class="stat-val"><?php echo $stats['completadas']; ?></span>
        </div>
        <div class="card" style="border-left: 4px solid #f39c12;">
            <span class="stat-label">Avance del Programa</span>
            <span class="stat-val"><?php echo round($porcentaje_avance); ?>%</span>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top: 0;">📊 Curva de Aprendizaje</h3>
        <div style="height: 250px;">
            <canvas id="studentChart"></canvas>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top: 0;">📝 Historial Detallado</h3>
        <div class="table-wrapper">
            <table>
                <thead>
    <tr>
        <th>Artículo</th>
        <th>Estado</th>
        <th>Calificación</th>
        <th>Acción</th> </tr>
</thead>
<tbody>
    <?php foreach($actividades as $act): 
        $calif = ($act['puntuacion_maxima'] > 0) ? ($act['puntuacion_total'] / $act['puntuacion_maxima']) * 10 : 0;
    ?>
    <tr>
        <td><strong><?php echo htmlspecialchars($act['titulo']); ?></strong></td>
        <td>
            <span class="badge <?php echo ($act['estado'] == 'en_progreso') ? 'bg-warning' : 'bg-success'; ?>">
                <?php echo ($act['estado'] == 'en_progreso') ? 'En curso' : 'Finalizada'; ?>
            </span>
        </td>
        <td style="font-weight: bold; color: <?php echo $calif >= 6 ? '#27ae60' : '#e74c3c'; ?>">
            <?php echo number_format($calif, 1); ?>
        </td>
        <td>
            <a href="revisar_resultado_alumno.php?estudiante_id=<?php echo $estudiante_id; ?>&lectura_id=<?php echo $act['lectura_id']; ?>" class="btn-view">
        <i class="fa-solid fa-magnifying-glass-chart"></i> 
        <span>Revisar Respuestas</span>
    </a>
        </td>
    </tr>
    <?php endforeach; ?>
</tbody>
            </table>
        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('studentChart').getContext('2d');
    
    // Preparar datos (últimas 6 actividades)
    const labels = [<?php 
        $ultimas = array_slice($actividades, 0, 6);
        foreach(array_reverse($ultimas) as $u) echo "'" . substr($u['titulo'], 0, 10) . "...',"; 
    ?>];
    
    const scores = [<?php 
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
                label: 'Calificación',
                data: scores,
                borderColor: '#3498db',
                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                fill: true,
                tension: 0.4,
                pointRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { min: 0, max: 10 } },
            plugins: { legend: { display: false } }
        }
    });
</script>

</body>
</html>
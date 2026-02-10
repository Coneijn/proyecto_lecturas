<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. VERIFICACIÓN DE ROL
if (!in_array($_SESSION['tipo'], ['profesor', 'admin'])) {
    header("Location: ../index.php");
    exit;
}

// 2. VALIDAR ID DEL ALUMNO
$student_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$student_id) {
    header("Location: profesor.php");
    exit;
}

// 3. OBTENER DATOS DEL ALUMNO
$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND tipo = 'estudiante'");
$stmt->execute([$student_id]);
$alumno = $stmt->fetch();

if (!$alumno) {
    die("Estudiante no encontrado.");
}

// 4. ESTADÍSTICAS GENERALES
$stats_query = "SELECT 
                    COUNT(*) as total_asignadas,
                    SUM(CASE WHEN estado IN ('completada', 'evaluada') THEN 1 ELSE 0 END) as completadas,
                    AVG(CASE WHEN puntuacion_maxima > 0 THEN (puntuacion_total / puntuacion_maxima) * 10 ELSE 0 END) as promedio
                FROM progreso_estudiantes 
                WHERE estudiante_id = ? AND estado IN ('completada', 'evaluada')";
$stmt_stats = $pdo->prepare($stats_query);
$stmt_stats->execute([$student_id]);
$stats = $stmt_stats->fetch();

// 5. HISTORIAL DE LECTURAS
$hist_query = "SELECT 
                    l.titulo, 
                    pe.lectura_id,
                    pe.estado, 
                    pe.puntuacion_total, 
                    pe.puntuacion_maxima,
                    pe.fecha_finalizacion,
                    pe.fecha_inicio
               FROM progreso_estudiantes pe
               JOIN lecturas l ON pe.lectura_id = l.id
               WHERE pe.estudiante_id = ?
               ORDER BY pe.fecha_actualizacion DESC";
$stmt_hist = $pdo->prepare($hist_query);
$stmt_hist->execute([$student_id]);
$actividades = $stmt_hist->fetchAll();

// LOGICA RESET PASSWORD (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_pass'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error CSRF");
    }
    $new_pass = substr($alumno['email'], 0, 8);
    $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?")->execute([password_hash($new_pass, PASSWORD_DEFAULT), $student_id]);
    $mensaje = "✅ Contraseña restaurada a: <strong>$new_pass</strong>";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expediente: <?php echo htmlspecialchars($alumno['nombre']); ?></title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --umsnh-blue: #10316b;
            --accent: #00b4d8;
            --bg-gray: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #16a34a;
            --warning: #f59e0b;
        }

        body { font-family: 'Segoe UI', system-ui, sans-serif; margin: 0; background: var(--bg-gray); color: var(--text-dark); }

        /* --- LAYOUT --- */
        .page-wrapper { display: flex; min-height: 100vh; }
        
        .sidebar { 
            width: 260px; background: #1a202c; color: white; padding: 20px; 
            flex-shrink: 0; display: none; flex-direction: column;
        }
        
        .nav-link { 
            color: #cbd5e0; text-decoration: none; display: block; padding: 12px 15px; 
            border-radius: 8px; margin-bottom: 5px; transition: 0.2s; 
        }
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { background: var(--umsnh-blue); color: white; border-left: 4px solid var(--accent); }
        .nav-link i { margin-right: 10px; width: 20px; text-align: center; }

        .main-content { flex: 1; padding: 20px; width: 100%; box-sizing: border-box; }

        @media (min-width: 900px) {
            .sidebar { display: flex; position: fixed; height: 100vh; }
            .main-content { margin-left: 260px; padding: 40px; }
        }

        /* --- HEADER --- */
        .institutional-header {
            display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; align-items: center;
            border-bottom: 2px solid #e2e8f0; padding-bottom: 15px;
        }
        .logo-small { height: 40px; width: auto; object-fit: contain; }

        /* --- CARDS & UI --- */
        .card { 
            background: var(--white); padding: 25px; border-radius: 12px; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; 
        }

        h2, h3 { margin-top: 0; color: var(--umsnh-blue); display: flex; align-items: center; gap: 10px; }

        .btn-back {
            display: inline-flex; align-items: center; gap: 5px; text-decoration: none; 
            color: #64748b; font-weight: bold; font-size: 0.9rem; margin-bottom: 20px;
        }
        .btn-back:hover { color: var(--umsnh-blue); }

        .profile-header {
            display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 20px;
        }
        .student-info h1 { margin: 0; font-size: 1.5rem; color: var(--text-dark); }
        .student-meta { color: #64748b; font-size: 0.9rem; margin-top: 5px; }

        .stats-row { display: flex; gap: 20px; margin-top: 20px; flex-wrap: wrap; }
        .stat-box {
            background: #f8fafc; padding: 15px 25px; border-radius: 8px; border-left: 4px solid var(--accent);
            flex: 1; min-width: 150px;
        }
        .stat-val { font-size: 1.8rem; font-weight: bold; color: var(--umsnh-blue); display: block; }
        .stat-label { font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: bold; }

        /* Table */
        table { width: 100%; border-collapse: collapse; min-width: 600px; font-size: 0.9rem; }
        th { text-align: left; padding: 12px; background: #f8fafc; color: #64748b; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: bold; }
        .bg-success { background: #dcfce7; color: #166534; }
        .bg-warning { background: #fef9c3; color: #854d0e; }

        .alert-success { background: #dcfce7; color: #166534; padding: 15px; border-radius: 8px; margin-bottom: 20px; }

        /* Botón de Acción */
        .btn-action {
            text-decoration: none; background: var(--umsnh-blue); color: white;
            padding: 6px 12px; border-radius: 6px; font-size: 0.85rem; font-weight: bold;
            transition: 0.2s; display: inline-flex; align-items: center; gap: 5px;
        }
        .btn-action:hover { background: #0f172a; }
    </style>
</head>
<body>

<div class="page-wrapper">
    <div class="sidebar">
        <h3 style="color:white; margin-bottom:5px;">Panel Docente</h3>
        <p style="font-size:0.8rem; opacity:0.7; margin-bottom:30px;">
            <?php echo htmlspecialchars($_SESSION['nombre']); ?>
        </p>
        <nav>
            <a href="profesor.php" class="nav-link active"><i class="fa-solid fa-users"></i> Gestión Alumnos</a>
            <a href="lecturas_gestion_profesor.php" class="nav-link"><i class="fa-solid fa-book-medical"></i> Mis Lecturas</a>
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
            <h2 style="margin: 0 0 0 auto; font-size: 1.2rem; color: #475569;">Expediente del Alumno</h2>
        </div>

        <a href="profesor.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Volver al listado</a>

        <?php if (isset($mensaje)): ?>
            <div class="alert-success"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="profile-header">
                <div class="student-info">
                    <h1><?php echo htmlspecialchars($alumno['nombre'] . ' ' . $alumno['apellido']); ?></h1>
                    <div class="student-meta">
                        <i class="fa-solid fa-envelope"></i> <?php echo htmlspecialchars($alumno['email']); ?> &nbsp;|&nbsp; 
                        <i class="fa-solid fa-clock"></i> Último acceso: <?php echo $alumno['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($alumno['ultimo_acceso'])) : 'Nunca'; ?>
                    </div>
                </div>
                <div>
                    <form method="POST" onsubmit="return confirm('¿Restaurar contraseña?');">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="reset_pass" value="1">
                        <button type="submit" style="background:#fef3c7; color:#92400e; border:1px solid #fcd34d; padding:8px 15px; border-radius:6px; cursor:pointer; font-weight:bold;">
                            <i class="fa-solid fa-key"></i> Restaurar Clave
                        </button>
                    </form>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-box">
                    <span class="stat-val"><?php echo number_format($stats['promedio'] ?? 0, 1); ?></span>
                    <span class="stat-label">Promedio General</span>
                </div>
                <div class="stat-box" style="border-left-color: var(--success);">
                    <span class="stat-val"><?php echo $stats['completadas'] ?? 0; ?></span>
                    <span class="stat-label">Lecturas Completadas</span>
                </div>
                <div class="stat-box" style="border-left-color: var(--warning);">
                    <span class="stat-val"><?php echo count($actividades); ?></span>
                    <span class="stat-label">Actividades Asignadas</span>
                </div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr; gap: 20px;">
            <?php if (!empty($actividades)): ?>
            <div class="card">
                <h3><i class="fa-solid fa-chart-line"></i> Tendencia de Aprendizaje</h3>
                <div style="height: 250px;">
                    <canvas id="studentChart"></canvas>
                </div>
            </div>
            <?php endif; ?>

            <div class="card">
                <h3><i class="fa-solid fa-list-check"></i> Historial Detallado</h3>
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Lectura</th>
                                <th>Estado</th>
                                <th>Fecha Inicio</th>
                                <th>Finalizado</th>
                                <th>Calificación</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($actividades as $act): 
                                $esFinal = in_array($act['estado'], ['completada', 'evaluada']);
                                $calif = ($act['puntuacion_maxima'] > 0) ? ($act['puntuacion_total']/$act['puntuacion_maxima'])*10 : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($act['titulo']); ?></strong></td>
                                <td>
                                    <span class="badge <?php echo $esFinal ? 'bg-success' : 'bg-warning'; ?>">
                                        <?php echo ucfirst($act['estado']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d/m/y', strtotime($act['fecha_inicio'])); ?></td>
                                <td><?php echo $act['fecha_finalizacion'] ? date('d/m/y', strtotime($act['fecha_finalizacion'])) : '--'; ?></td>
                                <td>
                                    <?php if($esFinal): ?>
                                        <span style="font-weight:bold; color: <?php echo $calif >= 6 ? '#166534' : '#dc2626'; ?>">
                                            <?php echo number_format($calif, 1); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color:#cbd5e1;">--</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($esFinal): ?>
                                        <a href="revisar_resultado_alumno.php?lectura_id=<?php echo $act['lectura_id']; ?>&estudiante_id=<?php echo $student_id; ?>" class="btn-action">
                                            <i class="fa-solid fa-magnifying-glass"></i> Revisar
                                        </a>
                                    <?php else: ?>
                                        <span style="font-size:0.8rem; color:#94a3b8; font-style:italic;">En proceso</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($actividades)): ?>
                                <tr><td colspan="6" style="text-align:center; padding:20px;">Sin actividad registrada.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
    <?php if (!empty($actividades)): ?>
    const ctx = document.getElementById('studentChart').getContext('2d');
    
    // Preparar datos (invertir array para orden cronológico)
    const labels = [<?php 
        $data_rev = array_reverse(array_slice($actividades, 0, 10));
        foreach($data_rev as $d) echo "'" . substr(htmlspecialchars($d['titulo']), 0, 10) . "...',"; 
    ?>];
    
    const data = [<?php 
        foreach($data_rev as $d) {
            $val = ($d['puntuacion_maxima'] > 0) ? ($d['puntuacion_total']/$d['puntuacion_maxima'])*10 : 0;
            echo number_format($val, 1) . ",";
        }
    ?>];

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Calificación (0-10)',
                data: data,
                borderColor: '#10316b',
                backgroundColor: 'rgba(16, 49, 107, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { min: 0, max: 10 } }
        }
    });
    <?php endif; ?>
</script>

</body>
</html>
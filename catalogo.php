<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

// Verificación de que el usuario es estudiante
$user_id = $_SESSION['user_id'];

// 1. CONSULTA: Obtener lecturas y el progreso específico del alumno
$sql = "SELECT 
            l.id, l.titulo, l.resumen_es, l.autor, l.nivel_dificultad, l.tiempo_estimado_min,
            pe.estado, pe.porcentaje, pe.puntuacion_total
        FROM lecturas l
        LEFT JOIN progreso_estudiantes pe ON l.id = pe.lectura_id AND pe.estudiante_id = ?
        WHERE l.activo = TRUE
        ORDER BY l.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$user_id]);
$lecturas = $stmt->fetchAll();

// 2. CONTADORES PARA RESUMEN
$completadas = 0;
foreach($lecturas as $l) { 
    if($l['estado'] == 'completada' || $l['estado'] == 'evaluada') $completadas++; 
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catálogo de Lecturas - Facultad de Medicina</title>
    <style>
        /* ... (Se mantienen los estilos anteriores) ... */
        body { font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f0f4f8; margin: 0; color: #333; line-height: 1.5; }
        header { background: #2c3e50; color: white; padding: 1rem 1.5rem; display: flex; flex-direction: column; gap: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        
        @media (min-width: 600px) {
            header { flex-direction: row; justify-content: space-between; align-items: center; padding: 1rem 5%; }
        }

        .container { padding: 1.5rem; max-width: 1200px; margin: 0 auto; }
        .stats-bar { display: flex; flex-direction: column; gap: 15px; margin-bottom: 2rem; }
        @media (min-width: 768px) { .stats-bar { flex-direction: row; } }

        .stat-card { background: white; padding: 15px 20px; border-radius: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); flex: 1; border-left: 4px solid #3498db; }
        .lecturas-grid { display: grid; grid-template-columns: 1fr; gap: 20px; }
        @media (min-width: 650px) { .lecturas-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (min-width: 1000px) { .lecturas-grid { grid-template-columns: repeat(3, 1fr); } }

        .lectura-card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.08); display: flex; flex-direction: column; }
        .card-content { padding: 20px; flex-grow: 1; }
        .card-footer { padding: 15px 20px; background: #f8f9fa; border-top: 1px solid #eee; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }

        .btn-abrir { background: #3498db; color: white; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: bold; font-size: 0.9rem; text-align: center; flex-grow: 1; }
        
        /* Estilo para botón inhabilitado */
        .btn-disabled { 
            background: #bdc3c7; 
            color: #ffffff; 
            cursor: not-allowed; 
            pointer-events: none; /* Evita clics */
            text-decoration: none;
        }

        .nav-link { color: #ecf0f1; text-decoration: none; margin: 0 10px; font-weight: 500; }
        .nav-link:hover { color: #3498db; }
    </style>
</head>
<body>

<header>
    <div class="logo"><strong>UMSNH</strong> | Medicina</div>
    <nav style="font-size: 0.9rem;">
        <a href="dashboards/alumno.php" class="nav-link">📊 Mi Progreso</a> | 
        <span>Hola, <strong><?php echo htmlspecialchars($_SESSION['nombre']); ?></strong></span> | 
        <a href="logout.php" style="color: #ff7675; text-decoration: none; font-weight: bold;">Cerrar Sesión</a>
    </nav>
</header>

<div class="container">
    <div class="welcome-section">
        <h1>Mi Biblioteca Científica</h1>
        <p style="color: #666;">Selecciona un artículo para comenzar tu análisis.</p>
    </div>

    <div class="stats-bar">
        <div class="stat-card">
            <span style="display:block; font-size: 0.8rem; color: #7f8c8d; text-transform: uppercase;">Disponibles</span>
            <strong style="font-size: 1.4rem;"><?php echo count($lecturas); ?> artículos</strong>
        </div>
        <div class="stat-card" style="border-left-color: #27ae60;">
            <span style="display:block; font-size: 0.8rem; color: #7f8c8d; text-transform: uppercase;">Progreso</span>
            <strong style="font-size: 1.4rem;"><?php echo $completadas; ?> completados</strong>
        </div>
    </div>

    <div class="lecturas-grid">
        <?php foreach($lecturas as $l): 
            // Determinar si la lectura está finalizada
            $estaFinalizada = ($l['estado'] == 'completada' || $l['estado'] == 'evaluada');
        ?>
            <div class="lectura-card">
                <div class="card-content">
                    <span class="badge nivel-<?php echo $l['nivel_dificultad']; ?>">
                        <?php echo $l['nivel_dificultad']; ?>
                    </span>
                    <h3 style="margin: 12px 0; color: #2c3e50;"><?php echo htmlspecialchars($l['titulo']); ?></h3>
                    <p style="font-size: 0.8rem; color: #7f8c8d;">
                        👤 <?php echo htmlspecialchars($l['autor']); ?>
                    </p>
                </div>

                <div class="card-footer">
                    <span class="status-tag">
                        <?php 
                            if(!$l['estado'] || $l['estado'] == 'no_iniciada') echo "○ Pendiente";
                            elseif($l['estado'] == 'en_progreso') echo "◑ En progreso";
                            else echo "● Finalizada";
                        ?>
                    </span>

                    <?php if ($estaFinalizada): ?>
                        <span class="btn-abrir btn-disabled">Completado</span>
                    <?php else: ?>
                        <a href="ver_lectura.php?id=<?php echo $l['id']; ?>" class="btn-abrir">
                            <?php echo ($l['estado'] == 'en_progreso') ? 'Continuar' : 'Leer ahora'; ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

</body>
</html>
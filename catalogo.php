<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

// Verificación de usuario
$user_id = $_SESSION['user_id'];

// 1. CONSULTA: Obtener lecturas y el progreso del alumno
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

// 2. CONTADORES SIMPLES
$total_lecturas = count($lecturas);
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
    <title>Biblioteca - SLCFM</title>
    <style>
        :root {
            --umsnh-blue: #10316b;
            --accent: #00b4d8;
            --bg-light: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #27ae60;
            --warning: #f59e0b;
            --danger: #ef4444;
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

        /* Rutas ajustadas para la raíz */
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
            color: var(--danger);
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

        /* --- CONTENEDOR PRINCIPAL --- */
        .container { padding: 20px; max-width: 1200px; margin: 0 auto; }

        /* Banner de Bienvenida / Stats */
        .hero-stats {
            background: var(--white);
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            align-items: center;
        }

        .stat-item {
            border-left: 4px solid var(--accent);
            padding-left: 15px;
        }
        .stat-item strong { display: block; font-size: 1.5rem; color: var(--umsnh-blue); }
        .stat-item span { font-size: 0.85rem; color: #64748b; text-transform: uppercase; font-weight: bold; }

        /* GRID DE LECTURAS */
        .lecturas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
        }

        .lectura-card {
            background: var(--white);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            transition: transform 0.2s, box-shadow 0.2s;
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .lectura-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.08);
        }

        .card-body {
            padding: 20px;
            flex-grow: 1;
        }

        .badge-nivel {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 10px;
            display: block;
        }

        h3 {
            margin: 0 0 10px 0;
            color: var(--umsnh-blue);
            font-size: 1.1rem;
            line-height: 1.4;
        }

        .autor-text {
            font-size: 0.85rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .card-footer {
            padding: 15px 20px;
            background: #f8fafc;
            border-top: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .status-dot {
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .status-pendiente { color: #64748b; }
        .status-progreso { color: var(--warning); }
        .status-finalizada { color: var(--text-dark); }

        .btn-action {
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: bold;
            transition: 0.2s;
        }

        .btn-leer {
            background: var(--accent);
            color: white;
        }
        .btn-leer:hover { background: #0096c7; }

        .btn-continuar {
            background: var(--umsnh-blue);
            color: white;
        }
        
        .btn-disabled {
            background: #cbd5e1;
            color: white;
            cursor: default;
            pointer-events: none;
        }

        @media (min-width: 900px) {
            header { flex-direction: column; }
            .header-top { flex-direction: row; }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<header>
    <div class="header-top">
        <div class="logos-area">
            <img src="assets/img/logo_umsnh.svg" alt="UMSNH" class="logo-img">
            <img src="assets/img/logo_idiomas.png" alt="Idiomas" class="logo-img">
        </div>
        
        <div class="user-controls">
            <span>Hola, <strong><?php echo htmlspecialchars(explode(' ', $_SESSION['nombre'])[0]); ?></strong></span>
            <a href="logout.php" class="btn-logout">Cerrar Sesión</a>
        </div>
    </div>
    
    <div class="nav-bar">
        <a href="dashboards/alumno.php" class="nav-item">📊 Mi Dashboard</a>
        <a href="catalogo.php" class="nav-item active">📚 Biblioteca de Lecturas</a>
    </div>
</header>

<div class="container">
    
    <div style="margin-bottom: 25px;">
        <h1 style="color: var(--text-dark); margin-bottom: 5px;">Mi Biblioteca Científica</h1>
        <p style="color: #64748b; margin-top: 0;">Selecciona un artículo para comenzar tu análisis.</p>
    </div>

    <div class="hero-stats">
        <div class="stat-item">
            <span>Disponibles</span>
            <strong><?php echo $total_lecturas; ?> artículos</strong>
        </div>
        <div class="stat-item" style="border-left-color: var(--success);">
            <span>Progreso</span>
            <strong><?php echo $completadas; ?> completados</strong>
        </div>
    </div>

    <div class="lecturas-grid">
        <?php foreach($lecturas as $l): 
            $estado = $l['estado'] ?? 'no_iniciada';
            $esFinalizada = ($estado == 'completada' || $estado == 'evaluada');
            $esProgreso = ($estado == 'en_progreso');
        ?>
            <div class="lectura-card">
                <div class="card-body">
                    <span class="badge-nivel">
                        <?php echo htmlspecialchars($l['nivel_dificultad']); ?>
                    </span>
                    <h3><?php echo htmlspecialchars($l['titulo']); ?></h3>
                    <div class="autor-text">
                        <i class="fa-solid fa-user-pen"></i> 
                        <?php echo htmlspecialchars($l['autor']); ?>
                    </div>
                </div>

                <div class="card-footer">
                    <?php if($esFinalizada): ?>
                        <div class="status-dot status-finalizada">
                            <i class="fa-solid fa-circle-check"></i> Finalizada
                        </div>
                        <span class="btn-action btn-disabled">Completado</span>
                    
                    <?php elseif($esProgreso): ?>
                        <div class="status-dot status-progreso">
                            <i class="fa-solid fa-circle-half-stroke"></i> En progreso
                        </div>
                        <a href="ver_lectura.php?id=<?php echo $l['id']; ?>" class="btn-action btn-continuar">Continuar</a>
                    
                    <?php else: ?>
                        <div class="status-dot status-pendiente">
                            <i class="fa-regular fa-circle"></i> Pendiente
                        </div>
                        <a href="ver_lectura.php?id=<?php echo $l['id']; ?>" class="btn-action btn-leer">Leer ahora</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if(empty($lecturas)): ?>
        <div style="text-align:center; padding: 50px; color: #94a3b8;">
            <i class="fa-solid fa-book-open" style="font-size: 3rem; margin-bottom: 15px;"></i>
            <p>No hay lecturas disponibles en este momento.</p>
        </div>
    <?php endif; ?>

</div>

</body>
</html>
<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

$lectura_id = $_GET['id'] ?? null;
$user_id = $_SESSION['user_id'];

if (!$lectura_id) {
    header("Location: catalogo.php");
    exit;
}

// 1. OBTENER INFORMACIÓN DE LA LECTURA
$stmt = $pdo->prepare("SELECT * FROM lecturas WHERE id = ? AND activo = TRUE");
$stmt->execute([$lectura_id]);
$lectura = $stmt->fetch();

if (!$lectura) {
    die("Lectura no encontrada o no disponible.");
}

// 2. REGISTRAR INICIO O ACTUALIZAR PROGRESO
$sql_progreso = "INSERT INTO progreso_estudiantes (estudiante_id, lectura_id, estado, fecha_inicio, intentos) 
                 VALUES (?, ?, 'en_progreso', CURRENT_TIMESTAMP, 1)
                 ON DUPLICATE KEY UPDATE 
                 estado = 'en_progreso', 
                 fecha_inicio = IFNULL(fecha_inicio, CURRENT_TIMESTAMP),
                 intentos = intentos + 1";
$stmt_progreso = $pdo->prepare($sql_progreso);
$stmt_progreso->execute([$user_id, $lectura_id]);

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($lectura['titulo']); ?> - Modo Lectura</title>
    <style>
        :root { 
            --bg-med: #f4f7f9; 
            --text-med: #2c3e50; 
            --accent: #3498db; 
            --white: #ffffff;
        }

        /* Estilos Base (Mobile First) */
        body { 
            font-family: 'Georgia', serif; 
            background-color: var(--bg-med); 
            color: var(--text-med); 
            line-height: 1.6; 
            margin: 0; 
            -webkit-font-smoothing: antialiased;
        }

        /* Barra Superior Responsiva */
        .top-bar { 
            background: var(--white); 
            padding: 10px 15px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            position: sticky; 
            top: 0; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.05); 
            z-index: 100; 
        }

        .btn-back { 
            text-decoration: none; 
            color: #7f8c8d; 
            font-family: sans-serif; 
            font-size: 0.85rem; 
            font-weight: bold;
        }

        .timer-display { 
            font-family: sans-serif; 
            font-weight: bold; 
            color: var(--accent); 
            background: #e1f0fa; 
            padding: 4px 12px; 
            border-radius: 20px; 
            font-size: 0.85rem;
        }

        /* Contenedor de Lectura Adaptable */
        .reading-container { 
            width: 100%;
            max-width: 800px; /* Longitud de línea óptima para lectura */
            margin: 0 auto; 
            background: var(--white); 
            padding: 25px 20px; /* Padding reducido en móvil */
            box-sizing: border-box;
            min-height: 100vh;
        }

        @media (min-width: 768px) {
            .reading-container {
                margin: 30px auto;
                padding: 50px 70px;
                border-radius: 8px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            }
        }

        h1 { 
            font-family: sans-serif; 
            line-height: 1.2; 
            color: #1a202c; 
            font-size: 1.6rem;
            margin: 20px 0 10px 0; 
        }

        @media (min-width: 768px) {
            h1 { font-size: 2.2rem; }
        }

        .metadata { 
            font-family: sans-serif; 
            color: #718096; 
            font-size: 0.85rem; 
            margin-bottom: 25px; 
            border-bottom: 1px solid #edf2f7; 
            padding-bottom: 15px; 
            line-height: 1.4;
        }
        
        /* El texto principal es lo más importante */
        .article-text { 
            font-size: 1.1rem; 
            text-align: left; /* Mejor legibilidad en pantallas pequeñas que justify */
            white-space: pre-line; 
            color: #333;
        }

        @media (min-width: 768px) {
            .article-text { 
                font-size: 1.2rem; 
                text-align: justify; 
            }
        }
        
        /* Box de Interpretación Rápida */
        .quick-view { 
            background: #fffaf0; 
            border-left: 4px solid #f6ad55; 
            padding: 15px; 
            margin: 25px 0; 
            font-family: sans-serif; 
            font-size: 0.9rem; 
            border-radius: 0 4px 4px 0;
        }

        /* Botón de Acción */
        .footer-nav { 
            text-align: center; 
            margin-top: 40px; 
            padding: 30px 0 60px 0; 
            border-top: 1px solid #eee;
        }

        .btn-next { 
            background: var(--accent); 
            color: white; 
            text-decoration: none; 
            padding: 16px 30px; 
            border-radius: 50px; 
            font-family: sans-serif; 
            font-weight: bold; 
            font-size: 1rem; 
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3); 
            transition: 0.3s; 
            display: block; /* Botón ancho completo en móvil */
        }

        @media (min-width: 480px) {
            .btn-next { display: inline-block; padding: 18px 40px; }
        }

        .btn-next:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4); 
            background: #2980b9;
        }
    </style>
</head>
<body>

<div class="top-bar">
    <a href="catalogo.php" class="btn-back">← Catálogo</a>
    <div class="timer-display" id="timer">00:00</div>
</div>

<div class="reading-container">
    <div class="metadata">
        <span>Publicado en: <strong><?php echo htmlspecialchars($lectura['fuente']); ?></strong> (<?php echo $lectura['anio_publicacion']; ?>)</span><br>
        <span>Autor: <?php echo htmlspecialchars($lectura['autor']); ?></span>
    </div>

    <h1><?php echo htmlspecialchars($lectura['titulo']); ?></h1>
    
    <div class="quick-view">
        <strong>💡 Interpretación Rápida:</strong><br>
        <?php echo nl2br(htmlspecialchars($lectura['interpretacion_rapida'])); ?>
    </div>

    <div class="article-text">
        <?php echo htmlspecialchars($lectura['texto_principal']); ?>
    </div>

    <div class="footer-nav">
        <p style="font-family: sans-serif; color: #a0aec0; margin-bottom: 20px; font-size: 0.9rem;">
            ¿Has terminado de leer y analizar el texto?
        </p>
        <a href="actividades.php?id=<?php echo $lectura_id; ?>" class="btn-next">Comenzar Evaluación →</a>
    </div>
</div>

<script>
    let seconds = 0;
    const timerElement = document.getElementById('timer');

    setInterval(() => {
        seconds++;
        let mins = Math.floor(seconds / 60);
        let secs = seconds % 60;
        timerElement.innerText = `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
    }, 1000);
</script>

</body>
</html>
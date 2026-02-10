<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

// 1. VALIDACIÓN SEGURA
$lectura_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$lectura_id) {
    header("Location: catalogo.php");
    exit;
}

// 2. OBTENER INFORMACIÓN DE LA LECTURA
$stmt = $pdo->prepare("SELECT * FROM lecturas WHERE id = ? AND activo = TRUE");
$stmt->execute([$lectura_id]);
$lectura = $stmt->fetch();

if (!$lectura) {
    die("Error: La lectura solicitada no existe o no está disponible.");
}

// 3. REGISTRAR PROGRESO
$sql_progreso = "INSERT INTO progreso_estudiantes (estudiante_id, lectura_id, estado, fecha_inicio, intentos) 
                 VALUES (?, ?, 'en_progreso', CURRENT_TIMESTAMP, 1)
                 ON DUPLICATE KEY UPDATE 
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
    <title><?php echo htmlspecialchars($lectura['titulo']); ?> - SLCFM</title>
    <style>
        :root { 
            --bg-med: #f4f7f9; 
            --text-med: #2c3e50; 
            --accent: #3498db; 
            --white: #ffffff;
            --umsnh-blue: #10316b; /* Azul institucional aproximado */
        }

        body { 
            font-family: 'Georgia', 'Times New Roman', serif;
            background-color: var(--bg-med); 
            color: var(--text-med); 
            line-height: 1.8;
            margin: 0; 
        }

        /* --- HEADER INSTITUCIONAL --- */
        .top-bar { 
            background: var(--white); 
            padding: 15px 5%; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            border-bottom: 4px solid var(--umsnh-blue);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky; 
            top: 0; 
            z-index: 100; 
        }

        .logos-container {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        /* Ajusta la altura de los logos para que se vean uniformes */
        .logo-img {
            height: 55px; 
            width: auto;
            object-fit: contain;
        }

        .nav-controls {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .btn-back { 
            text-decoration: none; 
            color: #7f8c8d; 
            font-family: sans-serif; 
            font-size: 0.9rem; 
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .btn-back:hover { color: var(--umsnh-blue); }

        .timer-display { 
            font-family: 'Courier New', monospace; 
            font-weight: bold; 
            color: var(--umsnh-blue); 
            background: #e1f0fa; 
            padding: 5px 12px; 
            border-radius: 4px; 
            font-size: 0.9rem;
        }

        /* --- HOJA DE LECTURA --- */
        .reading-sheet { 
            width: 100%;
            max-width: 900px;
            margin: 30px auto; 
            background: var(--white); 
            padding: 60px 80px; 
            box-sizing: border-box;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border-radius: 2px;
        }

        h1 { 
            font-family: 'Arial', sans-serif; 
            line-height: 1.3; 
            color: #1a202c; 
            font-size: 2rem;
            margin-top: 0;
            text-align: center;
        }

        .metadata { 
            font-family: sans-serif; 
            color: #718096; 
            font-size: 0.85rem; 
            text-align: center;
            margin-bottom: 40px; 
            border-bottom: 1px solid #edf2f7; 
            padding-bottom: 20px; 
        }

        /* --- TEXTO PRINCIPAL (JUSTIFICADO Y LIMPIO) --- */
        .article-text { 
            font-size: 1.15rem; 
            color: #2d3748;
            text-align: justify;       /* Solicitado: Justificado */
            text-justify: inter-word;
            white-space: normal;       /* Permite que el navegador ajuste los saltos */
            line-height: 2;            /* Interlineado amplio para lectura cómoda */
        }

        /* --- FOOTER --- */
        .footer-nav { 
            text-align: center; 
            margin-top: 60px; 
            padding-top: 30px; 
            border-top: 1px solid #eee;
        }

        .btn-next { 
            background: var(--accent); 
            color: white; 
            text-decoration: none; 
            padding: 16px 45px; 
            border-radius: 50px; 
            font-family: sans-serif; 
            font-weight: bold; 
            font-size: 1.1rem; 
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.4); 
            transition: all 0.3s; 
            display: inline-block;
        }

        .btn-next:hover { 
            transform: translateY(-3px); 
            background: #2980b9; 
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.5);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .reading-sheet { padding: 30px 20px; margin: 0; box-shadow: none; }
            .top-bar { flex-direction: column; gap: 10px; }
            .logo-img { height: 40px; }
            .article-text { font-size: 1.05rem; }
        }
    </style>
</head>
<body>

<div class="top-bar">
    <div class="logos-container">
        <img src="assets/img/logo_umsnh.svg" alt="Escudo UMSNH" class="logo-img" title="Universidad Michoacana">
        <img src="assets/img/logo_idiomas.png" alt="Idiomas" class="logo-img" title="Coordinación de Idiomas">
    </div>

    <div class="nav-controls">
        <div class="timer-display" id="timer">00:00</div>
        <a href="catalogo.php" class="btn-back">← Volver</a>
    </div>
</div>

<div class="reading-sheet">
    <div class="metadata">
        <span>PUBLICADO EN: <strong><?php echo htmlspecialchars($lectura['fuente']); ?></strong> (<?php echo htmlspecialchars($lectura['anio_publicacion']); ?>)</span><br>
        <span style="text-transform: uppercase; letter-spacing: 1px; font-size: 0.75rem; margin-top: 5px; display:block;">
            AUTOR: <?php echo htmlspecialchars($lectura['autor']); ?>
        </span>
    </div>

    <h1><?php echo htmlspecialchars($lectura['titulo']); ?></h1>
    
    <div class="article-text">
        <?php 
        // --- LIMPIEZA DE TEXTO (ANTI-SERPIENTE) ---
        // 1. Sanitizar (Seguridad)
        $texto_seguro = htmlspecialchars($lectura['texto_principal'], ENT_QUOTES, 'UTF-8');

        // 2. Normalizar saltos de línea
        $texto_seguro = str_replace(["\r\n", "\r"], "\n", $texto_seguro);

        // 3. Proteger párrafos reales (doble salto)
        $marcador_parrafo = "[[PARRAFO_REAL]]";
        $texto_seguro = preg_replace("/\n{2,}/", $marcador_parrafo, $texto_seguro);

        // 4. Eliminar saltos simples (basura) para permitir el justificado CSS
        $texto_seguro = str_replace("\n", " ", $texto_seguro);

        // 5. Restaurar párrafos
        $texto_final = str_replace($marcador_parrafo, "<br><br>", $texto_seguro);

        echo $texto_final; 
        ?>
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
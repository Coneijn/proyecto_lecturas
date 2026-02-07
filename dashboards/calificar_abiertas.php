<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

if ($_SESSION['tipo'] !== 'profesor' && $_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";

// 1. LÓGICA: PROCESAR CALIFICACIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['calificar'])) {
    $respuesta_id = $_POST['respuesta_id'];
    $puntuacion = $_POST['puntuacion'];
    $comentario = trim($_POST['comentario']);

    try {
        $stmt = $pdo->prepare("
            UPDATE respuestas_estudiantes 
            SET puntuacion = ?, comentario_profesor = ?, revisado = 1, fecha_revision = CURRENT_TIMESTAMP 
            WHERE id = ?
        ");
        $stmt->execute([$puntuacion, $comentario, $respuesta_id]);
        $mensaje = "✅ Respuesta calificada correctamente.";
    } catch (PDOException $e) {
        $mensaje = "❌ Error al calificar: " . $e->getMessage();
    }
}

// 2. CONSULTA: OBTENER RESPUESTAS PENDIENTES
$pendientes = $pdo->query("
    SELECT 
        re.id as resp_id, 
        re.respuesta, 
        re.puntos_posibles,
        u.nombre, u.apellido, 
        l.titulo as lectura_titulo,
        pa.pregunta_texto, 
        pa.guia_respuesta,
        pa.tipo as tipo_pregunta
    FROM respuestas_estudiantes re
    JOIN usuarios u ON re.estudiante_id = u.id
    JOIN lecturas l ON re.lectura_id = l.id
    JOIN preguntas_abiertas pa ON re.pregunta_abierta_id = pa.id
    WHERE re.tipo_ejercicio = 'abierta' AND re.revisado = 0
    ORDER BY re.fecha_respuesta ASC
")->fetchAll();

$num_lecturas = $pdo->query("SELECT COUNT(*) FROM lecturas")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calificar - SLCFM | UMSNH</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #3498db;
            --secondary: #1a202c;
            --bg: #f4f7f6;
            --success: #27ae60;
            --warning: #f39c12;
            --white: #ffffff;
        }

        body { 
            font-family: 'Segoe UI', system-ui, sans-serif; 
            background: var(--bg); 
            margin: 0; 
            color: #2d3748;
        }

        /* --- Navegación Adaptativa --- */
        .sidebar { display: none; } /* Oculto en móvil */

        .mobile-header {
            background: var(--secondary);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .main { padding: 20px; box-sizing: border-box; }

        /* --- Tarjetas de Respuesta --- */
        .card-respuesta { 
            background: var(--white); 
            padding: 20px; 
            border-radius: 15px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.05); 
            margin-bottom: 25px; 
            border-left: 6px solid var(--primary);
        }

        .info-header { 
            font-size: 0.85rem; 
            color: #718096; 
            border-bottom: 1px solid #edf2f7; 
            padding-bottom: 10px; 
            margin-bottom: 15px; 
        }

        .pregunta-box { 
            background: #f8fafc; 
            padding: 15px; 
            border-radius: 10px; 
            margin-bottom: 15px; 
            border: 1px solid #e2e8f0;
        }

        .respuesta-alumno { 
            background: #ebf8ff; 
            padding: 15px; 
            border-radius: 10px; 
            border: 1px solid #bee3f8; 
            line-height: 1.6; 
            margin-bottom: 20px;
            color: #2c5282;
        }

        .guia-box { 
            background: #fffaf0; 
            padding: 12px; 
            border: 1px dashed #f6ad55; 
            border-radius: 10px; 
            font-size: 0.9rem; 
            margin-bottom: 20px; 
        }

        /* --- Formulario de Calificación (Stack en móvil) --- */
        .calif-form { 
            display: flex; 
            flex-direction: column; 
            gap: 15px; 
            background: #f8fafc; 
            padding: 20px; 
            border-radius: 12px;
        }

        .input-group label { display: block; font-size: 0.85rem; font-weight: bold; margin-bottom: 5px; }
        
        input[type="number"] { 
            width: 100%; 
            padding: 12px; 
            border-radius: 8px; 
            border: 1px solid #cbd5e0; 
            font-size: 1rem;
        }

        textarea { 
            width: 100%; 
            padding: 12px; 
            border-radius: 8px; 
            border: 1px solid #cbd5e0; 
            min-height: 80px; 
            font-family: inherit;
            box-sizing: border-box;
        }

        .btn-check { 
            background: var(--success); 
            color: white; 
            border: none; 
            padding: 15px; 
            border-radius: 8px; 
            cursor: pointer; 
            font-weight: bold; 
            font-size: 1rem;
            transition: 0.3s;
        }

        /* --- Desktop Queries --- */
        @media (min-width: 1024px) {
            .mobile-header { display: none; }
            .sidebar { 
                display: block; width: 260px; background: var(--secondary); 
                color: white; min-height: 100vh; padding: 30px 20px; position: fixed; 
            }
            .main { margin-left: 300px; padding: 40px; }
            .calif-form { flex-direction: row; align-items: flex-end; }
            .calif-form .input-group { width: 150px; }
            .btn-check { padding: 12px 25px; }
            input[type="number"] { width: 100px; }
        }

        /* Botones Flotantes */
        .fab-back {
            position: fixed;
            bottom: 25px;
            right: 25px;
            width: 56px;
            height: 56px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            text-decoration: none;
            z-index: 999;
        }
        @media (min-width: 1024px) { .fab-back { display: none; } }
    </style>
</head>
<body>

<div class="mobile-header">
    <div style="font-weight: 800;">SLCFM | Calificar</div>
    <div style="font-size: 0.8rem;">Pendientes: <?php echo count($pendientes); ?></div>
</div>

<div class="sidebar">
    <h3 style="margin: 0;">Panel Docente</h3>
    <hr style="border: 0; border-top: 1px solid #2d3748; margin: 20px 0;">
    <nav>
        <a href="profesor.php" style="color: #a0aec0; text-decoration: none; display: block; padding: 10px;"><i class="fa-solid fa-house"></i> Inicio</a>
        <a href="calificar_abiertas.php" style="color: white; text-decoration: none; display: block; padding: 10px; background: var(--primary); border-radius: 8px;"><i class="fa-solid fa-pen-to-square"></i> Calificar Respuestas</a>
        <a href="lecturas_gestion_profesor.php" style="color: #a0aec0; text-decoration: none; display: block; padding: 10px;"><i class="fa-solid fa-book"></i> Gestionar Lecturas</a>
    </nav>
</div>

<div class="main">
    <h1 style="margin-top: 0; font-size: 1.8rem;">Evaluación de Respuestas</h1>

    <?php if ($mensaje): ?>
        <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 5px solid var(--success);">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($pendientes)): ?>
        <div class="card-respuesta" style="text-align: center; padding: 50px 20px;">
            <i class="fa-solid fa-circle-check" style="font-size: 3rem; color: var(--success); margin-bottom: 15px;"></i>
            <h3>¡Todo al día!</h3>
            <p>No hay respuestas esperando revisión.</p>
            <a href="profesor.php" class="btn-check" style="text-decoration: none; display: inline-block;">Volver al Inicio</a>
        </div>
    <?php else: ?>
        <?php foreach ($pendientes as $p): 
            $respuesta_decode = json_decode($p['respuesta'], true);
            $texto_alumno = is_array($respuesta_decode) ? ($respuesta_decode['texto'] ?? $p['respuesta']) : $p['respuesta'];
        ?>
            <div class="card-respuesta" data-aos="fade-up">
                <div class="info-header">
                    <i class="fa-solid fa-user"></i> <?php echo $p['nombre'] . " " . $p['apellido']; ?><br>
                    <i class="fa-solid fa-book-open"></i> <?php echo htmlspecialchars($p['lectura_titulo']); ?>
                </div>

                <div class="pregunta-box">
                    <span style="font-weight: bold; color: var(--primary);">Pregunta Académica:</span><br>
                    <?php echo htmlspecialchars($p['pregunta_texto']); ?>
                </div>

                <div class="respuesta-alumno">
                    <span style="font-weight: bold;">Análisis del Estudiante:</span><br>
                    <?php echo nl2br(htmlspecialchars($texto_alumno)); ?>
                </div>

                <?php if ($p['guia_respuesta']): ?>
                    <div class="guia-box">
                        <i class="fa-solid fa-lightbulb"></i> <strong>Criterios de Evaluación:</strong><br>
                        <?php echo htmlspecialchars($p['guia_respuesta']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="calif-form">
                    <input type="hidden" name="respuesta_id" value="<?php echo $p['resp_id']; ?>">
                    <div class="input-group">
                        <label>Puntaje (Máx <?php echo $p['puntos_posibles']; ?>):</label>
                        <input type="number" name="puntuacion" step="0.1" min="0" max="<?php echo $p['puntos_posibles']; ?>" required placeholder="0.0">
                    </div>
                    <textarea name="comentario" placeholder="Escribe aquí la retroalimentación técnica para el alumno..."></textarea>
                    <button type="submit" name="calificar" class="btn-check">
                        <i class="fa-solid fa-floppy-disk"></i> Guardar Nota
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<a href="profesor.php" class="fab-back">
    <i class="fa-solid fa-house"></i>
</a>

</body>
</html>
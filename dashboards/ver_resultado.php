<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

$lectura_id = $_GET['id'] ?? null;
$user_id = $_SESSION['user_id'];

if (!$lectura_id) {
    header("Location: catalogo.php");
    exit;
}

// 1. INFORMACIÓN GENERAL DEL PROGRESO
$stmt = $pdo->prepare("
    SELECT l.titulo, l.autor, pe.* FROM progreso_estudiantes pe
    JOIN lecturas l ON pe.lectura_id = l.id
    WHERE pe.estudiante_id = ? AND pe.lectura_id = ?
");
$stmt->execute([$user_id, $lectura_id]);
$progreso = $stmt->fetch();

if (!$progreso) die("No se encontró registro de esta actividad.");

// Calificación normalizada (0-10)
$calif_gral = ($progreso['puntuacion_maxima'] > 0) 
              ? ($progreso['puntuacion_total'] / $progreso['puntuacion_maxima']) * 10 
              : 0;

// 2. OBTENER RESPUESTAS AGRUPADAS (Incluimos la Guía de Respuesta para Autoevaluación)
$stmt = $pdo->prepare("
    SELECT 
        re.tipo_ejercicio, 
        re.*, 
        pa.pregunta_texto as enunciado_a,
        pa.guia_respuesta,
        pm.pregunta_en as enunciado_b,
        pm.opcion_a, pm.opcion_b, pm.opcion_c, pm.opcion_d,
        pm.respuesta_correcta as correcta_b
    FROM respuestas_estudiantes re
    LEFT JOIN preguntas_abiertas pa ON re.pregunta_abierta_id = pa.id
    LEFT JOIN preguntas_multiple pm ON re.ejercicio_id = pm.id AND re.tipo_ejercicio = 'multiple'
    WHERE re.estudiante_id = ? AND re.lectura_id = ?
");
$stmt->execute([$user_id, $lectura_id]);
$respuestas_agrupadas = $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

// 3. DATOS DE REFERENCIA PARA OTRAS SECCIONES
$ej_completar = $pdo->prepare("SELECT * FROM ejercicio_completar WHERE lectura_id = ?");
$ej_completar->execute([$lectura_id]);
$datos_c = $ej_completar->fetch();

$vocab_master = $pdo->prepare("SELECT id, termino_ingles, termino_espanol FROM vocabulario WHERE lectura_id = ?");
$vocab_master->execute([$lectura_id]);
$dict_vocab = $vocab_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

$ideas_master = $pdo->prepare("SELECT id, idea_texto FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?)");
$ideas_master->execute([$lectura_id]);
$dict_ideas = $ideas_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resultados: <?php echo htmlspecialchars($progreso['titulo']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #3498db; --success: #27ae60; --danger: #e74c3c;
            --warning: #f1c40f; --bg: #f4f7f9; --text: #2c3e50; --white: #ffffff;
        }

        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 0; line-height: 1.5; }
        .container { width: 100%; max-width: 800px; margin: 0 auto; padding: 10px; box-sizing: border-box; }
        
        header { background: var(--white); padding: 20px; text-align: center; border-bottom: 1px solid #ddd; }
        .btn-back { display: block; margin-bottom: 15px; color: var(--primary); text-decoration: none; font-weight: bold; font-size: 0.9rem; }

        .score-circle {
            width: 80px; height: 80px; border-radius: 50%;
            border: 6px solid <?php echo $calif_gral >= 6 ? 'var(--success)' : 'var(--danger)'; ?>;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 10px; font-size: 1.5rem; font-weight: bold;
        }

        .card { background: var(--white); border-radius: 12px; padding: 15px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        h2 { font-size: 1.1rem; border-bottom: 2px solid #eee; padding-bottom: 8px; margin-top: 0; color: var(--primary); }

        .eval-item { border-left: 4px solid #ddd; padding: 12px; margin-bottom: 15px; background: #fafafa; border-radius: 0 8px 8px 0; font-size: 0.95rem; }
        .correct { border-left-color: var(--success); background: #f0fff4; }
        .incorrect { border-left-color: var(--danger); background: #fff5f5; }
        .pending { border-left-color: var(--warning); background: #fffdf0; }

        .enunciado { font-weight: bold; display: block; margin-bottom: 5px; color: #4a5568; }
        
        /* Estilos Autoevaluación */
        .btn-auto { border: none; padding: 8px 15px; border-radius: 6px; cursor: pointer; font-size: 0.85rem; font-weight: bold; transition: 0.2s; display: inline-flex; align-items: center; gap: 5px; }
        .btn-correct { background: var(--success); color: white; }
        .btn-correct:hover { background: #219150; }
        .btn-incorrect { background: var(--danger); color: white; }
        .btn-incorrect:hover { background: #c0392b; }
        
        .guia-box { background: #fffaf0; border: 1px dashed #f6ad55; padding: 10px; border-radius: 8px; margin: 10px 0; font-size: 0.9rem; }

        .opt { padding: 8px; margin: 4px 0; border-radius: 5px; font-size: 0.85rem; border: 1px solid #eee; }
        .user-choice { background: #dbeafe; border-color: var(--primary); font-weight: bold; }
        .is-correct { color: var(--success); font-weight: bold; }

        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { text-align: left; padding: 10px; border-bottom: 1px solid #eee; }

        .step { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid #eee; }
        .step-num { background: var(--primary); color: white; width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; flex-shrink: 0; }

        @media (min-width: 600px) {
            .container { padding: 20px; }
            .score-circle { width: 100px; height: 100px; font-size: 2rem; }
            h2 { font-size: 1.3rem; }
        }
    </style>
</head>
<body>

<header>
    <div class="container">
        <a href="alumno.php" class="btn-back">← Volver a mi dashboard</a>
        <div class="score-circle"><?php echo number_format($calif_gral, 1); ?></div>
        <h1 style="font-size: 1.2rem; margin: 0;"><?php echo htmlspecialchars($progreso['titulo']); ?></h1>
        <p style="font-size: 0.9rem; color: #666;">Puntos: <?php echo $progreso['puntuacion_total']; ?> / <?php echo $progreso['puntuacion_maxima']; ?></p>
    </div>
</header>

<div class="container">

    <section class="card">
        <h2>Sección A: Autoevaluación</h2>
        <p style="font-size: 0.8rem; color: #666; margin-bottom: 15px;">
            <i class="fa-solid fa-circle-info"></i> Compara tu respuesta con los criterios técnicos y califícate.
        </p>
        
        <?php foreach ($respuestas_agrupadas['abierta'] ?? [] as $r): 
            $data = json_decode($r['respuesta'], true);
            $texto_alumno = $data['texto'] ?? $r['respuesta'];
            $status = ($r['puntuacion'] > 0) ? 'correct' : ($r['revisado'] ? 'incorrect' : 'pending');
        ?>
            <div class="eval-item <?php echo $status; ?>" id="item-<?php echo $r['id']; ?>">
                <span class="enunciado"><?php echo htmlspecialchars($r['enunciado_a']); ?></span>
                
                <div style="background: white; padding: 10px; border: 1px solid #edf2f7; border-radius: 6px; margin: 5px 0;">
                    <small style="color: var(--primary); font-weight: bold;">Tu respuesta:</small><br>
                    <?php echo nl2br(htmlspecialchars($texto_alumno)); ?>
                </div>

                <div class="guia-box">
                    <i class="fa-solid fa-lightbulb"></i> <strong>Guía técnica:</strong><br>
                    <?php echo htmlspecialchars($r['guia_respuesta']); ?>
                </div>

                <div style="display: flex; gap: 10px; align-items: center; margin-top: 10px;">
                    <span style="font-size: 0.8rem; font-weight: bold;">¿Es correcto?</span>
                    <button class="btn-auto btn-correct" onclick="votar(<?php echo $r['id']; ?>, <?php echo $r['puntos_posibles']; ?>)">
                        <i class="fa-solid fa-check"></i> Sí
                    </button>
                    <button class="btn-auto btn-incorrect" onclick="votar(<?php echo $r['id']; ?>, 0)">
                        <i class="fa-solid fa-xmark"></i> No
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- Otras secciones permanecen iguales para mantener funcionalidad -->
    <section class="card">
        <h2>Sección B: Opción Múltiple</h2>
        <?php foreach ($respuestas_agrupadas['multiple'] ?? [] as $r): 
            $data = json_decode($r['respuesta'], true);
            $is_ok = ($r['puntuacion'] > 0);
        ?>
            <div class="eval-item <?php echo $is_ok ? 'correct' : 'incorrect'; ?>">
                <span class="enunciado"><?php echo htmlspecialchars($r['enunciado_b']); ?></span>
                <?php foreach(['A','B','C','D'] as $l): 
                    $is_user = ($data['seleccion'] == $l);
                    $is_true = ($r['correcta_b'] == $l);
                ?>
                    <div class="opt <?php echo $is_user ? 'user-choice' : ''; ?>">
                        <?php echo $l; ?>) <?php echo htmlspecialchars($r['opcion_'.strtolower($l)]); ?>
                        <?php if($is_true): ?> <span class="is-correct">✓</span> <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Sección C: Completar Texto</h2>
        <?php foreach ($respuestas_agrupadas['completar'] ?? [] as $r): ?>
            <div class="eval-item correct">
                <p style="margin:0;">Puntos obtenidos: <strong><?php echo $r['puntuacion']; ?></strong></p>
                <small>Tus respuestas: <?php echo implode(", ", json_decode($r['respuesta'], true)); ?></small>
            </div>
        <?php endforeach; ?>
    </section>

</div>

<script>
async function votar(id, puntos) {
    const btn = event.currentTarget;
    const parent = document.getElementById('item-' + id);
    
    // Feedback visual inmediato
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    btn.disabled = true;

    try {
        const response = await fetch('procesar_autoevaluacion.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `id=${id}&puntos=${puntos}`
        });
        
        const res = await response.json();
        
        if (res.success) {
            // Recargar para ver el cambio en el puntaje global
            location.reload();
        } else {
            alert("Error: " + res.error);
            btn.disabled = false;
        }
    } catch (e) {
        alert("Error de conexión");
        btn.disabled = false;
    }
}
</script>

</body>
</html>
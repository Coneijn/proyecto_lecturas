<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// Seguridad: Solo profesores y admins
if ($_SESSION['tipo'] !== 'profesor' && $_SESSION['tipo'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$estudiante_id = $_GET['estudiante_id'] ?? null;
$lectura_id    = $_GET['lectura_id'] ?? null;

if (!$estudiante_id || !$lectura_id) {
    header("Location: profesor.php");
    exit;
}

// 1. OBTENER INFORMACIÓN GENERAL DEL PROGRESO
$stmt = $pdo->prepare("
    SELECT u.nombre, u.apellido, l.titulo, pe.* FROM progreso_estudiantes pe
    JOIN usuarios u ON pe.estudiante_id = u.id
    JOIN lecturas l ON pe.lectura_id = l.id
    WHERE pe.estudiante_id = ? AND pe.lectura_id = ?
");
$stmt->execute([$estudiante_id, $lectura_id]);
$progreso = $stmt->fetch();

if (!$progreso) { die("No se encontró el registro."); }

// 2. OBTENER RESPUESTAS AGRUPADAS CON ENUNCIADOS (A y B)
// Nota: re.tipo_ejercicio DEBE ser el primer campo para FETCH_GROUP
$stmt = $pdo->prepare("
    SELECT 
        re.tipo_ejercicio, 
        re.*, 
        pa.pregunta_texto as enunciado_a,
        pm.pregunta_en as enunciado_b,
        pm.opcion_a, pm.opcion_b, pm.opcion_c, pm.opcion_d,
        pm.respuesta_correcta as correcta_b
    FROM respuestas_estudiantes re
    LEFT JOIN preguntas_abiertas pa ON re.pregunta_abierta_id = pa.id
    LEFT JOIN preguntas_multiple pm ON re.ejercicio_id = pm.id AND re.tipo_ejercicio = 'multiple'
    WHERE re.estudiante_id = ? AND re.lectura_id = ?
");
// IMPORTANTE: Usamos $estudiante_id (el alumno), no $_SESSION['user_id'] (el profe)
$stmt->execute([$estudiante_id, $lectura_id]);
$respuestas_agrupadas = $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

// 3. DATOS DE REFERENCIA PARA COMPARACIÓN (C, D y E)
// Seccion C
$ej_completar = $pdo->prepare("SELECT * FROM ejercicio_completar WHERE lectura_id = ?");
$ej_completar->execute([$lectura_id]);
$datos_c = $ej_completar->fetch();
$soluciones_c = $datos_c ? json_decode($datos_c['solucion'], true) : [];

// Seccion D
$vocab_master = $pdo->prepare("SELECT id, termino_ingles, termino_espanol FROM vocabulario WHERE lectura_id = ?");
$vocab_master->execute([$lectura_id]);
$dict_vocab = $vocab_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

// Seccion E
$ideas_master = $pdo->prepare("SELECT id, idea_texto FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?)");
$ideas_master->execute([$lectura_id]);
$dict_ideas = $ideas_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

$calif_gral = ($progreso['puntuacion_maxima'] > 0) ? ($progreso['puntuacion_total'] / $progreso['puntuacion_maxima']) * 10 : 0;
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisión Detallada - SLCFM</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --primary: #3498db; --success: #27ae60; --danger: #e74c3c; --bg: #f4f7f6; }
        body { font-family: 'Segoe UI', sans-serif; background: var(--bg); margin: 0; padding: 0; color: #2c3e50; }
        .container { padding: 15px; max-width: 900px; margin: 0 auto; }
        header { background: white; padding: 20px; border-bottom: 1px solid #ddd; position: sticky; top: 0; z-index: 100; }
        .score-box { background: var(--primary); color: white; padding: 20px; border-radius: 15px; text-align: center; margin-bottom: 25px; box-shadow: 0 4px 15px rgba(52,152,219,0.3); }
        .card-section { background: white; border-radius: 12px; padding: 20px; margin-bottom: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        h2 { font-size: 1.2rem; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px; margin-top: 0; color: var(--secondary); }
        .feedback-item { padding: 15px; border-radius: 8px; margin-bottom: 15px; border-left: 5px solid #ddd; background: #f8fafc; }
        .correct { border-left-color: var(--success); background: #f0fff4; }
        .incorrect { border-left-color: var(--danger); background: #fff5f5; }
        .label { font-size: 0.75rem; text-transform: uppercase; font-weight: bold; color: #64748b; }
        .q-text { font-weight: bold; display: block; margin-bottom: 10px; color: #1a202c; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
    </style>
</head>
<body>

<header>
    <div class="container" style="display: flex; justify-content: space-between; align-items: center;">
        <a href="rendimiento_alumno.php?id=<?php echo $estudiante_id; ?>" style="text-decoration: none; color: var(--primary); font-weight: bold;">
            <i class="fa-solid fa-arrow-left"></i> Volver
        </a>
        <div style="text-align: right;">
            <div style="font-weight: bold;"><?php echo $progreso['apellido'] . ", " . $progreso['nombre']; ?></div>
            <div style="font-size: 0.85rem; color: #64748b;"><?php echo htmlspecialchars($progreso['titulo']); ?></div>
        </div>
    </div>
</header>

<div class="container">
    <div class="score-box">
        <div style="font-size: 0.8rem; opacity: 0.9; letter-spacing: 1px;">RESULTADO FINAL</div>
        <div style="font-size: 3rem; font-weight: 900;"><?php echo number_format($calif_gral, 1); ?></div>
        <p>Puntaje: <?php echo $progreso['puntuacion_total']; ?> / <?php echo $progreso['puntuacion_maxima']; ?></p>
    </div>

    <div class="card-section">
        <h2><i class="fa-solid fa-pen-clip"></i> Sección A: Análisis Abierto</h2>
        <?php 
        $abiertas = $respuestas_agrupadas['abierta'] ?? [];
        foreach ($abiertas as $r): 
            $res = json_decode($r['respuesta'], true);
        ?>
            <div class="feedback-item <?php echo $r['revisado'] ? 'correct' : ''; ?>">
                <span class="label">Pregunta:</span>
                <span class="q-text"><?php echo htmlspecialchars($r['enunciado_a']); ?></span>
                <span class="label">Respuesta del Alumno:</span>
                <p><?php echo nl2br(htmlspecialchars($res['texto'])); ?></p>
                <div style="text-align: right; font-weight: bold; color: var(--primary);">
                    Puntos: <?php echo $r['puntuacion']; ?> / 2.0
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card-section">
        <h2><i class="fa-solid fa-list-check"></i> Sección B: Opción Múltiple</h2>
        <?php 
        $multiple = $respuestas_agrupadas['multiple'] ?? [];
        foreach ($multiple as $r): 
            $res = json_decode($r['respuesta'], true);
            $es_correcta = ($res['seleccion'] === $r['correcta_b']);
        ?>
            <div class="feedback-item <?php echo $es_correcta ? 'correct' : 'incorrect'; ?>">
                <span class="q-text"><?php echo htmlspecialchars($r['enunciado_b']); ?></span>
                <div style="font-size: 0.9rem; margin-bottom: 10px;">
                    A) <?php echo $r['opcion_a']; ?><br>
                    B) <?php echo $r['opcion_b']; ?><br>
                    C) <?php echo $r['opcion_c']; ?><br>
                    D) <?php echo $r['opcion_d']; ?>
                </div>
                <div style="display: flex; justify-content: space-between; font-weight: bold;">
                    <span>Selección: <span style="color: <?php echo $es_correcta ? 'var(--success)' : 'var(--danger)'; ?>;"><?php echo $res['seleccion']; ?></span></span>
                    <span>Correcta: <?php echo $r['correcta_b']; ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card-section">
        <h2><i class="fa-solid fa-i-cursor"></i> Sección C: Cloze Test</h2>
        <table>
            <thead><tr><th>Hueco</th><th>Respuesta Alumno</th><th>Correcta</th></tr></thead>
            <tbody>
                <?php 
                $resp_c = $respuestas_agrupadas['completar'][0] ?? null;
                if ($resp_c):
                    $usuario_huecos = json_decode($resp_c['respuesta'], true);
                    foreach ($usuario_huecos as $idx => $val):
                        $correcta = $soluciones_c[$idx-1] ?? '';
                        $match = (trim(strtolower($val)) === trim(strtolower($correcta)));
                ?>
                    <tr class="<?php echo $match ? '' : 'incorrect'; ?>">
                        <td>#<?php echo $idx; ?></td>
                        <td style="color: <?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: bold;"><?php echo htmlspecialchars($val); ?></td>
                        <td style="color: #666;"><?php echo htmlspecialchars($correcta); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card-section">
        <h2><i class="fa-solid fa-microscope"></i> Sección D: Vocabulario Médico</h2>
        <table>
            <thead><tr><th>Término Inglés</th><th>Selección Alumno</th><th>Traducción Correcta</th></tr></thead>
            <tbody>
                <?php 
                $resp_d = $respuestas_agrupadas['vocabulario'][0] ?? null;
                if ($resp_d):
                    $usuario_vocab = json_decode($resp_d['respuesta'], true);
                    foreach ($usuario_vocab as $id_v => $seleccion):
                        $original = $dict_vocab[$id_v];
                        $match = ($seleccion === $original['termino_espanol']);
                ?>
                    <tr>
                        <td><strong><?php echo $original['termino_ingles']; ?></strong></td>
                        <td style="color: <?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: bold;"><?php echo $seleccion; ?></td>
                        <td><?php echo $original['termino_espanol']; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card-section">
        <h2><i class="fa-solid fa-sort-numeric-down"></i> Sección E: Secuenciación</h2>
        <?php 
        $resp_e = $respuestas_agrupadas['secuencia'][0] ?? null;
        if ($resp_e):
            $user_seq = json_decode($resp_e['respuesta'], true); // [idea_id => posicion]
            asort($user_seq); // Ordenamos por posicion
        ?>
            <div class="feedback-item <?php echo ($resp_e['puntuacion'] > 0) ? 'correct' : 'incorrect'; ?>">
                <p>El alumno ordenó las ideas de la siguiente manera:</p>
                <ol>
                    <?php foreach ($user_seq as $id_idea => $pos): ?>
                        <li><?php echo htmlspecialchars($dict_ideas[$id_idea]['idea_texto']); ?></li>
                    <?php endforeach; ?>
                </ol>
                <strong>Resultado: <?php echo ($resp_e['puntuacion'] > 0) ? 'Puntaje Perfecto' : 'Orden Incorrecto'; ?></strong>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
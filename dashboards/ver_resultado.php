<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

$lectura_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$lectura_id) {
    header("Location: ../catalogo.php");
    exit;
}

// --- 1. PROCESAR AUTOEVALUACIÓN (POST) ---
$mensaje = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_autoevaluacion'])) {
    if (isset($_POST['scores']) && is_array($_POST['scores'])) {
        $count = 0;
        // Solo permitimos actualizar la sección 'abierta' para autoevaluación subjetiva
        $stmt_update = $pdo->prepare("
            UPDATE respuestas_estudiantes 
            SET puntuacion = ?, revisado = 1 
            WHERE id = ? AND estudiante_id = ? AND tipo_ejercicio = 'abierta'
        ");

        foreach ($_POST['scores'] as $resp_id => $puntaje) {
            // Validar Rango 0 - 2
            $puntaje = floatval($puntaje);
            if ($puntaje < 0) $puntaje = 0;
            if ($puntaje > 2) $puntaje = 2;

            if ($stmt_update->execute([$puntaje, $resp_id, $user_id])) {
                $count++;
            }
        }
        if ($count > 0) {
            $mensaje = "✅ Autoevaluación guardada correctamente. Tu reflexión ha sido registrada.";
        }
    }
}

// --- 2. OBTENER PROGRESO GENERAL ---
$stmt = $pdo->prepare("SELECT l.titulo, pe.* FROM progreso_estudiantes pe JOIN lecturas l ON pe.lectura_id = l.id WHERE pe.estudiante_id = ? AND pe.lectura_id = ?");
$stmt->execute([$user_id, $lectura_id]);
$progreso = $stmt->fetch();

if (!$progreso) { header("Location: alumno.php"); exit; }

// --- 3. OBTENER RESPUESTAS DETALLADAS ---
$stmt = $pdo->prepare("
    SELECT re.tipo_ejercicio, re.id as resp_id, re.respuesta, re.puntuacion, re.comentario_profesor,
        pa.pregunta_texto as enunciado_a, pa.guia_respuesta,
        pm.pregunta_en as enunciado_b, pm.respuesta_correcta as correcta_b, pm.opcion_a, pm.opcion_b, pm.opcion_c, pm.opcion_d
    FROM respuestas_estudiantes re
    LEFT JOIN preguntas_abiertas pa ON re.pregunta_abierta_id = pa.id
    LEFT JOIN preguntas_multiple pm ON re.ejercicio_id = pm.id AND re.tipo_ejercicio = 'multiple'
    WHERE re.estudiante_id = ? AND re.lectura_id = ?
");
$stmt->execute([$user_id, $lectura_id]);
$raw_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Agrupamiento seguro (normalizando a minúsculas)
$respuestas_agrupadas = ['abierta' => [], 'multiple' => [], 'completar' => [], 'vocabulario' => [], 'secuencia' => []];
foreach ($raw_data as $row) {
    $respuestas_agrupadas[strtolower(trim($row['tipo_ejercicio']))][] = $row;
}

// --- 4. DATOS DE REFERENCIA (SOLUCIONARIOS) ---
// C. Completar
$ej_completar = $pdo->prepare("SELECT solucion FROM ejercicio_completar WHERE lectura_id = ?");
$ej_completar->execute([$lectura_id]);
$soluciones_c = json_decode($ej_completar->fetchColumn() ?: '[]', true);

// D. Vocabulario
$vocab_master = $pdo->prepare("SELECT id, termino_ingles, termino_espanol FROM vocabulario WHERE lectura_id = ?");
$vocab_master->execute([$lectura_id]);
$dict_vocab = $vocab_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

// E. Secuencia
$ideas_master = $pdo->prepare("SELECT id, idea_texto, orden_idea FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?)");
$ideas_master->execute([$lectura_id]);
$dict_ideas = $ideas_master->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autoevaluación: <?php echo htmlspecialchars($progreso['titulo']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --umsnh-blue: #10316b; --bg-light: #f4f6f8; --white: #ffffff; --success: #16a34a; --danger: #dc2626; --warning: #f59e0b; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--bg-light); color: #1e293b; margin: 0; padding-bottom: 60px; }
        
        /* HEADER NAVEGACIÓN */
        .nav-header { 
            background: var(--white); padding: 15px 5%; border-bottom: 4px solid var(--umsnh-blue); 
            display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 100;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .btn-nav {
            text-decoration: none; padding: 8px 15px; border-radius: 6px; font-weight: bold; font-size: 0.9rem; transition: 0.2s;
            display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-dashboard { background: #e2e8f0; color: #334155; }
        .btn-dashboard:hover { background: #cbd5e1; }
        
        .btn-save { background: var(--umsnh-blue); color: white; border: none; cursor: pointer; }
        .btn-save:hover { background: #1e40af; }

        .container { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        
        .section-card { background: var(--white); border-radius: 10px; padding: 25px; margin-bottom: 25px; border-top: 3px solid #cbd5e1; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        h2 { color: var(--umsnh-blue); margin-top: 0; border-bottom: 1px solid #f1f5f9; padding-bottom: 10px; font-size: 1.1rem; }

        /* ESTILOS AUTOEVALUACIÓN */
        .comparison-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 15px; }
        .student-ans { background: #f0f9ff; padding: 15px; border-radius: 8px; border: 1px solid #bae6fd; }
        .model-ans { background: #fffbeb; padding: 15px; border-radius: 8px; border: 1px dashed #f59e0b; }
        
        .score-input-area {
            margin-top: 15px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;
            display: flex; align-items: center; justify-content: flex-end; gap: 15px;
        }
        .score-input-area input {
            width: 70px; padding: 8px; text-align: center; border: 2px solid #cbd5e1; border-radius: 6px; font-weight: bold; font-size: 1rem;
        }
        .score-input-area input:focus { border-color: var(--umsnh-blue); outline: none; }
        
        .alert-success { 
            background: #dcfce7; color: #166534; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #86efac; 
            display: flex; align-items: center; gap: 10px;
        }
        
        /* ESTILOS DE TABLAS */
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { padding: 10px; border-bottom: 1px solid #f1f5f9; text-align: left; }
        th { color: #64748b; font-weight: 600; background: #f8fafc; }
        
        @media (max-width: 700px) { .comparison-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<!-- BARRA DE NAVEGACIÓN SUPERIOR -->
<div class="nav-header">
    <a href="alumno.php" class="btn-nav btn-dashboard">
        <i class="fa-solid fa-arrow-left"></i> Volver al Dashboard
    </a>
    <div style="font-weight:bold; color:#1e293b;">
        <?php echo htmlspecialchars($_SESSION['nombre']); ?>
    </div>
</div>

<div class="container">

    <?php if($mensaje): ?>
        <div class="alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div style="background: var(--umsnh-blue); color: white; padding: 20px; border-radius: 8px; margin-bottom: 30px;">
        <h1 style="margin:0; font-size:1.4rem;">Autoevaluación Activa</h1>
        <p style="margin:5px 0 0; opacity:0.9;">
            Analiza la <strong>Guía de Respuesta</strong> y asigna un puntaje honesto (0 a 2) a tu desempeño en la Sección A.
        </p>
    </div>

    <!-- FORMULARIO DE AUTOEVALUACIÓN (SOLO SECCIÓN A) -->
    <form method="POST" action="">
    <input type="hidden" name="guardar_autoevaluacion" value="1">

    <?php if (!empty($respuestas_agrupadas['abierta'])): ?>
    <div class="section-card">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom: 1px solid #f1f5f9; padding-bottom: 10px; margin-bottom: 15px;">
            <h2 style="border:none; margin:0; padding:0;"><i class="fa-solid fa-pen-nib"></i> Sección A: Análisis Crítico</h2>
            <button type="submit" class="btn-nav btn-save">
                <i class="fa-solid fa-save"></i> Guardar Puntajes
            </button>
        </div>

        <?php foreach ($respuestas_agrupadas['abierta'] as $r): 
            $res = json_decode($r['respuesta'], true);
            $texto = is_array($res) ? ($res['texto'] ?? '') : $r['respuesta'];
        ?>
            <div style="margin-bottom: 30px; border-bottom:1px solid #e2e8f0; padding-bottom:20px;">
                <strong style="display:block; margin-bottom:10px; color:#334155; font-size:1rem;"><?php echo htmlspecialchars($r['enunciado_a']); ?></strong>
                
                <div class="comparison-grid">
                    <div class="student-ans">
                        <strong style="font-size:0.8rem; color:#0369a1; display:block; margin-bottom:5px;">Tu Respuesta:</strong>
                        <?php echo nl2br(htmlspecialchars($texto)); ?>
                    </div>
                    <div class="model-ans">
                        <strong style="font-size:0.8rem; color:#b45309; display:block; margin-bottom:5px;"><i class="fa-solid fa-lightbulb"></i> Guía / Modelo:</strong>
                        <?php echo nl2br(htmlspecialchars($r['guia_respuesta'])); ?>
                    </div>
                </div>

                <!-- CAPTURA DE PUNTAJE -->
                <div class="score-input-area">
                    <label style="font-weight:bold; color:#475569;">Tu autoevaluación (0 - 2):</label>
                    <input type="number" 
                           name="scores[<?php echo $r['resp_id']; ?>]" 
                           value="<?php echo $r['puntuacion']; ?>" 
                           min="0" max="2" step="0.1" required>
                </div>
                
                <?php if(!empty($r['comentario_profesor'])): ?>
                    <div style="margin-top:10px; color:#475569; font-size:0.9rem; font-style:italic;">
                        <i class="fa-solid fa-comment"></i> Nota del Prof: <?php echo htmlspecialchars($r['comentario_profesor']); ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        
        <div style="text-align:right; margin-top:20px;">
            <button type="submit" class="btn-nav btn-save">
                <i class="fa-solid fa-check-circle"></i> Confirmar y Guardar Todo
            </button>
        </div>
    </div>
    <?php endif; ?>
    </form>

    <!-- SECCIÓN B: COMPRENSIÓN (SOLO LECTURA) -->
    <?php if (!empty($respuestas_agrupadas['multiple'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-list-check"></i> Sección B: Comprensión (Feedback Automático)</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 15px;">
        <?php foreach ($respuestas_agrupadas['multiple'] as $r): 
            $res = json_decode($r['respuesta'], true);
            $es_correcta = (($res['seleccion'] ?? '') === $r['correcta_b']);
        ?>
            <div style="padding: 10px; border-radius: 6px; background: <?php echo $es_correcta ? '#f0fdf4' : '#fef2f2'; ?>; border:1px solid <?php echo $es_correcta ? '#86efac' : '#fecaca'; ?>;">
                <div style="font-size:0.85rem; font-weight:bold; margin-bottom:5px; color:#334155;"><?php echo htmlspecialchars($r['enunciado_b']); ?></div>
                <div style="font-size:0.9rem;">
                    <?php if($es_correcta): ?>
                        <i class="fa-solid fa-check" style="color:var(--success);"></i> Correcto
                    <?php else: ?>
                        <i class="fa-solid fa-xmark" style="color:var(--danger);"></i> Incorrecto
                        <br><span style="font-size:0.8rem; color:var(--success);">Era la opción <?php echo $r['correcta_b']; ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- SECCIÓN C: COMPLETAR (SOLO LECTURA) -->
    <?php if (!empty($respuestas_agrupadas['completar'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-font"></i> Sección C: Completar</h2>
        <?php $huecos = json_decode($respuestas_agrupadas['completar'][0]['respuesta'], true); ?>
        <table>
            <tr><th>#</th><th>Tu Respuesta</th><th>Correcta</th></tr>
            <?php foreach ($huecos as $idx => $val): 
                $correcta = $soluciones_c[$idx-1] ?? '';
                $match = (mb_strtolower(trim($val)) === mb_strtolower(trim($correcta)));
            ?>
            <tr>
                <td><?php echo $idx; ?></td>
                <td style="color:<?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>; font-weight:bold;">
                    <?php echo htmlspecialchars($val); ?>
                </td>
                <td><?php echo htmlspecialchars($correcta); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>

    <!-- SECCIÓN D: VOCABULARIO (SOLO LECTURA) -->
    <?php if (!empty($respuestas_agrupadas['vocabulario'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-book-medical"></i> Sección D: Vocabulario</h2>
        <?php 
        $r = $respuestas_agrupadas['vocabulario'][0];
        $user_vocab = json_decode($r['respuesta'], true); 
        ?>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr><th>Término (Inglés)</th><th>Tu Selección</th><th>Correcta</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($user_vocab as $id_v => $seleccion): 
                        $original = $dict_vocab[$id_v] ?? ['termino_ingles'=>'?', 'termino_espanol'=>'?'];
                        $match = (mb_strtolower(trim($seleccion)) === mb_strtolower(trim($original['termino_espanol'])));
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($original['termino_ingles']); ?></strong></td>
                        <td style="color: <?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: bold;">
                            <?php echo htmlspecialchars($seleccion); ?>
                            <?php if(!$match): ?> <i class="fa-solid fa-xmark"></i> <?php else: ?> <i class="fa-solid fa-check"></i> <?php endif; ?>
                        </td>
                        <td style="color: #64748b;"><?php echo htmlspecialchars($original['termino_espanol']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- SECCIÓN E: SECUENCIA (SOLO LECTURA) -->
    <?php if (!empty($respuestas_agrupadas['secuencia'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-arrow-down-1-9"></i> Sección E: Secuencia Lógica</h2>
        <p style="font-size:0.9rem; color:#64748b; margin-bottom:15px;">Verifica la cronología lógica de los eventos.</p>
        
        <?php 
        $r = $respuestas_agrupadas['secuencia'][0];
        $user_seq = json_decode($r['respuesta'], true); 
        ?>
        
        <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
            <table>
                <thead>
                    <tr><th>Evento / Idea</th><th style="text-align:center;">Tu Orden</th><th style="text-align:center;">Orden Correcto</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($dict_ideas as $id_idea => $data): 
                        $orden_alumno = $user_seq[$id_idea] ?? '-';
                        $orden_correcto = $data['orden_idea'];
                        $match = ($orden_alumno == $orden_correcto);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['idea_texto']); ?></td>
                        <td style="text-align:center; font-weight:bold; font-size:1.1rem; color: <?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>;">
                            <?php echo $orden_alumno; ?>
                        </td>
                        <td style="text-align:center; font-weight:bold; color: #64748b; font-size:1.1rem;">
                            <?php echo $orden_correcto; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- NAVEGACIÓN INFERIOR EXTRA -->
<div style="text-align:center; padding:20px;">
    <a href="alumno.php" class="btn-nav btn-dashboard" style="background:#cbd5e1;">
        <i class="fa-solid fa-house"></i> Ir al Inicio
    </a>
</div>

</body>
</html>
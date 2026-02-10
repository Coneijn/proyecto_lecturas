<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. VERIFICACIÓN DE ROL
if (!in_array($_SESSION['tipo'], ['profesor', 'admin'])) {
    header("Location: ../index.php");
    exit;
}

// 2. VALIDACIÓN DE PARÁMETROS
$lectura_id = filter_input(INPUT_GET, 'lectura_id', FILTER_VALIDATE_INT);
$estudiante_id = filter_input(INPUT_GET, 'estudiante_id', FILTER_VALIDATE_INT);

if (!$lectura_id || !$estudiante_id) {
    header("Location: profesor.php");
    exit;
}

// NOTA: Se eliminó el bloque de procesamiento POST ya que es solo vista de lectura.

// 3. OBTENER DATOS (Lógica Robusta Normalizada)
// Info Alumno y Lectura
$stmt_info = $pdo->prepare("
    SELECT u.nombre, u.apellido, u.email, l.titulo 
    FROM usuarios u, lecturas l 
    WHERE u.id = ? AND l.id = ?
");
$stmt_info->execute([$estudiante_id, $lectura_id]);
$info = $stmt_info->fetch();

// Respuestas del Estudiante
$stmt_resp = $pdo->prepare("
    SELECT 
        re.id as resp_id, 
        re.tipo_ejercicio, 
        re.respuesta, 
        re.puntuacion, 
        re.puntos_posibles, 
        re.comentario_profesor, 
        re.revisado,
        pa.pregunta_texto as enunciado_a, pa.guia_respuesta,
        pm.pregunta_en as enunciado_b, pm.respuesta_correcta as correcta_b,
        pm.opcion_a, pm.opcion_b, pm.opcion_c, pm.opcion_d
    FROM respuestas_estudiantes re
    LEFT JOIN preguntas_abiertas pa ON re.pregunta_abierta_id = pa.id
    LEFT JOIN preguntas_multiple pm ON re.ejercicio_id = pm.id
    WHERE re.estudiante_id = ? AND re.lectura_id = ?
    ORDER BY re.id ASC
");
$stmt_resp->execute([$estudiante_id, $lectura_id]);
$raw_data = $stmt_resp->fetchAll(PDO::FETCH_ASSOC);

// Normalización y Agrupamiento
$respuestas = [
    'abierta'     => [],
    'multiple'    => [],
    'completar'   => [],
    'vocabulario' => [],
    'secuencia'   => []
];

foreach ($raw_data as $row) {
    $tipo_limpio = strtolower(trim($row['tipo_ejercicio']));
    $respuestas[$tipo_limpio][] = $row;
}

// Datos auxiliares (Soluciones Correctas)
$ej_c = $pdo->prepare("SELECT solucion FROM ejercicio_completar WHERE lectura_id = ?");
$ej_c->execute([$lectura_id]);
$sol_c = json_decode($ej_c->fetchColumn() ?: '[]', true);

$vocab_res = $pdo->prepare("SELECT id, termino_ingles, termino_espanol FROM vocabulario WHERE lectura_id = ?");
$vocab_res->execute([$lectura_id]);
$dict_vocab = $vocab_res->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

$sec_res = $pdo->prepare("SELECT id, idea_texto, orden_idea FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?)");
$sec_res->execute([$lectura_id]);
$dict_sec = $sec_res->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle: <?php echo htmlspecialchars($info['nombre']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --umsnh-blue: #10316b;
            --bg-gray: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #16a34a;
            --danger: #dc2626;
            --info-bg: #e0f2fe;
            --info-text: #0369a1;
        }

        body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--bg-gray); color: var(--text-dark); margin: 0; }

        .institutional-header {
            background: var(--white); padding: 15px 5%; border-bottom: 4px solid var(--umsnh-blue);
            display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .logos-area img { height: 45px; margin-right: 15px; }
        
        .container { max-width: 1000px; margin: 30px auto; padding: 0 20px; padding-bottom: 50px; }

        .student-header {
            background: var(--umsnh-blue); color: white; padding: 25px; border-radius: 12px;
            margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center;
            box-shadow: 0 4px 15px rgba(16, 49, 107, 0.2);
        }
        .student-header h1 { margin: 0; font-size: 1.4rem; }
        .student-header p { margin: 5px 0 0; opacity: 0.9; font-size: 0.9rem; }

        .btn-back {
            background: rgba(255,255,255,0.2); color: white; text-decoration: none;
            padding: 8px 15px; border-radius: 6px; font-weight: bold; font-size: 0.9rem;
            transition: 0.2s;
        }
        .btn-back:hover { background: rgba(255,255,255,0.3); }

        .section-card {
            background: var(--white); border-radius: 10px; padding: 25px; margin-bottom: 25px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05); border-top: 3px solid #cbd5e1;
        }
        .section-card h2 { margin-top: 0; font-size: 1.1rem; color: var(--umsnh-blue); border-bottom: 1px solid #f1f5f9; padding-bottom: 10px; }

        .response-item {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-bottom: 15px;
        }
        .q-text { font-weight: bold; display: block; margin-bottom: 8px; color: #334155; }
        
        .ans-box { 
            padding: 10px; border-radius: 6px; font-size: 0.95rem; margin-bottom: 10px; 
            border-left: 4px solid #cbd5e1; background: white;
        }
        .ans-correct { border-left-color: var(--success); background: #f0fdf4; }
        .ans-incorrect { border-left-color: var(--danger); background: #fef2f2; }
        
        /* NUEVO: Estilos de Solo Lectura para Evaluación */
        .readonly-grading {
            display: flex; gap: 15px; align-items: center; margin-top: 15px; 
            padding-top: 15px; border-top: 1px solid #e2e8f0; background: #fff;
        }
        .grade-badge {
            background: var(--umsnh-blue); color: white; padding: 5px 12px; border-radius: 20px;
            font-size: 0.85rem; font-weight: bold; white-space: nowrap;
        }
        .feedback-text {
            color: #475569; font-style: italic; font-size: 0.9rem;
        }
        .no-feedback { color: #94a3b8; font-size: 0.85rem; }

        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; margin-top: 10px; }
        th, td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background: #f1f5f9; color: #64748b; }
        .text-green { color: var(--success); font-weight: bold; }
        .text-red { color: var(--danger); font-weight: bold; text-decoration: line-through; }
    </style>
</head>
<body>

<div class="institutional-header">
    <div class="logos-area">
        <img src="../assets/img/logo_umsnh.svg" alt="UMSNH">
        <img src="../assets/img/logo_fcmb.svg" alt="FCMB">
        <img src="../assets/img/logo_idiomas.png" alt="Idiomas">
        <img src="../assets/img/logo_fismat.png" alt="Fismat">
    </div>
    <div style="font-weight:bold; color:#64748b;">Panel Docente (Vista Detallada)</div>
</div>

<div class="container">
    
    <div class="student-header">
        <div>
            <h1><?php echo htmlspecialchars($info['nombre'] . ' ' . $info['apellido']); ?></h1>
            <p>Lectura: <strong><?php echo htmlspecialchars($info['titulo']); ?></strong></p>
            <p style="font-size:0.8rem; margin-top:2px;"><?php echo htmlspecialchars($info['email']); ?></p>
        </div>
        <a href="rendimiento_alumno.php?id=<?php echo $estudiante_id; ?>" class="btn-back">
            <i class="fa-solid fa-arrow-left"></i> Volver al Expediente
        </a>
    </div>

    <?php if(!empty($respuestas['abierta'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-pen-nib"></i> Sección A: Análisis Crítico</h2>
        <?php foreach($respuestas['abierta'] as $r): 
            $res_dec = json_decode($r['respuesta'], true);
            $texto = is_array($res_dec) ? ($res_dec['texto'] ?? '') : $r['respuesta'];
        ?>
        <div class="response-item">
            <span class="q-text"><?php echo htmlspecialchars($r['enunciado_a']); ?></span>
            
            <div class="ans-box">
                <strong>Respuesta Alumno:</strong><br>
                <?php echo nl2br(htmlspecialchars($texto)); ?>
            </div>
            
            <div style="font-size: 0.85rem; color: #b45309; margin-top: 8px;">
                <i class="fa-solid fa-lightbulb"></i> <strong>Guía Esperada:</strong> <?php echo htmlspecialchars($r['guia_respuesta']); ?>
            </div>

            <div class="readonly-grading">
                <div class="grade-badge">
                    <i class="fa-solid fa-star"></i> <?php echo $r['puntuacion']; ?> / <?php echo $r['puntos_posibles']; ?> pts
                </div>
                
                <?php if(!empty($r['comentario_profesor'])): ?>
                    <div class="feedback-text">
                        <strong><i class="fa-solid fa-comment-dots"></i> Retroalimentación:</strong> 
                        <?php echo htmlspecialchars($r['comentario_profesor']); ?>
                    </div>
                <?php else: ?>
                    <div class="no-feedback">
                        <i class="fa-regular fa-circle"></i> Sin retroalimentación registrada.
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if(!empty($respuestas['multiple'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-list-check"></i> Sección B: Comprensión</h2>
        <?php foreach($respuestas['multiple'] as $r): 
            $res_dec = json_decode($r['respuesta'], true);
            $seleccion = $res_dec['seleccion'] ?? '';
            $es_correcta = ($seleccion === $r['correcta_b']);
        ?>
        <div class="response-item">
            <span class="q-text"><?php echo htmlspecialchars($r['enunciado_b']); ?></span>
            <div class="ans-box <?php echo $es_correcta ? 'ans-correct' : 'ans-incorrect'; ?>">
                <strong>Respuesta:</strong> <?php echo $seleccion . ') ' . htmlspecialchars($r['opcion_'.strtolower($seleccion)] ?? ''); ?>
                <?php if(!$es_correcta): ?>
                    <br><span style="color:#166534; font-size:0.85rem;">Correcta: <?php echo $r['correcta_b']; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if(!empty($respuestas['completar'])): 
        $r = $respuestas['completar'][0];
        $huecos = json_decode($r['respuesta'], true);
    ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-font"></i> Sección C: Completar</h2>
        <div class="response-item">
            <table>
                <thead><tr><th>#</th><th>Respuesta Alumno</th><th>Correcta</th></tr></thead>
                <tbody>
                <?php if(is_array($huecos)): foreach($huecos as $idx => $val): 
                    $correcta = $sol_c[$idx-1] ?? '';
                    $match = (mb_strtolower(trim($val)) === mb_strtolower(trim($correcta)));
                ?>
                    <tr>
                        <td><?php echo $idx; ?></td>
                        <td class="<?php echo $match ? 'text-green' : 'text-red'; ?>"><?php echo htmlspecialchars($val); ?></td>
                        <td><?php echo htmlspecialchars($correcta); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if(!empty($respuestas['vocabulario'])): 
        $r = $respuestas['vocabulario'][0];
        $user_vocab = json_decode($r['respuesta'], true);
    ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-book-medical"></i> Sección D: Vocabulario</h2>
        <div class="response-item">
            <table>
                <thead><tr><th>Término</th><th>Selección</th><th>Correcta</th></tr></thead>
                <tbody>
                <?php if(is_array($user_vocab)): foreach($user_vocab as $vid => $val): 
                    $item = $dict_vocab[$vid] ?? [];
                    $correcta = $item['termino_espanol'] ?? '?';
                    $match = (mb_strtolower(trim($val)) === mb_strtolower(trim($correcta)));
                ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($item['termino_ingles'] ?? ''); ?></strong></td>
                        <td class="<?php echo $match ? 'text-green' : 'text-red'; ?>"><?php echo htmlspecialchars($val); ?></td>
                        <td><?php echo htmlspecialchars($correcta); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if(!empty($respuestas['secuencia'])): 
        $r = $respuestas['secuencia'][0];
        $user_seq = json_decode($r['respuesta'], true);
    ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-arrow-down-1-9"></i> Sección E: Secuencia</h2>
        <div class="response-item">
            <table>
                <thead><tr><th>Evento / Idea</th><th>Orden Alumno</th><th>Orden Correcto</th></tr></thead>
                <tbody>
                <?php 
                foreach($dict_sec as $id_idea => $data): 
                    $orden_alumno = $user_seq[$id_idea] ?? '-';
                    $orden_correcto = $data['orden_idea'];
                    $match = ($orden_alumno == $orden_correcto);
                ?>
                    <tr>
                        <td><?php echo htmlspecialchars($data['idea_texto']); ?></td>
                        <td class="<?php echo $match ? 'text-green' : 'text-red'; ?>" style="text-align:center;">
                            <?php echo $orden_alumno; ?>
                        </td>
                        <td style="text-align:center; font-weight:bold; color:#64748b;">
                            <?php echo $orden_correcto; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
<?php if (!empty($respuestas_agrupadas['vocabulario'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-book-medical"></i> Sección D: Vocabulario</h2>
        <?php 
        $r = $respuestas_agrupadas['vocabulario'][0];
        $user_vocab = json_decode($r['respuesta'], true); // Array: {id_vocab => respuesta_alumno}
        ?>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Término (Inglés)</th>
                        <th>Tu Selección</th>
                        <th>Correcta</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($user_vocab as $id_v => $seleccion): 
                        // Buscamos la info original en el diccionario cargado previamente
                        $original = $dict_vocab[$id_v] ?? ['termino_ingles'=>'?', 'termino_espanol'=>'?'];
                        
                        // Comparación flexible (ignorando mayúsculas/minúsculas y espacios)
                        $match = (mb_strtolower(trim($seleccion)) === mb_strtolower(trim($original['termino_espanol'])));
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($original['termino_ingles']); ?></strong>
                        </td>
                        <td style="color: <?php echo $match ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: bold;">
                            <?php echo htmlspecialchars($seleccion); ?>
                            <?php if(!$match): ?>
                                <i class="fa-solid fa-xmark" style="margin-left:5px;"></i>
                            <?php else: ?>
                                <i class="fa-solid fa-check" style="margin-left:5px;"></i>
                            <?php endif; ?>
                        </td>
                        <td style="color: #64748b;">
                            <?php echo htmlspecialchars($original['termino_espanol']); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($respuestas_agrupadas['secuencia'])): ?>
    <div class="section-card">
        <h2><i class="fa-solid fa-arrow-down-1-9"></i> Sección E: Secuencia</h2>
        <p style="font-size:0.9rem; color:#64748b; margin-bottom:15px;">
            Verifica si ordenaste cronológica o lógicamente los eventos del texto.
        </p>
        
        <?php 
        $r = $respuestas_agrupadas['secuencia'][0];
        $user_seq = json_decode($r['respuesta'], true); // Array: {id_idea => orden_asignado}
        ?>
        
        <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
            <table>
                <thead>
                    <tr>
                        <th>Evento / Idea del Texto</th>
                        <th style="text-align:center;">Tu Orden</th>
                        <th style="text-align:center;">Orden Correcto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Iteramos sobre las ideas maestras para asegurar que salgan todas
                    foreach ($dict_ideas as $id_idea => $data): 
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

</body>
</html>
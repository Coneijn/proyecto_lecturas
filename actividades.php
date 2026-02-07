<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

$lectura_id = $_GET['id'] ?? null;
$user_id = $_SESSION['user_id'];

if (!$lectura_id) { header("Location: catalogo.php"); exit; }

// 1. OBTENER PROGRESO Y DATOS DE LA LECTURA
$stmt = $pdo->prepare("SELECT * FROM progreso_estudiantes WHERE estudiante_id = ? AND lectura_id = ?");
$stmt->execute([$user_id, $lectura_id]);
$progreso = $stmt->fetch();

$step = $_GET['step'] ?? null;
if (!$step) {
    if (!$progreso['seccion_a_completada']) $step = 'A';
    elseif (!$progreso['seccion_b_completada']) $step = 'B';
    elseif (!$progreso['seccion_c_completada']) $step = 'C';
    elseif (!$progreso['seccion_d_completada']) $step = 'D';
    elseif (!$progreso['seccion_e_completada']) $step = 'E';
    else $step = 'FIN';
}

// 2. PROCESAMIENTO DE RESPUESTAS (POST) - (Mantenemos tu lógica intacta)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_step'];
    $puntos_obtenidos = 0;

    switch ($current) {
        case 'A': // Abiertas (Manual)
            foreach ($_POST['abiertas'] as $id => $texto) {
                $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, pregunta_abierta_id, respuesta, puntos_posibles) VALUES (?, ?, 'abierta', ?, ?, 2.0) ON DUPLICATE KEY UPDATE respuesta = VALUES(respuesta)");
                $ins->execute([$user_id, $lectura_id, $id, json_encode(['texto' => $texto])]);
            }
            $pdo->prepare("UPDATE progreso_estudiantes SET seccion_a_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
            header("Location: actividades.php?id=$lectura_id&step=B"); exit;

        case 'B': // Opción Múltiple (Auto)
            foreach ($_POST['multiple'] as $id => $opcion) {
                $stmt = $pdo->prepare("SELECT respuesta_correcta, puntos FROM preguntas_multiple WHERE id = ?");
                $stmt->execute([$id]);
                $preg = $stmt->fetch();
                $puntos = ($opcion === $preg['respuesta_correcta']) ? $preg['puntos'] : 0;
                $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, ejercicio_id, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'multiple', ?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE respuesta=VALUES(respuesta), puntuacion=VALUES(puntuacion)");
                $ins->execute([$user_id, $lectura_id, $id, json_encode(['seleccion' => $opcion]), $puntos, $preg['puntos']]);
            }
            $pdo->prepare("UPDATE progreso_estudiantes SET seccion_b_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
            header("Location: actividades.php?id=$lectura_id&step=C"); exit;

        case 'C': // Completar (Auto)
            $stmt = $pdo->prepare("SELECT solucion, puntos_por_hueco FROM ejercicio_completar WHERE lectura_id = ?");
            $stmt->execute([$lectura_id]);
            $ej = $stmt->fetch();
            $soluciones = json_decode($ej['solucion'], true);
            foreach ($_POST['huecos'] as $idx => $val) {
                if (trim(strtolower($val)) === trim(strtolower($soluciones[$idx-1]))) $puntos_obtenidos += $ej['puntos_por_hueco'];
            }
            $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, revisado) VALUES (?, ?, 'completar', ?, ?, 1) ON DUPLICATE KEY UPDATE puntuacion=VALUES(puntuacion)");
            $ins->execute([$user_id, $lectura_id, json_encode($_POST['huecos']), $puntos_obtenidos]);
            $pdo->prepare("UPDATE progreso_estudiantes SET seccion_c_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
            header("Location: actividades.php?id=$lectura_id&step=D"); exit;
            
        case 'D':
            $puntos_v = 0;
            foreach ($_POST['vocabulario'] as $id => $resp_usuario) {
                $check = $pdo->prepare("SELECT termino_espanol FROM vocabulario WHERE id = ?");
                $check->execute([$id]);
                if ($check->fetchColumn() === $resp_usuario) {
                    $puntos_v += 0.5;
                }
            }
            $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, revisado) VALUES (?, ?, 'vocabulario', ?, ?, 1) ON DUPLICATE KEY UPDATE puntuacion=VALUES(puntuacion)");
            $ins->execute([$user_id, $lectura_id, json_encode($_POST['vocabulario']), $puntos_v]);

            $pdo->prepare("UPDATE progreso_estudiantes SET seccion_d_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
            header("Location: actividades.php?id=$lectura_id&step=E"); exit;

        case 'E': // Secuenciación
            $stmt = $pdo->prepare("SELECT orden_correcto FROM ejercicio_secuencia WHERE lectura_id = ?");
            $stmt->execute([$lectura_id]);
            $res_sec = $stmt->fetch();
            $correct_order = json_decode($res_sec['orden_correcto'], true);
            $correct_order = array_map('intval', array_values($correct_order)); 

            $user_selection = $_POST['secuencia']; 
            asort($user_selection); 
            $user_ordered_ids = array_map('intval', array_keys($user_selection));
            $user_ordered_ids = array_values($user_ordered_ids); 

            $puntos_e = 0.0;
            if (count($user_ordered_ids) === count($correct_order)) {
                $coincide = true;
                foreach ($correct_order as $index => $id_correcto) {
                    if ($id_correcto !== $user_ordered_ids[$index]) { $coincide = false; break; }
                }
                if ($coincide) $puntos_e = 2.0; 
            }

            $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'secuencia', ?, ?, 2.0, 1) ON DUPLICATE KEY UPDATE respuesta=VALUES(respuesta), puntuacion=VALUES(puntuacion)");
            $ins->execute([$user_id, $lectura_id, json_encode($user_selection), $puntos_e]);

            $pdo->prepare("UPDATE progreso_estudiantes SET seccion_e_completada = 1, estado = 'completada', fecha_finalizacion = CURRENT_TIMESTAMP WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
            header("Location: actividades.php?id=$lectura_id&step=FIN"); exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluación - Paso <?php echo $step; ?></title>
    <style>
        :root {
            --primary: #3498db;
            --secondary: #2c3e50;
            --success: #27ae60;
            --bg: #f4f7f9;
            --white: #ffffff;
        }

        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background-color: var(--bg); 
            margin: 0; 
            padding: 10px;
            color: var(--secondary);
            line-height: 1.5;
        }

        /* Stepper Responsivo */
        .stepper { 
            display: flex; 
            justify-content: center; 
            gap: 8px; 
            margin: 20px 0; 
        }

        .step-circle { 
            width: 32px; 
            height: 32px; 
            border-radius: 50%; 
            background: #cbd5e0; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-weight: bold; 
            color: white; 
            font-size: 0.8rem;
        }

        .step-active { background: var(--primary); transform: scale(1.1); box-shadow: 0 0 10px rgba(52, 152, 219, 0.3); }

        /* Contenedor principal */
        .card { 
            background: var(--white); 
            padding: 20px; 
            border-radius: 12px; 
            box-shadow: 0 4px 20px rgba(0,0,0,0.08); 
            max-width: 800px; 
            margin: 0 auto 40px auto; 
            box-sizing: border-box;
        }

        @media (min-width: 768px) {
            .card { padding: 40px; }
            body { padding: 20px; }
        }

        h2 { color: var(--secondary); margin-top: 0; font-size: 1.4rem; border-bottom: 2px solid #edf2f7; padding-bottom: 10px; }

        /* Estilos de Formulario */
        textarea { 
            width: 100%; 
            height: 120px; 
            padding: 12px; 
            border: 1px solid #cbd5e0; 
            border-radius: 8px; 
            font-family: inherit; 
            font-size: 1rem; 
            box-sizing: border-box;
            margin-top: 10px;
        }

        .pregunta-item {
            margin-bottom: 25px;
            padding-bottom: 15px;
        }

        /* Radio buttons grandes para móvil */
        label {
            display: block;
            background: #f8fafc;
            padding: 12px 15px;
            margin-bottom: 8px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s;
        }

        label:hover { background: #edf2f7; }

        input[type="radio"] {
            margin-right: 10px;
            transform: scale(1.2);
        }

        /* Ejercicio de completar (Cloze) */
        .hueco-input { 
            border: none; 
            border-bottom: 2px solid var(--primary); 
            width: 100px; 
            text-align: center; 
            font-weight: bold; 
            color: var(--secondary);
            font-size: 1rem;
            background: transparent;
        }

        .word-bank {
            background: #eef2f7;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            border-left: 4px solid var(--primary);
        }

        /* Ejercicio de Secuenciación */
        .secuencia-row {
            display: flex;
            align-items: center;
            gap: 15px;
            background: #f8fafc;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 10px;
            border: 1px solid #e2e8f0;
        }

        select {
            padding: 8px;
            border-radius: 6px;
            border: 1px solid #cbd5e0;
            font-weight: bold;
        }

        /* Botón de envío */
        .btn-enviar { 
            background: var(--success); 
            color: white; 
            padding: 16px 30px; 
            border: none; 
            border-radius: 8px; 
            cursor: pointer; 
            font-size: 1.1rem; 
            font-weight: bold;
            width: 100%; /* Botón grande en móvil */
            margin-top: 20px;
            transition: background 0.3s;
        }

        @media (min-width: 480px) {
            .btn-enviar { width: auto; display: inline-block; }
        }

        .btn-enviar:hover { background: #219150; }
        
        .nav-footer { text-align: right; }

    </style>
</head>
<body>

<div class="stepper">
    <?php foreach(['A','B','C','D','E'] as $s): ?>
        <div class="step-circle <?php echo ($step == $s) ? 'step-active' : ''; ?>"><?php echo $s; ?></div>
    <?php endforeach; ?>
</div>

<div class="card">
    <form method="POST" autocomplete="off">
        <input type="hidden" name="current_step" value="<?php echo $step; ?>">

        <?php if ($step === 'A'): ?>
            <h2>Sección A: Preguntas Abiertas</h2>
            <p style="color: #666; font-size: 0.9rem;">Responde de manera detallada basándote en la lectura.</p>
            <?php 
            $pregs = $pdo->prepare("SELECT * FROM preguntas_abiertas WHERE lectura_id = ? ORDER BY orden ASC");
            $pregs->execute([$lectura_id]);
            foreach ($pregs as $p): ?>
                <div class="pregunta-item">
                    <p><strong><?php echo $p['pregunta_texto']; ?></strong></p>
                    <textarea name="abiertas[<?php echo $p['id']; ?>]" required placeholder="Escribe tu respuesta aquí..."></textarea>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'B'): ?>
            <h2>Sección B: Opción Múltiple</h2>
            <?php 
            $pregs = $pdo->prepare("SELECT * FROM preguntas_multiple WHERE lectura_id = ? ORDER BY orden ASC");
            $pregs->execute([$lectura_id]);
            foreach ($pregs as $p): ?>
                <div class="pregunta-item">
                    <p><strong><?php echo htmlspecialchars($p['pregunta_en']); ?></strong></p>
                    <?php foreach(['a','b','c','d'] as $opt): ?>
                        <label>
                            <input type="radio" name="multiple[<?php echo $p['id']; ?>]" value="<?php echo strtoupper($opt); ?>" required> 
                            <?php echo htmlspecialchars($p['opcion_'.$opt]); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'C'): ?>
            <h2>Sección C: Completar el texto</h2>
            <?php 
            $ej = $pdo->prepare("SELECT * FROM ejercicio_completar WHERE lectura_id = ?");
            $ej->execute([$lectura_id]);
            $data = $ej->fetch();
            $banco = json_decode($data['banco_palabras'], true);
            shuffle($banco);
            ?>
            <div class="word-bank">
                <strong>Banco de palabras:</strong><br>
                <?php echo implode(" • ", $banco); ?>
            </div>
            
            <?php
            $render = preg_replace_callback('/\[(\d+)\]/', function($m) {
                return '<input type="text" name="huecos['.$m[1].']" class="hueco-input" required>';
            }, $data['texto_con_huecos']);
            echo "<div style='line-height:2.2; font-size: 1.1rem;'>" . $render . "</div>";
            ?>

        <?php elseif ($step === 'D'): ?>
            <h2>Actividad 3: Vocabulario Técnico Médico</h2>
            <p style="color: #666; font-size: 0.9rem; margin-bottom: 20px;">Selecciona la traducción correcta al español.</p>
            
            <?php 
            $stmt = $pdo->prepare("SELECT * FROM vocabulario WHERE lectura_id = ? ORDER BY orden ASC");
            $stmt->execute([$lectura_id]);
            $vocab_items = $stmt->fetchAll();
            $pool_espanol = array_column($vocab_items, 'termino_espanol');

            foreach ($vocab_items as $v): 
                $opciones = [$v['termino_espanol']];
                $distractores = array_diff($pool_espanol, [$v['termino_espanol']]);
                if (count($distractores) >= 3) {
                    $random_keys = array_rand($distractores, 3);
                    foreach ((array)$random_keys as $rk) $opciones[] = $distractores[$rk];
                } else {
                    foreach ($distractores as $d) $opciones[] = $d;
                }
                shuffle($opciones);
            ?>
                <div class="pregunta-item">
                    <p style="font-size: 1.1rem;">Término: <strong style="color: var(--primary);"><?php echo htmlspecialchars($v['termino_ingles']); ?></strong></p>
                    <?php foreach ($opciones as $opt): ?>
                        <label>
                            <input type="radio" name="vocabulario[<?php echo $v['id']; ?>]" value="<?php echo htmlspecialchars($opt); ?>" required> 
                            <?php echo htmlspecialchars($opt); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'E'): ?>
            <h2>Sección E: Secuenciación de Ideas</h2>
            <p style="color: #666; font-size: 0.9rem; margin-bottom: 20px;">Ordena cronológicamente los eventos de la lectura (1 es el primero).</p>
            <?php 
            $stmt = $pdo->prepare("SELECT id, idea_texto FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?) ORDER BY RAND()");
            $stmt->execute([$lectura_id]);
            $ideas = $stmt->fetchAll();
            foreach ($ideas as $i): ?>
                <div class="secuencia-row">
                    <select name="secuencia[<?php echo $i['id']; ?>]" required>
                        <option value="">-</option>
                        <?php for($n=1; $n<=count($ideas); $n++) echo "<option value='$n'>$n</option>"; ?>
                    </select>
                    <span style="font-size: 0.95rem;"><?php echo $i['idea_texto']; ?></span>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'FIN'): ?>
            <div style="text-align:center; padding: 20px 0;">
                <div style="font-size: 4rem; margin-bottom: 10px;">🏆</div>
                <h2>¡Excelente trabajo!</h2>
                <p>Has completado satisfactoriamente todas las secciones de esta lectura científica.</p>
                <div style="margin-top: 30px;">
                    <a href="catalogo.php" class="btn-enviar" style="text-decoration:none;">Volver a mi Biblioteca</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if($step !== 'FIN'): ?>
            <div class="nav-footer">
                <button type="submit" class="btn-enviar">Guardar y Continuar →</button>
            </div>
        <?php endif; ?>
    </form>
</div>

</body>
</html>
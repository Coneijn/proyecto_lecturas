<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';

// 1. VALIDACIÓN Y SEGURIDAD
$lectura_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$lectura_id) { header("Location: catalogo.php"); exit; }

// Generar CSRF si no existe
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. OBTENER PROGRESO
$stmt = $pdo->prepare("SELECT * FROM progreso_estudiantes WHERE estudiante_id = ? AND lectura_id = ?");
$stmt->execute([$user_id, $lectura_id]);
$progreso = $stmt->fetch();

// Determinar el paso actual automáticamente
$step = $_GET['step'] ?? null;
if (!$step) {
    if (!$progreso || !$progreso['seccion_a_completada']) $step = 'A';
    elseif (!$progreso['seccion_b_completada']) $step = 'B';
    elseif (!$progreso['seccion_c_completada']) $step = 'C';
    elseif (!$progreso['seccion_d_completada']) $step = 'D';
    elseif (!$progreso['seccion_e_completada']) $step = 'E';
    else $step = 'FIN';
}

// 3. PROCESAMIENTO DE RESPUESTAS (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Verificación Anti-CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error de seguridad. Por favor recarga la página.");
    }

    $current = $_POST['current_step'];

    switch ($current) {
        case 'A': // Preguntas Abiertas (Sin autoevaluación por ahora)
            if (isset($_POST['abiertas'])) {
                foreach ($_POST['abiertas'] as $id => $texto) {
                    $texto_limpio = trim($texto);
                    $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, pregunta_abierta_id, respuesta, puntos_posibles) VALUES (?, ?, 'abierta', ?, ?, 2.0) ON DUPLICATE KEY UPDATE respuesta = VALUES(respuesta)");
                    $ins->execute([$user_id, $lectura_id, $id, json_encode(['texto' => $texto_limpio])]);
                }
                $pdo->prepare("UPDATE progreso_estudiantes SET seccion_a_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
                header("Location: actividades.php?id=$lectura_id&step=B"); exit;
            }
            break;

        case 'B': // Opción Múltiple
            if (isset($_POST['multiple'])) {
                foreach ($_POST['multiple'] as $id => $opcion) {
                    $stmt = $pdo->prepare("SELECT respuesta_correcta, puntos FROM preguntas_multiple WHERE id = ?");
                    $stmt->execute([$id]);
                    $preg = $stmt->fetch();
                    
                    // Comparación estricta
                    $puntos = ($opcion === $preg['respuesta_correcta']) ? 2.0 : 0;
                    
                    $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, ejercicio_id, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'multiple', ?, ?, ?, 2.0, 1) ON DUPLICATE KEY UPDATE respuesta=VALUES(respuesta), puntuacion=VALUES(puntuacion)");
                    $ins->execute([$user_id, $lectura_id, $id, json_encode(['seleccion' => $opcion]), $puntos]);
                }
                $pdo->prepare("UPDATE progreso_estudiantes SET seccion_b_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
                header("Location: actividades.php?id=$lectura_id&step=C"); exit;
            }
            break;

        case 'C': // Completar (FLEXIBLE: Mayúsculas/Minúsculas)
            $stmt = $pdo->prepare("SELECT solucion FROM ejercicio_completar WHERE lectura_id = ?");
            $stmt->execute([$lectura_id]);
            $ej = $stmt->fetch();
            
            if ($ej && isset($_POST['huecos'])) {
                $soluciones = json_decode($ej['solucion'], true);
                $puntos_obtenidos = 0;
                $total_huecos = count($soluciones);
                $valor_hueco = ($total_huecos > 0) ? (2.0 / $total_huecos) : 0; 

                foreach ($_POST['huecos'] as $idx => $val) {
                    // Normalización UTF-8 a minúsculas para comparar
                    $resp_alumno = mb_strtolower(trim($val), 'UTF-8');
                    $resp_correcta = isset($soluciones[$idx-1]) ? mb_strtolower(trim($soluciones[$idx-1]), 'UTF-8') : '';

                    if ($resp_alumno === $resp_correcta) {
                        $puntos_obtenidos += $valor_hueco;
                    }
                }
                
                $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'completar', ?, ?, 2.0, 1) ON DUPLICATE KEY UPDATE puntuacion=VALUES(puntuacion), respuesta=VALUES(respuesta)");
                $ins->execute([$user_id, $lectura_id, json_encode($_POST['huecos']), $puntos_obtenidos]);
                
                $pdo->prepare("UPDATE progreso_estudiantes SET seccion_c_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
                header("Location: actividades.php?id=$lectura_id&step=D"); exit;
            }
            break;
            
        case 'D': // Vocabulario (FLEXIBLE)
            if (isset($_POST['vocabulario'])) {
                $puntos_v = 0;
                $total_items = count($_POST['vocabulario']);
                $valor_item = ($total_items > 0) ? (2.0 / $total_items) : 0;

                foreach ($_POST['vocabulario'] as $id => $resp_usuario) {
                    $check = $pdo->prepare("SELECT termino_espanol FROM vocabulario WHERE id = ?");
                    $check->execute([$id]);
                    $correcta_db = $check->fetchColumn();

                    // Comparación flexible
                    if (mb_strtolower(trim($correcta_db), 'UTF-8') === mb_strtolower(trim($resp_usuario), 'UTF-8')) {
                        $puntos_v += $valor_item;
                    }
                }
                $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'vocabulario', ?, ?, 2.0, 1) ON DUPLICATE KEY UPDATE puntuacion=VALUES(puntuacion)");
                $ins->execute([$user_id, $lectura_id, json_encode($_POST['vocabulario']), $puntos_v]);

                $pdo->prepare("UPDATE progreso_estudiantes SET seccion_d_completada = 1 WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
                header("Location: actividades.php?id=$lectura_id&step=E"); exit;
            }
            break;

        case 'E': // Secuenciación
            if (isset($_POST['secuencia'])) {
                $stmt = $pdo->prepare("SELECT orden_correcto FROM ejercicio_secuencia WHERE lectura_id = ?");
                $stmt->execute([$lectura_id]);
                $res_sec = $stmt->fetch();
                
                $correct_order = json_decode($res_sec['orden_correcto'], true);
                
                $user_selection = $_POST['secuencia']; 
                asort($user_selection); 
                $user_ordered_ids = array_keys($user_selection);
                
                $puntos_e = (array_values($user_ordered_ids) == array_values($correct_order)) ? 2.0 : 0.0;

                $ins = $pdo->prepare("INSERT INTO respuestas_estudiantes (estudiante_id, lectura_id, tipo_ejercicio, respuesta, puntuacion, puntos_posibles, revisado) VALUES (?, ?, 'secuencia', ?, ?, 2.0, 1) ON DUPLICATE KEY UPDATE respuesta=VALUES(respuesta), puntuacion=VALUES(puntuacion)");
                $ins->execute([$user_id, $lectura_id, json_encode($_POST['secuencia']), $puntos_e]);

                // FINALIZAR
                $pdo->prepare("UPDATE progreso_estudiantes SET seccion_e_completada = 1, estado = 'completada', fecha_finalizacion = CURRENT_TIMESTAMP WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id]);
                
                // CALCULAR TOTAL GLOBAL
                $pdo->prepare("UPDATE progreso_estudiantes SET puntuacion_total = (
                    SELECT SUM(puntuacion) FROM respuestas_estudiantes WHERE estudiante_id = ? AND lectura_id = ?
                ) WHERE estudiante_id = ? AND lectura_id = ?")->execute([$user_id, $lectura_id, $user_id, $lectura_id]);

                header("Location: actividades.php?id=$lectura_id&step=FIN"); exit;
            }
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluación - SLCFM</title>
    <style>
        :root {
            --umsnh-blue: #10316b;
            --accent: #00b4d8;
            --bg-light: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #27ae60;
        }

        body { 
            font-family: 'Segoe UI', system-ui, sans-serif; 
            background-color: var(--bg-light); 
            color: var(--text-dark);
            margin: 0;
            padding-bottom: 60px;
        }

        /* --- HEADER --- */
        .top-bar { 
            background: var(--white); 
            padding: 10px 5%; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            border-bottom: 4px solid var(--umsnh-blue);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .logos-area { display: flex; gap: 15px; align-items: center; }
        .logo-img { height: 45px; width: auto; object-fit: contain; }

        /* --- STEPPER --- */
        .stepper-container {
            background: var(--white);
            padding: 20px 0;
            margin-bottom: 30px;
            border-bottom: 1px solid #e2e8f0;
        }

        .stepper { 
            display: flex; 
            justify-content: center; 
            gap: 15px; 
            max-width: 600px;
            margin: 0 auto;
        }

        .step-circle { 
            width: 40px; height: 40px; 
            border-radius: 50%; 
            background: #e2e8f0; 
            color: #64748b;
            display: flex; align-items: center; justify-content: center; 
            font-weight: bold; 
            font-size: 0.9rem;
            transition: all 0.3s;
        }

        .step-active { 
            background: var(--umsnh-blue); 
            color: white; 
            transform: scale(1.1); 
            box-shadow: 0 0 10px rgba(16, 49, 107, 0.3); 
        }

        /* --- CONTENEDOR PRINCIPAL --- */
        .card { 
            background: var(--white); 
            max-width: 850px; 
            margin: 0 auto; 
            padding: 40px; 
            border-radius: 12px; 
            box-shadow: 0 4px 20px rgba(0,0,0,0.06); 
        }

        h2 { 
            color: var(--umsnh-blue); 
            margin-top: 0; 
            border-bottom: 2px solid #f1f5f9; 
            padding-bottom: 15px; 
            font-size: 1.4rem;
        }

        p.instruccion { color: #64748b; font-size: 0.95rem; margin-bottom: 25px; font-style: italic; }

        /* PREGUNTAS */
        .pregunta-item { margin-bottom: 30px; }
        .pregunta-titulo { font-weight: 700; margin-bottom: 10px; display: block; color: #334155; font-size: 1.05rem; }

        /* INPUTS */
        textarea { 
            width: 100%; height: 100px; 
            padding: 12px; 
            border: 1px solid #cbd5e1; border-radius: 8px; 
            font-family: inherit; font-size: 1rem;
            box-sizing: border-box;
        }
        textarea:focus { outline: none; border-color: var(--umsnh-blue); }

        /* RADIO BUTTONS GRANDES */
        label.option-label {
            display: flex; align-items: center;
            padding: 12px 15px; margin-bottom: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
            cursor: pointer; transition: 0.2s;
        }
        label.option-label:hover { background: #f1f5f9; border-color: #cbd5e1; }
        input[type="radio"] { margin-right: 12px; transform: scale(1.2); }

        /* CLOZE TEST */
        .cloze-box {
            line-height: 2.2; font-size: 1.15rem; text-align: justify;
            background: #fff; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;
        }
        .hueco-input {
            border: none; border-bottom: 2px solid var(--umsnh-blue);
            background: #f0f9ff; text-align: center;
            font-weight: bold; color: var(--umsnh-blue);
            width: 120px; padding: 2px 5px; margin: 0 5px; font-size: 1rem;
        }
        .word-bank {
            background: #eef2ff; border-left: 4px solid var(--umsnh-blue);
            padding: 15px; margin-bottom: 20px; border-radius: 4px;
            color: #312e81; font-weight: 500;
        }

        /* BOTÓN */
        .btn-enviar {
            background: var(--success); color: white;
            padding: 15px 40px; border: none; border-radius: 50px;
            font-size: 1.1rem; font-weight: bold; cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            display: inline-block; margin-top: 20px;
        }
        .btn-enviar:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3); }

        @media (max-width: 600px) {
            .card { padding: 20px; margin: 10px; }
            .logos-area img { height: 35px; }
        }
    </style>
</head>
<body>

<div class="top-bar">
    <div class="logos-area">
        <img src="assets/img/logo_umsnh.svg" alt="UMSNH" class="logo-img">
        <img src="assets/img/logo_idiomas.png" alt="Idiomas" class="logo-img">
    </div>
    <a href="catalogo.php" style="color:#64748b; text-decoration:none; font-weight:bold;">Salir</a>
</div>

<div class="stepper-container">
    <div class="stepper">
        <?php foreach(['A','B','C','D','E'] as $s): ?>
            <div class="step-circle <?php echo ($step == $s) ? 'step-active' : ''; ?>">
                <?php echo $s; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card">
    <form method="POST" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="current_step" value="<?php echo htmlspecialchars($step); ?>">

        <?php if ($step === 'A'): ?>
            <h2>Sección A: Análisis Crítico</h2>
            <p class="instruccion">Responde de manera detallada. Tus respuestas serán revisadas por el docente.</p>
            <?php 
            $pregs = $pdo->prepare("SELECT * FROM preguntas_abiertas WHERE lectura_id = ? ORDER BY orden ASC");
            $pregs->execute([$lectura_id]);
            foreach ($pregs as $p): ?>
                <div class="pregunta-item">
                    <span class="pregunta-titulo"><?php echo htmlspecialchars($p['pregunta_texto']); ?></span>
                    <textarea name="abiertas[<?php echo $p['id']; ?>]" required placeholder="Escribe tu análisis aquí..."></textarea>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'B'): ?>
            <h2>Sección B: Comprensión Lectora</h2>
            <p class="instruccion">Selecciona la opción correcta basada en el texto en inglés.</p>
            <?php 
            $pregs = $pdo->prepare("SELECT * FROM preguntas_multiple WHERE lectura_id = ? ORDER BY orden ASC");
            $pregs->execute([$lectura_id]);
            foreach ($pregs as $p): ?>
                <div class="pregunta-item">
                    <span class="pregunta-titulo"><?php echo htmlspecialchars($p['pregunta_en']); ?></span>
                    <?php foreach(['a','b','c','d'] as $opt): ?>
                        <label class="option-label">
                            <input type="radio" name="multiple[<?php echo $p['id']; ?>]" value="<?php echo strtoupper($opt); ?>" required> 
                            <?php echo htmlspecialchars($p['opcion_'.$opt]); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'C'): ?>
            <h2>Sección C: Completar Texto</h2>
            <p class="instruccion">Rellena los espacios utilizando las palabras del banco.</p>
            <?php 
            $ej = $pdo->prepare("SELECT * FROM ejercicio_completar WHERE lectura_id = ?");
            $ej->execute([$lectura_id]);
            $data = $ej->fetch();
            
            if ($data):
                $banco = json_decode($data['banco_palabras'], true);
                if(is_array($banco)) shuffle($banco);
            ?>
                <div class="word-bank">
                    <i class="fa-solid fa-layer-group"></i> <strong>Banco de Palabras:</strong><br>
                    <?php 
                    $banco_seguro = array_map(function($w){ return htmlspecialchars($w); }, $banco);
                    echo implode(" &nbsp;&bull;&nbsp; ", $banco_seguro); 
                    ?>
                </div>
                
                <div class="cloze-box">
                    <?php
                    $texto_seguro = htmlspecialchars($data['texto_con_huecos']);
                    $render = preg_replace_callback('/\[(\d+)\]/', function($m) {
                        return '<input type="text" name="huecos['.$m[1].']" class="hueco-input" autocomplete="off" required>';
                    }, $texto_seguro);
                    echo $render;
                    ?>
                </div>
            <?php endif; ?>

        <?php elseif ($step === 'D'): ?>
            <h2>Sección D: Vocabulario Técnico</h2>
            <p class="instruccion">Selecciona la traducción médica correcta.</p>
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
                    $opciones = array_merge($opciones, $distractores);
                }
                shuffle($opciones);
            ?>
                <div class="pregunta-item">
                    <span class="pregunta-titulo" style="color:var(--umsnh-blue); font-size:1.2rem;">
                        <?php echo htmlspecialchars($v['termino_ingles']); ?>
                    </span>
                    <?php foreach ($opciones as $opt_text): ?>
                        <label class="option-label">
                            <input type="radio" name="vocabulario[<?php echo $v['id']; ?>]" value="<?php echo htmlspecialchars($opt_text); ?>" required> 
                            <?php echo htmlspecialchars($opt_text); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'E'): ?>
            <h2>Sección E: Secuenciación</h2>
            <p class="instruccion">Ordena cronológicamente los siguientes eventos (1 es el primero).</p>
            <?php 
            $stmt = $pdo->prepare("SELECT id, idea_texto FROM ideas_secuencia WHERE ejercicio_id = (SELECT id FROM ejercicio_secuencia WHERE lectura_id = ? LIMIT 1) ORDER BY RAND()");
            $stmt->execute([$lectura_id]);
            $ideas = $stmt->fetchAll();
            
            foreach ($ideas as $i): ?>
                <div class="pregunta-item" style="display:flex; align-items:center; gap:15px; background:#f8fafc; padding:15px; border-radius:8px; border:1px solid #e2e8f0;">
                    <select name="secuencia[<?php echo $i['id']; ?>]" required style="padding:8px; border-radius:6px; font-weight:bold; border-color:#cbd5e1;">
                        <option value="">-</option>
                        <?php for($n=1; $n<=count($ideas); $n++) echo "<option value='$n'>$n</option>"; ?>
                    </select>
                    <span style="font-size:0.95rem;"><?php echo htmlspecialchars($i['idea_texto']); ?></span>
                </div>
            <?php endforeach; ?>

        <?php elseif ($step === 'FIN'): ?>
            <div style="text-align:center; padding: 40px 0;">
                <div style="font-size: 5rem; margin-bottom: 20px; color: var(--success);">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <h2 style="border:none;">¡Evaluación Enviada!</h2>
                <p>Has completado satisfactoriamente esta lectura.</p>
                <div style="margin-top: 30px;">
                    <a href="catalogo.php" class="btn-enviar" style="text-decoration:none; padding: 15px 40px;">
                        Volver a la Biblioteca
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <?php if($step !== 'FIN'): ?>
            <div style="text-align: right; margin-top: 30px;">
                <button type="submit" class="btn-enviar">Guardar y Siguiente <i class="fa-solid fa-arrow-right"></i></button>
            </div>
        <?php endif; ?>
    </form>
</div>

</body>
</html>
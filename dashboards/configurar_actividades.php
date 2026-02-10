<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. VERIFICACIÓN DE ROL
if (!in_array($_SESSION['tipo'], ['admin', 'profesor'])) {
    header("Location: ../index.php");
    exit;
}

$lectura_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$lectura_id) {
    $back_link = ($_SESSION['tipo'] === 'admin') ? 'lecturas_gestion.php' : 'lecturas_gestion_profesor.php';
    header("Location: $back_link");
    exit;
}

// Obtener datos de la lectura
$stmt = $pdo->prepare("SELECT titulo FROM lecturas WHERE id = ?");
$stmt->execute([$lectura_id]);
$lectura = $stmt->fetch();
if (!$lectura) die("Lectura no encontrada.");

$mensaje = "";
$tab_activa = "A"; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error de seguridad CSRF.");
    }

    $tab_activa = $_POST['seccion_guardada'];

    // --- SECCIÓN A ---
    if ($tab_activa === 'A') {
        $pdo->prepare("DELETE FROM preguntas_abiertas WHERE lectura_id = ?")->execute([$lectura_id]);
        if (isset($_POST['preguntas_a'])) {
            $sql = "INSERT INTO preguntas_abiertas (lectura_id, pregunta_texto, guia_respuesta, orden) VALUES (?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            foreach ($_POST['preguntas_a'] as $idx => $txt) {
                if(trim($txt) !== '') {
                    $guia = $_POST['guias_a'][$idx] ?? '';
                    $stmt->execute([$lectura_id, $txt, $guia, $idx+1]);
                }
            }
        }
        $mensaje = "✅ Sección A guardada.";
    }

    // --- SECCIÓN B ---
    if ($tab_activa === 'B') {
        $pdo->prepare("DELETE FROM preguntas_multiple WHERE lectura_id = ?")->execute([$lectura_id]);
        if (isset($_POST['preguntas_b'])) {
            $sql = "INSERT INTO preguntas_multiple (lectura_id, pregunta_en, opcion_a, opcion_b, opcion_c, opcion_d, respuesta_correcta, orden) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            foreach ($_POST['preguntas_b'] as $i => $txt) {
                if(trim($txt) !== '') {
                    $opA = $_POST['opcion_a'][$i]; $opB = $_POST['opcion_b'][$i];
                    $opC = $_POST['opcion_c'][$i]; $opD = $_POST['opcion_d'][$i];
                    $correcta = $_POST['correcta'][$i];
                    $stmt->execute([$lectura_id, $txt, $opA, $opB, $opC, $opD, $correcta, $i+1]);
                }
            }
        }
        $mensaje = "✅ Sección B guardada.";
    }

    // --- SECCIÓN C ---
    if ($tab_activa === 'C') {
        $pdo->prepare("DELETE FROM ejercicio_completar WHERE lectura_id = ?")->execute([$lectura_id]);
        $texto = $_POST['texto_con_huecos'];
        if (trim($texto) !== '') {
            preg_match_all('/\[(.*?)\]/', $texto, $matches);
            $soluciones = $matches[1]; 
            $texto_guardar = $texto;
            foreach ($soluciones as $k => $palabra) {
                $pos = strpos($texto_guardar, "[$palabra]");
                if ($pos !== false) {
                    $texto_guardar = substr_replace($texto_guardar, "[".($k+1)."]", $pos, strlen($palabra)+2);
                }
            }
            $banco = $soluciones; 
            if(isset($_POST['distractores']) && !empty($_POST['distractores'])) {
                $extras = array_map('trim', explode(',', $_POST['distractores']));
                $banco = array_merge($banco, $extras);
            }
            $stmt = $pdo->prepare("INSERT INTO ejercicio_completar (lectura_id, texto_con_huecos, solucion, banco_palabras) VALUES (?, ?, ?, ?)");
            $stmt->execute([$lectura_id, $texto_guardar, json_encode($soluciones), json_encode($banco)]);
        }
        $mensaje = "✅ Sección C guardada.";
    }

    // --- SECCIÓN D ---
    if ($tab_activa === 'D') {
        $pdo->prepare("DELETE FROM vocabulario WHERE lectura_id = ?")->execute([$lectura_id]);
        if (isset($_POST['ingles'])) {
            $stmt = $pdo->prepare("INSERT INTO vocabulario (lectura_id, termino_ingles, termino_espanol, orden) VALUES (?, ?, ?, ?)");
            foreach ($_POST['ingles'] as $i => $en) {
                $es = $_POST['espanol'][$i];
                if(trim($en) !== '') {
                    $stmt->execute([$lectura_id, $en, $es, $i+1]);
                }
            }
        }
        $mensaje = "✅ Sección D guardada.";
    }

    // --- SECCIÓN E (CORREGIDO: orden_idea) ---
    if ($tab_activa === 'E') {
        $stmt_del = $pdo->prepare("SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?");
        $stmt_del->execute([$lectura_id]);
        $existente = $stmt_del->fetch();
        
        if($existente) {
            $pdo->prepare("DELETE FROM ideas_secuencia WHERE ejercicio_id = ?")->execute([$existente['id']]);
            $pdo->prepare("DELETE FROM ejercicio_secuencia WHERE id = ?")->execute([$existente['id']]);
        }

        if (isset($_POST['pasos'])) {
            $pdo->prepare("INSERT INTO ejercicio_secuencia (lectura_id, orden_correcto) VALUES (?, ?)")->execute([$lectura_id, '[]']); 
            $ejercicio_id = $pdo->lastInsertId();

            $ids_ordenados = [];
            // CORRECCIÓN: Usamos 'orden_idea' que es el nombre real en la BD
            $stmt_item = $pdo->prepare("INSERT INTO ideas_secuencia (ejercicio_id, idea_texto, orden_idea) VALUES (?, ?, ?)");
            
            foreach ($_POST['pasos'] as $i => $texto) {
                if(trim($texto) !== '') {
                    $stmt_item->execute([$ejercicio_id, $texto, $i+1]);
                    $ids_ordenados[] = $pdo->lastInsertId(); 
                }
            }
            $pdo->prepare("UPDATE ejercicio_secuencia SET orden_correcto = ? WHERE id = ?")->execute([json_encode($ids_ordenados), $ejercicio_id]);
        }
        $mensaje = "✅ Sección E guardada.";
    }
}

// --- CARGAR DATOS ---
$preguntas_a = $pdo->prepare("SELECT * FROM preguntas_abiertas WHERE lectura_id = ? ORDER BY orden ASC");
$preguntas_a->execute([$lectura_id]);
$data_a = $preguntas_a->fetchAll();

$preguntas_b = $pdo->prepare("SELECT * FROM preguntas_multiple WHERE lectura_id = ? ORDER BY orden ASC");
$preguntas_b->execute([$lectura_id]);
$data_b = $preguntas_b->fetchAll();

$stmt_c = $pdo->prepare("SELECT * FROM ejercicio_completar WHERE lectura_id = ?");
$stmt_c->execute([$lectura_id]);
$data_c = $stmt_c->fetch();
$texto_visual_c = "";
$distractores_str = "";
if ($data_c) {
    $texto_visual_c = $data_c['texto_con_huecos'];
    $soluciones = json_decode($data_c['solucion'], true);
    $banco_guardado = json_decode($data_c['banco_palabras'], true);
    foreach ($soluciones as $k => $sol) {
        $texto_visual_c = str_replace("[".($k+1)."]", "[$sol]", $texto_visual_c);
    }
    $diff = array_diff($banco_guardado, $soluciones);
    $distractores_str = implode(", ", $diff);
}

$data_d = $pdo->prepare("SELECT * FROM vocabulario WHERE lectura_id = ? ORDER BY orden ASC");
$data_d->execute([$lectura_id]);
$data_d = $data_d->fetchAll();

// E (CORREGIDO: orden_idea)
$data_e = [];
$stmt_e_parent = $pdo->prepare("SELECT id FROM ejercicio_secuencia WHERE lectura_id = ?");
$stmt_e_parent->execute([$lectura_id]);
$parent_e = $stmt_e_parent->fetch();
if ($parent_e) {
    // CORRECCIÓN: Ordenar por 'orden_idea'
    $stmt_items = $pdo->prepare("SELECT * FROM ideas_secuencia WHERE ejercicio_id = ? ORDER BY orden_idea ASC");
    $stmt_items->execute([$parent_e['id']]);
    $data_e = $stmt_items->fetchAll();
}

$link_volver = ($_SESSION['tipo'] === 'admin') ? 'lecturas_gestion.php' : 'lecturas_gestion_profesor.php';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar Actividades - SLCFM</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --umsnh-blue: #10316b; --accent: #00b4d8; --bg-gray: #f4f6f8; --white: #ffffff; --text-dark: #1e293b; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--bg-gray); margin: 0; color: var(--text-dark); }
        .top-bar { background: var(--white); padding: 10px 5%; display: flex; justify-content: space-between; align-items: center; border-bottom: 4px solid var(--umsnh-blue); }
        .logos-area img { height: 45px; margin-right: 15px; }
        .container { max-width: 1000px; margin: 30px auto; padding: 20px; }
        .tabs { display: flex; border-bottom: 2px solid #e2e8f0; margin-bottom: 20px; overflow-x: auto; }
        .tab-btn { padding: 12px 20px; cursor: pointer; border: none; background: none; font-weight: bold; color: #64748b; border-bottom: 3px solid transparent; white-space: nowrap; }
        .tab-btn:hover { color: var(--umsnh-blue); }
        .tab-btn.active { color: var(--umsnh-blue); border-bottom-color: var(--umsnh-blue); }
        .tab-content { display: none; background: var(--white); padding: 30px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .tab-content.active { display: block; }
        label { display: block; font-weight: bold; margin-bottom: 5px; color: #475569; }
        input[type="text"], textarea, select { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; margin-bottom: 10px; }
        .item-row { background: #f8fafc; padding: 15px; border-radius: 6px; border: 1px solid #e2e8f0; margin-bottom: 15px; position: relative; }
        .btn-remove { position: absolute; top: 10px; right: 10px; color: #ef4444; cursor: pointer; border: none; background: none; }
        .btn { padding: 10px 20px; border-radius: 6px; border: none; cursor: pointer; font-weight: bold; color: white; }
        .btn-primary { background: var(--umsnh-blue); }
        .btn-add { background: var(--accent); margin-bottom: 15px; display: inline-block; }
        .alert-success { background: #dcfce7; color: #166534; padding: 15px; border-radius: 6px; margin-bottom: 20px; }
    </style>
</head>
<body>

<div class="top-bar">
    <div class="logos-area">
        <img src="../assets/img/logo_umsnh.svg" alt="UMSNH">
        <img src="../assets/img/logo_idiomas.png" alt="Idiomas">
    </div>
    <a href="<?php echo $link_volver; ?>" style="text-decoration:none; color:#64748b; font-weight:bold;"><i class="fa-solid fa-arrow-left"></i> Volver</a>
</div>

<div class="container">
    <h2>Configurando: <span style="color:var(--umsnh-blue);"><?php echo htmlspecialchars($lectura['titulo']); ?></span></h2>

    <?php if ($mensaje): ?>
        <div class="alert-success"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="tabs">
        <button class="tab-btn <?php echo ($tab_activa == 'A') ? 'active' : ''; ?>" onclick="openTab('A')">A. Abiertas</button>
        <button class="tab-btn <?php echo ($tab_activa == 'B') ? 'active' : ''; ?>" onclick="openTab('B')">B. Múltiple</button>
        <button class="tab-btn <?php echo ($tab_activa == 'C') ? 'active' : ''; ?>" onclick="openTab('C')">C. Completar</button>
        <button class="tab-btn <?php echo ($tab_activa == 'D') ? 'active' : ''; ?>" onclick="openTab('D')">D. Vocabulario</button>
        <button class="tab-btn <?php echo ($tab_activa == 'E') ? 'active' : ''; ?>" onclick="openTab('E')">E. Secuencia</button>
    </div>

    <div id="tab-A" class="tab-content <?php echo ($tab_activa == 'A') ? 'active' : ''; ?>">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="seccion_guardada" value="A">
            <div id="container-A">
                <?php foreach($data_a as $item): ?>
                <div class="item-row">
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()"><i class="fa-solid fa-trash"></i></button>
                    <label>Pregunta</label>
                    <input type="text" name="preguntas_a[]" value="<?php echo htmlspecialchars($item['pregunta_texto']); ?>" required>
                    <label>Guía de Respuesta</label>
                    <textarea name="guias_a[]" rows="2"><?php echo htmlspecialchars($item['guia_respuesta']); ?></textarea>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-add" onclick="addOpenQuestion()"><i class="fa-solid fa-plus"></i> Agregar Pregunta</button>
            <hr><button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </form>
    </div>

    <div id="tab-B" class="tab-content <?php echo ($tab_activa == 'B') ? 'active' : ''; ?>">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="seccion_guardada" value="B">
            <div id="container-B">
                <?php foreach($data_b as $item): ?>
                <div class="item-row">
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()"><i class="fa-solid fa-trash"></i></button>
                    <label>Pregunta (Inglés)</label>
                    <input type="text" name="preguntas_b[]" value="<?php echo htmlspecialchars($item['pregunta_en']); ?>" required>
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                        <div><input type="text" name="opcion_a[]" value="<?php echo htmlspecialchars($item['opcion_a']); ?>" placeholder="Opción A" required></div>
                        <div><input type="text" name="opcion_b[]" value="<?php echo htmlspecialchars($item['opcion_b']); ?>" placeholder="Opción B" required></div>
                        <div><input type="text" name="opcion_c[]" value="<?php echo htmlspecialchars($item['opcion_c']); ?>" placeholder="Opción C" required></div>
                        <div><input type="text" name="opcion_d[]" value="<?php echo htmlspecialchars($item['opcion_d']); ?>" placeholder="Opción D" required></div>
                    </div>
                    <label>Respuesta Correcta:</label>
                    <select name="correcta[]">
                        <option value="A" <?php if($item['respuesta_correcta']=='A') echo 'selected'; ?>>Opción A</option>
                        <option value="B" <?php if($item['respuesta_correcta']=='B') echo 'selected'; ?>>Opción B</option>
                        <option value="C" <?php if($item['respuesta_correcta']=='C') echo 'selected'; ?>>Opción C</option>
                        <option value="D" <?php if($item['respuesta_correcta']=='D') echo 'selected'; ?>>Opción D</option>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-add" onclick="addMultipleQuestion()"><i class="fa-solid fa-plus"></i> Agregar Pregunta</button>
            <hr><button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </form>
    </div>

    <div id="tab-C" class="tab-content <?php echo ($tab_activa == 'C') ? 'active' : ''; ?>">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="seccion_guardada" value="C">
            <p style="color:#64748b;">Escribe el texto y encierra entre corchetes la palabra a ocultar. Ej: <code>El paciente tiene [fiebre].</code></p>
            <textarea name="texto_con_huecos" rows="10" style="font-family:monospace; font-size:1.1rem;"><?php echo htmlspecialchars($texto_visual_c); ?></textarea>
            <label>Distractores (Opcional, separados por coma)</label>
            <input type="text" name="distractores" value="<?php echo htmlspecialchars($distractores_str); ?>" placeholder="Ej: tos, dolor">
            <button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </form>
    </div>

    <div id="tab-D" class="tab-content <?php echo ($tab_activa == 'D') ? 'active' : ''; ?>">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="seccion_guardada" value="D">
            <div id="container-D">
                <?php foreach($data_d as $item): ?>
                <div class="item-row" style="display:flex; gap:10px; align-items:center;">
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()" style="position:static;"><i class="fa-solid fa-trash"></i></button>
                    <input type="text" name="ingles[]" value="<?php echo htmlspecialchars($item['termino_ingles']); ?>" required style="margin:0;">
                    <input type="text" name="espanol[]" value="<?php echo htmlspecialchars($item['termino_espanol']); ?>" required style="margin:0;">
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-add" onclick="addVocabPair()"><i class="fa-solid fa-plus"></i> Agregar Término</button>
            <hr><button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </form>
    </div>

    <div id="tab-E" class="tab-content <?php echo ($tab_activa == 'E') ? 'active' : ''; ?>">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="seccion_guardada" value="E">
            <p style="color:#64748b;">Ingresa los pasos en el <strong>orden correcto</strong>.</p>
            <div id="container-E">
                <?php foreach($data_e as $idx => $item): ?>
                <div class="item-row" style="display:flex; gap:10px; align-items:center;">
                    <span style="font-weight:bold; color:var(--umsnh-blue);">#<?php echo $idx+1; ?></span>
                    <input type="text" name="pasos[]" value="<?php echo htmlspecialchars($item['idea_texto']); ?>" style="margin:0;" required>
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()" style="position:static;"><i class="fa-solid fa-trash"></i></button>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-add" onclick="addSequenceStep()"><i class="fa-solid fa-plus"></i> Agregar Paso</button>
            <hr><button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </form>
    </div>
</div>

<script>
    function openTab(tabName) {
        let contents = document.getElementsByClassName("tab-content");
        for (let i = 0; i < contents.length; i++) contents[i].style.display = "none";
        let btns = document.getElementsByClassName("tab-btn");
        for (let i = 0; i < btns.length; i++) btns[i].classList.remove("active");
        document.getElementById("tab-" + tabName).style.display = "block";
        event.currentTarget.classList.add("active");
    }
    
    function addOpenQuestion() {
        const div = document.createElement('div');
        div.className = 'item-row';
        div.innerHTML = `<button type="button" class="btn-remove" onclick="this.parentElement.remove()"><i class="fa-solid fa-trash"></i></button><label>Pregunta</label><input type="text" name="preguntas_a[]" required><label>Guía de Respuesta</label><textarea name="guias_a[]" rows="2"></textarea>`;
        document.getElementById('container-A').appendChild(div);
    }

    function addMultipleQuestion() {
        const div = document.createElement('div');
        div.className = 'item-row';
        div.innerHTML = `<button type="button" class="btn-remove" onclick="this.parentElement.remove()"><i class="fa-solid fa-trash"></i></button><label>Pregunta</label><input type="text" name="preguntas_b[]" required><div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;"><div><input type="text" name="opcion_a[]" placeholder="Opción A" required></div><div><input type="text" name="opcion_b[]" placeholder="Opción B" required></div><div><input type="text" name="opcion_c[]" placeholder="Opción C" required></div><div><input type="text" name="opcion_d[]" placeholder="Opción D" required></div></div><label>Correcta:</label><select name="correcta[]"><option value="A">Opción A</option><option value="B">Opción B</option><option value="C">Opción C</option><option value="D">Opción D</option></select>`;
        document.getElementById('container-B').appendChild(div);
    }

    function addVocabPair() {
        const div = document.createElement('div');
        div.className = 'item-row';
        div.style.cssText = 'display:flex; gap:10px; align-items:center;';
        div.innerHTML = `<button type="button" class="btn-remove" onclick="this.parentElement.remove()" style="position:static;"><i class="fa-solid fa-trash"></i></button><input type="text" name="ingles[]" placeholder="Inglés" required style="margin:0;"><input type="text" name="espanol[]" placeholder="Español" required style="margin:0;">`;
        document.getElementById('container-D').appendChild(div);
    }

    function addSequenceStep() {
        const div = document.createElement('div');
        div.className = 'item-row';
        div.style.cssText = 'display:flex; gap:10px; align-items:center;';
        div.innerHTML = `<span style="font-weight:bold; color:var(--umsnh-blue);">#</span><input type="text" name="pasos[]" placeholder="Paso..." style="margin:0;" required><button type="button" class="btn-remove" onclick="this.parentElement.remove()" style="position:static;"><i class="fa-solid fa-trash"></i></button>`;
        document.getElementById('container-E').appendChild(div);
    }
</script>
</body>
</html>
<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

if ($_SESSION['tipo'] !== 'admin' && $_SESSION['tipo'] !== 'profesor') {
    header("Location: ../index.php");
    exit;
}

$lectura_id = $_GET['id'] ?? null;
if (!$lectura_id) { die("ID de lectura no especificado."); }

// Obtener info de la lectura
$stmt = $pdo->prepare("SELECT titulo FROM lecturas WHERE id = ?");
$stmt->execute([$lectura_id]);
$lectura = $stmt->fetch();

$mensaje = "";

// --- LÓGICA DE PROCESAMIENTO DE FORMULARIOS ---

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Agregar Pregunta Abierta (Sección A)
    if (isset($_POST['add_abierta'])) {
        $stmt = $pdo->prepare("INSERT INTO preguntas_abiertas (lectura_id, orden, pregunta_texto, tipo, guia_respuesta) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$lectura_id, $_POST['orden'], $_POST['pregunta'], $_POST['tipo'], $_POST['guia']]);
        $mensaje = "✅ Pregunta abierta agregada.";
    }

    // 2. Agregar Pregunta Múltiple (Sección B)
    if (isset($_POST['add_multiple'])) {
        $stmt = $pdo->prepare("INSERT INTO preguntas_multiple (lectura_id, orden, pregunta_en, opcion_a, opcion_b, opcion_c, opcion_d, respuesta_correcta, explicacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$lectura_id, $_POST['orden'], $_POST['pregunta_en'], $_POST['a'], $_POST['b'], $_POST['c'], $_POST['d'], $_POST['correcta'], $_POST['explicacion']]);
        $mensaje = "✅ Pregunta de opción múltiple agregada.";
    }

    // 3. Agregar Vocabulario
    if (isset($_POST['add_vocabulario'])) {
        $stmt = $pdo->prepare("INSERT INTO vocabulario (lectura_id, termino_ingles, termino_espanol, definicion, categoria, orden) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$lectura_id, $_POST['ingles'], $_POST['espanol'], $_POST['definicion'], $_POST['categoria'], $_POST['orden']]);
        $mensaje = "✅ Término agregado al vocabulario.";
    }
    // 4. Agregar Ejercicio de Completar (Sección C)
if (isset($_POST['add_completar'])) {
    // Convertimos la lista de palabras y soluciones (separadas por comas) en arrays JSON
    $banco_array = array_map('trim', explode(',', $_POST['banco_palabras']));
    $solucion_array = array_map('trim', explode(',', $_POST['solucion']));
    
    $banco_json = json_encode($banco_array, JSON_UNESCAPED_UNICODE);
    $solucion_json = json_encode($solucion_array, JSON_UNESCAPED_UNICODE);

    $stmt = $pdo->prepare("INSERT INTO ejercicio_completar (lectura_id, instrucciones, texto_con_huecos, banco_palabras, solucion) 
                           VALUES (?, ?, ?, ?, ?) 
                           ON DUPLICATE KEY UPDATE instrucciones=VALUES(instrucciones), texto_con_huecos=VALUES(texto_con_huecos), 
                           banco_palabras=VALUES(banco_palabras), solucion=VALUES(solucion)");
    $stmt->execute([$lectura_id, $_POST['instrucciones'], $_POST['texto_con_huecos'], $banco_json, $solucion_json]);
    $mensaje = "✅ Ejercicio de completar actualizado.";
}

// 5. Agregar Ejercicio de Secuencia (Actividad 4)
if (isset($_POST['add_secuencia'])) {
    $instrucciones = $_POST['instrucciones_seq'];
    $ideas = array_filter(array_map('trim', explode("\n", $_POST['ideas_secuencia']))); // Una idea por línea
    
    // Primero creamos el ejercicio de secuencia
    $stmt = $pdo->prepare("INSERT INTO ejercicio_secuencia (lectura_id, instrucciones, orden_correcto) VALUES (?, ?, '[]')
                           ON DUPLICATE KEY UPDATE instrucciones=VALUES(instrucciones)");
    $stmt->execute([$lectura_id, $instrucciones]);
    $ejercicio_id = $pdo->lastInsertId() ?: $pdo->query("SELECT id FROM ejercicio_secuencia WHERE lectura_id = $lectura_id")->fetchColumn();

    // Limpiamos ideas previas e insertamos las nuevas
    $pdo->prepare("DELETE FROM ideas_secuencia WHERE ejercicio_id = ?")->execute([$ejercicio_id]);
    
    $orden_ids = [];
    foreach ($ideas as $index => $idea_texto) {
        $stmt = $pdo->prepare("INSERT INTO ideas_secuencia (ejercicio_id, idea_texto, orden_idea) VALUES (?, ?, ?)");
        $stmt->execute([$ejercicio_id, $idea_texto, $index + 1]);
        $orden_ids[] = (int)$pdo->lastInsertId();
    }

    // Actualizamos el orden_correcto con los IDs generados
    $pdo->prepare("UPDATE ejercicio_secuencia SET orden_correcto = ? WHERE id = ?")
        ->execute([json_encode($orden_ids), $ejercicio_id]);
    
    $mensaje = "✅ Ejercicio de secuencia configurado con " . count($orden_ids) . " ideas.";
}
}

// Obtener datos existentes para mostrar
$abiertas = $pdo->prepare("SELECT * FROM preguntas_abiertas WHERE lectura_id = ? ORDER BY orden ASC");
$abiertas->execute([$lectura_id]);

$multiples = $pdo->prepare("SELECT * FROM preguntas_multiple WHERE lectura_id = ? ORDER BY orden ASC");
$multiples->execute([$lectura_id]);

$vocabularios = $pdo->prepare("SELECT * FROM vocabulario WHERE lectura_id = ? ORDER BY orden ASC");
$vocabularios->execute([$lectura_id]);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Configurar Actividades - <?php echo $lectura['titulo']; ?></title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; margin: 0; padding: 20px; }
        .container { max-width: 1000px; margin: auto; }
        .header { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .section-card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 30px; border-top: 4px solid #3182ce; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        input, select, textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        .btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-add { background: #3182ce; color: white; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 0.9rem; }
        th, td { border-bottom: 1px solid #eee; padding: 10px; text-align: left; }
        .badge { background: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-size: 0.75rem; }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <a href="lecturas_gestion_profesor.php" style="text-decoration: none; color: #3182ce;">← Volver a Lecturas</a>
        <h1>Actividades: <?php echo $lectura['titulo']; ?></h1>
        <?php if ($mensaje): ?> <p style="color: green; font-weight: bold;"><?php echo $mensaje; ?></p> <?php endif; ?>
    </div>

    <div class="section-card">
        <h3>Sección A: Preguntas Abiertas (Crítica y Metodología)</h3>
        <form method="POST">
            <input type="hidden" name="add_abierta" value="1">
            <div class="form-row">
                <input type="number" name="orden" placeholder="Orden (1-8)" required>
                <select name="tipo">
                    <option value="controversia">Controversia</option>
                    <option value="diseno_metodologico">Diseño Metodológico</option>
                    <option value="hallazgo_principal">Hallazgo Principal</option>
                    <option value="implicacion_clinica">Implicación Clínica</option>
                </select>
            </div>
            <textarea name="pregunta" placeholder="Pregunta en español..." required style="height: 60px; margin-bottom: 10px;"></textarea>
            <textarea name="guia" placeholder="Guía de respuesta para el profesor (opcional)..." style="height: 60px; margin-bottom: 10px;"></textarea>
            <button type="submit" class="btn btn-add">Agregar Pregunta A</button>
        </form>

        <table>
            <thead><tr><th>Ord</th><th>Tipo</th><th>Pregunta</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php foreach($abiertas as $a): ?>
                <tr>
                    <td><?php echo $a['orden']; ?></td>
                    <td><span class="badge"><?php echo $a['tipo']; ?></span></td>
                    <td><?php echo $a['pregunta_texto']; ?></td>
                    <td><a href="#" style="color: red;">×</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="section-card" style="border-top-color: #38a169;">
        <h3>Sección B: Opción Múltiple (Comprensión en Inglés)</h3>
        <form method="POST">
            <input type="hidden" name="add_multiple" value="1">
            <div class="form-row">
                <input type="number" name="orden" placeholder="Orden (1-5)" required>
                <input type="text" name="pregunta_en" placeholder="Pregunta en Inglés" required>
            </div>
            <div class="form-row">
                <input type="text" name="a" placeholder="Opción A" required>
                <input type="text" name="b" placeholder="Opción B" required>
            </div>
            <div class="form-row">
                <input type="text" name="c" placeholder="Opción C" required>
                <input type="text" name="d" placeholder="Opción D" required>
            </div>
            <div class="form-row">
                <select name="correcta">
                    <option value="A">Correcta: A</option>
                    <option value="B">Correcta: B</option>
                    <option value="C">Correcta: C</option>
                    <option value="D">Correcta: D</option>
                </select>
                <input type="text" name="explicacion" placeholder="Explicación del porqué es correcta">
            </div>
            <button type="submit" class="btn btn-add" style="background: #38a169;">Agregar Pregunta B</button>
        </form>
    </div>
<div class="section-card" style="border-top-color: #ed8936;">
        <h3>Sección C: Completar Texto (Fill in the blanks)</h3>
        <form method="POST">
            <input type="hidden" name="add_completar" value="1">
            <div class="form-group">
                <label>Instrucciones</label>
                <input type="text" name="instrucciones" value="Complete los espacios con las palabras del banco" required>
            </div>
            <div class="form-group">
                <label>Texto con huecos (Usa [1], [2], etc.)</label>
                <textarea name="texto_con_huecos" placeholder="El estudio fue [1] y se usó un método [2]..." required></textarea>
            </div>
            <div class="form-row">
                <div>
                    <label>Banco de Palabras (Separadas por comas)</label>
                    <input type="text" name="banco_palabras" placeholder="aleatorizado, controlado, ciego" required>
                </div>
                <div>
                    <label>Soluciones en orden (Separadas por comas)</label>
                    <input type="text" name="solucion" placeholder="controlado, aleatorizado" required>
                </div>
            </div>
            <button type="submit" class="btn btn-add" style="background: #ed8936;">Guardar Ejercicio C</button>
        </form>
    </div>
    <div class="section-card" style="border-top-color: #805ad5;">
        <h3>Actividad 3: Vocabulario Técnico Médico</h3>
        <form method="POST">
            <input type="hidden" name="add_vocabulario" value="1">
            <div class="form-row">
                <input type="number" name="orden" placeholder="Orden" required>
                <select name="categoria">
                    <option value="tecnico_medico">Técnico Médico</option>
                    <option value="metodologico">Metodológico</option>
                    <option value="estadistico">Estadístico</option>
                </select>
            </div>
            <div class="form-row">
                <input type="text" name="ingles" placeholder="Término en Inglés" required>
                <input type="text" name="espanol" placeholder="Traducción al Español" required>
            </div>
            <textarea name="definicion" placeholder="Definición técnica..." style="height: 60px; margin-bottom: 10px;"></textarea>
            <button type="submit" class="btn btn-add" style="background: #805ad5;">Agregar a Glosario</button>
        </form>
    </div>


    <div class="section-card" style="border-top-color: #e53e3e;">
        <h3>Actividad 4: Secuenciación de Ideas</h3>
        <form method="POST">
            <input type="hidden" name="add_secuencia" value="1">
            <div class="form-group">
                <label>Instrucciones</label>
                <input type="text" name="instrucciones_seq" value="Ordene las siguientes ideas según aparecen en el artículo" required>
            </div>
            <div class="form-group">
                <label>Ideas (Una por línea, escríbelas en el ORDEN CORRECTO)</label>
                <textarea name="ideas_secuencia" placeholder="Idea 1: Introducción&#10;Idea 2: Metodología&#10;Idea 3: Resultados" required style="height: 150px;"></textarea>
                <p><small>* El sistema las desordenará automáticamente para el alumno.</small></p>
            </div>
            <button type="submit" class="btn btn-add" style="background: #e53e3e;">Generar Secuencia D</button>
        </form>
    </div>
</div>

</body>
</html>
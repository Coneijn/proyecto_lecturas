<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// Verificación de Rol (Solo Admin)
if ($_SESSION['tipo'] !== 'admin' && $_SESSION['tipo'] !== 'profesor') {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$errores = [];

// 1. Lógica para Registrar Nueva Lectura
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nueva_lectura'])) {
    $titulo = trim($_POST['titulo']);
    $texto_principal = $_POST['texto_principal'];
    $resumen_es = $_POST['resumen_es'];
    $interpretacion_rapida = $_POST['interpretacion_rapida'];
    $nivel = $_POST['nivel_dificultad'];
    $autor = trim($_POST['autor']);
    $fuente = trim($_POST['fuente']);
    $anio = $_POST['anio_publicacion'];
    $palabras_clave = trim($_POST['palabras_clave']);
    $tiempo = (int)$_POST['tiempo_estimado_min'];

    try {
        $sql = "INSERT INTO lecturas (titulo, texto_principal, resumen_es, interpretacion_rapida, 
                nivel_dificultad, autor, fuente, anio_publicacion, palabras_clave, tiempo_estimado_min) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $titulo, $texto_principal, $resumen_es, $interpretacion_rapida, 
            $nivel, $autor, $fuente, $anio, $palabras_clave, $tiempo
        ]);
        
        $mensaje = "✅ Lectura añadida correctamente. Ahora puedes configurar sus actividades.";
    } catch (PDOException $e) {
        $errores[] = "Error al guardar la lectura: " . $e->getMessage();
    }
}

// 2. Obtener todas las lecturas para el listado
$lecturas = $pdo->query("SELECT id, titulo, nivel_dificultad, autor, activo FROM lecturas ORDER BY id DESC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Gestión de Lecturas - Proyecto Lecturas</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; margin: 0; display: flex; background: #f0f2f5; }
        .sidebar { width: 250px; background: #1a202c; color: white; min-height: 100vh; padding: 20px; position: fixed; }
        .content { flex: 1; margin-left: 290px; padding: 40px; }
        .card { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); margin-bottom: 30px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; font-weight: bold; margin-bottom: 5px; color: #4a5568; }
        input[type="text"], input[type="number"], select, textarea { 
            width: 100%; padding: 10px; border: 1px solid #cbd5e0; border-radius: 4px; box-sizing: border-box; 
        }
        textarea { height: 120px; font-family: inherit; }
        .btn { padding: 12px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-success { background: #38a169; color: white; }
        .alert { padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .alert-success { background: #c6f6d5; color: #22543d; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; }
        th, td { text-align: left; padding: 12px; border-bottom: 1px solid #edf2f7; }
        th { background: #edf2f7; color: #4a5568; }
        .badge { padding: 4px 8px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
        .badge-intermedio { background: #feebc8; color: #7b341e; }
        .btn-action { text-decoration: none; font-size: 0.85rem; color: #3182ce; margin-right: 10px; }
        .nav-link { color: white; text-decoration: none; display: block; padding: 10px 0; border-bottom: 1px solid #3e5871; }
        .nav-link:hover { color: #3498db; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>Proyecto Lecturas</h2>
        <p>Docente: <?php echo $_SESSION['nombre']; ?></p>
        <hr>
        <nav>
            <a href="profesor.php" class="nav-link">🏠 Inicio / Alumnos</a>
        <hr>
        <a href="../logout.php" style="color: #e74c3c;" class="nav-link">🚪 Cerrar Sesión</a>
        </nav>
    </div>

    <div class="content">
        <h1>Gestión de Lecturas Académicas</h1>

        <?php if ($mensaje): ?> <div class="alert alert-success"><?php echo $mensaje; ?></div> <?php endif; ?>

        <div class="card">
            <h3>📖 Registrar Nueva Lectura</h3>
            <form method="POST">
                <input type="hidden" name="nueva_lectura" value="1">
                
                <div class="form-group">
                    <label>Título del Artículo</label>
                    <input type="text" name="titulo" required placeholder="Ej. Efectividad de la TCC en Ansiedad">
                </div>

                <div class="grid" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px;">
                    <div class="form-group">
                        <label>Autor(es)</label>
                        <input type="text" name="autor" placeholder="Ej. Dr. Smith et al.">
                    </div>
                    <div class="form-group">
                        <label>Año</label>
                        <input type="number" name="anio_publicacion" value="<?php echo date('Y'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Dificultad</label>
                        <select name="nivel_dificultad">
                            <option value="basico">Básico</option>
                            <option value="intermedio" selected>Intermedio</option>
                            <option value="avanzado">Avanzado</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Texto Principal (Contenido del Artículo)</label>
                    <textarea name="texto_principal" required placeholder="Pega aquí el texto completo..."></textarea>
                </div>

                <div class="form-group">
                    <label>Resumen (Español)</label>
                    <textarea name="resumen_es" required placeholder="Breve resumen para el catálogo..."></textarea>
                </div>

                <div class="form-group">
                    <label>Interpretación Rápida (Key Takeaways)</label>
                    <textarea name="interpretacion_rapida" placeholder="¿Qué es lo más importante que debe saber el alumno?"></textarea>
                </div>

                <div class="grid" style="display: grid; grid-template-columns: 2fr 1fr; gap: 15px;">
                    <div class="form-group">
                        <label>Palabras Clave (Separadas por coma)</label>
                        <input type="text" name="palabras_clave" placeholder="Ej. TCC, Medicina, Ansiedad">
                    </div>
                    <div class="form-group">
                        <label>Tiempo Est. (Min)</label>
                        <input type="number" name="tiempo_estimado_min" value="15">
                    </div>
                </div>

                <button type="submit" class="btn btn-success">Guardar y Publicar Lectura</button>
            </form>
        </div>

        <div class="card">
            <h3>📚 Lecturas Disponibles</h3>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Título</th>
                        <th>Nivel</th>
                        <th>Autor</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lecturas as $l): ?>
                    <tr>
                        <td><?php echo $l['id']; ?></td>
                        <td><strong><?php echo $l['titulo']; ?></strong></td>
                        <td><span class="badge badge-<?php echo $l['nivel_dificultad']; ?>"><?php echo ucfirst($l['nivel_dificultad']); ?></span></td>
                        <td><?php echo $l['autor']; ?></td>
                        <td>
                            <a href="configurar_actividades_profesor.php?id=<?php echo $l['id']; ?>" class="btn-action">⚙️ Actividades</a>
                            <a href="#" class="btn-action" style="color: #e53e3e;">🗑️</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
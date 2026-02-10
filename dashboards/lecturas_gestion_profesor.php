<?php
require_once '../includes/auth_check.php';
require_once '../config/db.php';

// 1. VERIFICACIÓN DE ROL
// Permitimos acceso a profesores y admins (por supervisión)
if (!in_array($_SESSION['tipo'], ['profesor', 'admin'])) {
    header("Location: ../index.php");
    exit;
}

$mensaje = "";
$tipo_mensaje = ""; // 'success', 'error', 'warning'
$errores = [];

// --- LÓGICA DE PROCESAMIENTO (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // A. Verificación Anti-CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("❌ Error de seguridad (CSRF). Por favor recarga la página.");
    }

    // B. NUEVA LECTURA
    if (isset($_POST['nueva_lectura'])) {
        // Sanitización básica de entrada
        $titulo = trim($_POST['titulo']);
        $texto = $_POST['texto_principal']; // Se permite HTML/Saltos
        $resumen = trim($_POST['resumen_es']);
        $interpretacion = trim($_POST['interpretacion_rapida']);
        $nivel = $_POST['nivel_dificultad'];
        $autor = trim($_POST['autor']);
        $fuente = trim($_POST['fuente']);
        $anio = (int)$_POST['anio_publicacion'];
        $tags = trim($_POST['palabras_clave']);
        $tiempo = (int)$_POST['tiempo_estimado_min'];

        if (empty($titulo) || empty($texto)) {
            $errores[] = "El título y el texto principal son obligatorios.";
        } else {
            try {
                $sql = "INSERT INTO lecturas (titulo, texto_principal, resumen_es, interpretacion_rapida, 
                        nivel_dificultad, autor, fuente, anio_publicacion, palabras_clave, tiempo_estimado_min, activo) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$titulo, $texto, $resumen, $interpretacion, $nivel, $autor, $fuente, $anio, $tags, $tiempo]);
                
                $id_nueva = $pdo->lastInsertId();
                $mensaje = "✅ Lectura guardada exitosamente. <a href='configurar_actividades.php?id=$id_nueva' style='color:#155724; font-weight:bold; text-decoration:underline;'>Configurar Preguntas Ahora →</a>";
                $tipo_mensaje = "success";
            } catch (PDOException $e) {
                $errores[] = "Error al guardar: " . $e->getMessage();
            }
        }
    }

    // C. ELIMINAR LECTURA (Desactivación lógica)
    if (isset($_POST['eliminar_id'])) {
        $id_del = $_POST['eliminar_id'];
        $stmt = $pdo->prepare("UPDATE lecturas SET activo = 0 WHERE id = ?");
        $stmt->execute([$id_del]);
        $mensaje = "🗑️ Lectura eliminada de la biblioteca.";
        $tipo_mensaje = "warning";
    }
}

// --- CONSULTA: LISTADO DE LECTURAS ACTIVAS ---
$lecturas = $pdo->query("SELECT * FROM lecturas WHERE activo = 1 ORDER BY id DESC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Lecturas - Panel Docente</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --umsnh-blue: #10316b;
            --accent: #00b4d8;
            --bg-gray: #f4f6f8;
            --white: #ffffff;
            --text-dark: #1e293b;
            --success: #16a34a;
            --warning: #f59e0b;
            --danger: #dc2626;
        }

        body { font-family: 'Segoe UI', system-ui, sans-serif; margin: 0; background: var(--bg-gray); color: var(--text-dark); }

        /* --- LAYOUT --- */
        .page-wrapper { display: flex; min-height: 100vh; }

        /* --- SIDEBAR --- */
        .sidebar { 
            width: 260px; background: #1a202c; color: white; 
            padding: 20px; flex-shrink: 0; display: none;
        }
        
        .nav-link { 
            color: #cbd5e0; text-decoration: none; display: block; padding: 12px 15px; 
            border-radius: 8px; margin-bottom: 5px; transition: 0.2s; 
        }
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { background: var(--umsnh-blue); color: white; border-left: 4px solid var(--accent); }
        .nav-link i { margin-right: 10px; width: 20px; text-align: center; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 20px; width: 100%; box-sizing: border-box; }

        /* --- HEADER MÓVIL --- */
        .mobile-header {
            background: var(--umsnh-blue); color: white; padding: 15px; 
            display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 50;
        }

        /* Responsive Desktop */
        @media (min-width: 900px) {
            .sidebar { display: block; position: fixed; height: 100vh; }
            .mobile-header { display: none; }
            .main-content { margin-left: 260px; padding: 40px; }
        }

        /* --- UI ELEMENTS --- */
        .card { 
            background: var(--white); padding: 25px; border-radius: 12px; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; 
        }
        
        h2, h3 { margin-top: 0; color: var(--umsnh-blue); display: flex; align-items: center; gap: 10px; }

        label { display: block; font-weight: 700; font-size: 0.85rem; color: #475569; margin-bottom: 5px; }
        input, select, textarea { 
            width: 100%; padding: 10px; border: 1px solid #cbd5e1; 
            border-radius: 6px; box-sizing: border-box; margin-bottom: 15px; font-family: inherit;
        }
        input:focus, textarea:focus { outline: none; border-color: var(--umsnh-blue); }

        .form-grid { display: grid; grid-template-columns: 1fr; gap: 15px; }
        @media(min-width: 768px) { .form-grid { grid-template-columns: 1fr 1fr; } }

        .btn { padding: 12px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; color: white; display: inline-block; text-decoration: none; font-size: 0.9rem; transition: 0.2s; }
        .btn:hover { opacity: 0.9; }
        .btn-primary { background: var(--umsnh-blue); } 
        .btn-success { background: var(--success); }
        .btn-icon { padding: 6px 10px; font-size: 0.8rem; }

        /* Alerts */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid; }
        .alert-success { background: #dcfce7; color: #166534; border-color: #16a34a; }
        .alert-warning { background: #fef3c7; color: #92400e; border-color: #f59e0b; }
        .alert-error { background: #fee2e2; color: #991b1b; border-color: #ef4444; }

        /* Table */
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 700px; font-size: 0.9rem; }
        th { text-align: left; padding: 12px; background: #f8fafc; color: #64748b; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; text-transform: uppercase; }
        .badge-basico { background: #dbeafe; color: #1e40af; }
        .badge-intermedio { background: #fef3c7; color: #92400e; }
        .badge-avanzado { background: #fee2e2; color: #991b1b; }

        /* Logos en Header de Contenido */
        .institutional-header {
            display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; align-items: center;
            border-bottom: 2px solid #e2e8f0; padding-bottom: 15px;
        }
        .logo-small { height: 40px; width: auto; object-fit: contain; }
    </style>
</head>
<body>

<div class="mobile-header">
    <strong>SLCFM | Docente</strong>
    <a href="../logout.php" style="color: white;"><i class="fa-solid fa-power-off"></i></a>
</div>

<div class="page-wrapper">
    
    <div class="sidebar">
        <h3 style="color:white; margin-bottom:5px;">Panel Docente</h3>
        <p style="font-size:0.8rem; opacity:0.7; margin-bottom:30px;">
            <?php echo htmlspecialchars($_SESSION['nombre']); ?>
        </p>
        
        <nav>
            <a href="profesor.php" class="nav-link"><i class="fa-solid fa-users"></i> Gestión Alumnos</a>
            <a href="lecturas_gestion_profesor.php" class="nav-link active"><i class="fa-solid fa-book-medical"></i> Mis Lecturas</a>
            <div style="margin-top: 40px; border-top: 1px solid #2d3748; padding-top: 20px;">
                <a href="../logout.php" class="nav-link" style="color: #fc8181;">
                    <i class="fa-solid fa-right-from-bracket"></i> Cerrar Sesión
                </a>
            </div>
        </nav>
    </div>

    <div class="main-content">
        
        <div class="institutional-header">
            <img src="../assets/img/logo_umsnh.svg" class="logo-small" alt="UMSNH">
            <img src="../assets/img/logo_idiomas.png" class="logo-small" alt="Idiomas">
            <h2 style="margin: 0 0 0 auto; font-size: 1.2rem; color: #475569;">Gestión de Biblioteca</h2>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-error">
                <?php foreach ($errores as $err) echo "<div>• $err</div>"; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h3><i class="fa-solid fa-file-circle-plus"></i> Crear Nueva Lectura</h3>
            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="nueva_lectura" value="1">

                <div class="form-grid">
                    <div>
                        <label>Título del Artículo</label>
                        <input type="text" name="titulo" required placeholder="Ej. Avances en Pediatría">
                    </div>
                    <div>
                        <label>Autor(es)</label>
                        <input type="text" name="autor" placeholder="Dr. Juan Pérez et al.">
                    </div>
                </div>

                <div class="form-grid">
                    <div>
                        <label>Fuente / Revista</label>
                        <input type="text" name="fuente" placeholder="Ej. Journal of Medical Systems">
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <div style="flex:1">
                            <label>Año</label>
                            <input type="number" name="anio_publicacion" value="<?php echo date('Y'); ?>">
                        </div>
                        <div style="flex:1">
                            <label>Nivel</label>
                            <select name="nivel_dificultad">
                                <option value="basico">Básico</option>
                                <option value="intermedio" selected>Intermedio</option>
                                <option value="avanzado">Avanzado</option>
                            </select>
                        </div>
                    </div>
                </div>

                <label>Texto Principal (Se respetan párrafos)</label>
                <textarea name="texto_principal" style="height: 200px;" required placeholder="Pegar el contenido completo del artículo aquí..."></textarea>

                <div class="form-grid">
                    <div>
                        <label>Resumen (Español) - Para tarjeta del catálogo</label>
                        <textarea name="resumen_es" style="height: 80px;" required></textarea>
                    </div>
                    <div>
                        <label>Interpretación Rápida (Opcional - Uso Interno)</label>
                        <textarea name="interpretacion_rapida" style="height: 80px;" placeholder="Notas clave..."></textarea>
                    </div>
                </div>

                <div class="form-grid">
                    <div>
                        <label>Palabras Clave (Separadas por coma)</label>
                        <input type="text" name="palabras_clave" placeholder="Ej. COVID-19, Pediatría">
                    </div>
                    <div>
                        <label>Tiempo Est. (Min)</label>
                        <input type="number" name="tiempo_estimado_min" value="15">
                    </div>
                </div>

                <div style="text-align: right; margin-top:10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-save"></i> Guardar y Configurar Actividades
                    </button>
                </div>
            </form>
        </div>

        <div class="card">
            <h3><i class="fa-solid fa-book-open-reader"></i> Lecturas Disponibles</h3>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Título</th>
                            <th>Nivel</th>
                            <th>Autor / Año</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($lecturas as $l): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($l['titulo']); ?></strong><br>
                                <small style="color: #64748b;"><?php echo htmlspecialchars($l['fuente']); ?></small>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $l['nivel_dificultad']; ?>">
                                    <?php echo ucfirst($l['nivel_dificultad']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($l['autor']); ?> (<?php echo $l['anio_publicacion']; ?>)</td>
                            <td style="text-align:center;">
                                <div style="display: flex; gap: 5px; justify-content:center;">
                                    <a href="configurar_actividades.php?id=<?php echo $l['id']; ?>" class="btn btn-primary btn-icon" title="Editar Actividades">
                                        <i class="fa-solid fa-gear"></i> Configurar
                                    </a>
                                    
                                    <form method="POST" onsubmit="return confirm('¿Seguro que deseas eliminar esta lectura? Se perderán los progresos asociados.');" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        <input type="hidden" name="eliminar_id" value="<?php echo $l['id']; ?>">
                                        <button type="submit" class="btn btn-icon" style="background:#fee2e2; color:#dc2626;" title="Eliminar">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($lecturas)): ?>
                            <tr><td colspan="4" style="text-align: center; padding: 30px; color:#64748b;">No hay lecturas registradas. ¡Crea la primera arriba!</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

</body>
</html>
<?php
session_start();
require_once 'config/db.php';

// 1. Generar token CSRF si no existe
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Si ya tiene sesión activa, redirigir según su rol
if (isset($_SESSION['user_id'])) {
    redirectByRole($_SESSION['tipo']);
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 2. VERIFICACIÓN CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Error de seguridad: Token inválido. Por favor recarga la página.");
    }

    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (!empty($email) && !empty($password)) {
        // Buscar al usuario
        $stmt = $pdo->prepare("SELECT id, nombre, apellido, password, tipo, activo FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['activo'] == 0) {
                $error = "Tu cuenta está desactivada. Contacta al administrador.";
            } else {
                // Iniciar Sesión
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['nombre']    = $user['nombre'];
                $_SESSION['apellido']  = $user['apellido'];
                $_SESSION['tipo']      = $user['tipo'];
                $_SESSION['last_activity'] = time();

                // Actualizar último acceso
                $update = $pdo->prepare("UPDATE usuarios SET ultimo_acceso = CURRENT_TIMESTAMP WHERE id = ?");
                $update->execute([$user['id']]);

                redirectByRole($user['tipo']);
            }
        } else {
            $error = "Credenciales incorrectas.";
        }
    } else {
        $error = "Por favor, llena todos los campos.";
    }
}

function redirectByRole($role) {
    switch ($role) {
        case 'admin': header("Location: dashboards/admin.php"); break;
        case 'profesor': header("Location: dashboards/profesor.php"); break;
        default: header("Location: dashboards/alumno.php"); break; // Cambiado a alumno.php que es el dashboard real
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso - SLCFM</title>
    <style>
        :root {
            --umsnh-blue: #10316b; /* Azul oscuro institucional */
            --accent: #00b4d8;     /* Azul claro para detalles */
            --bg-light: #f4f6f8;
            --text-dark: #1e293b;
        }

        body { 
            font-family: 'Segoe UI', system-ui, sans-serif; 
            background-color: var(--bg-light);
            margin: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* --- BARRA INSTITUCIONAL --- */
        .institutional-bar {
            background: white;
            padding: 15px 5%;
            display: flex;
            justify-content: center; /* Centrados en móvil */
            align-items: center;
            flex-wrap: wrap;
            gap: 25px;
            border-bottom: 4px solid var(--umsnh-blue);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .logo {
            height: 50px;
            width: auto;
            object-fit: contain;
            transition: transform 0.3s;
        }
        
        .logo:hover { transform: scale(1.05); }

        /* --- CONTENEDOR PRINCIPAL --- */
        .main-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-card { 
            background: white; 
            width: 100%;
            max-width: 400px;
            padding: 40px; 
            border-radius: 16px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.08); 
            text-align: center;
        }

        h2 {
            color: var(--umsnh-blue);
            margin-top: 0;
            font-size: 1.8rem;
            margin-bottom: 10px;
        }
        
        .subtitle {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 30px;
            display: block;
        }

        .error-msg { 
            background-color: #fee2e2; 
            color: #991b1b; 
            padding: 12px; 
            border-radius: 8px; 
            font-size: 0.9rem;
            margin-bottom: 20px; 
            border-left: 4px solid #ef4444;
            text-align: left;
        }

        /* --- FORMULARIO --- */
        .input-group {
            margin-bottom: 20px;
            text-align: left;
        }
        
        label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }

        input { 
            width: 100%; 
            padding: 14px; 
            border: 1px solid #cbd5e1; 
            border-radius: 8px; 
            font-size: 1rem;
            box-sizing: border-box;
            transition: all 0.3s;
            background: #f8fafc;
        }

        input:focus {
            outline: none;
            border-color: var(--umsnh-blue);
            background: white;
            box-shadow: 0 0 0 3px rgba(16, 49, 107, 0.1);
        }

        button { 
            width: 100%; 
            padding: 14px; 
            background: var(--umsnh-blue); 
            color: white; 
            border: none; 
            border-radius: 8px; 
            font-size: 1rem; 
            font-weight: bold; 
            cursor: pointer; 
            margin-top: 10px;
            transition: background 0.3s;
        }

        button:hover { background: #0a214a; }

        .footer-text {
            margin-top: 25px;
            font-size: 0.8rem;
            color: #94a3b8;
        }

        @media (min-width: 768px) {
            .institutional-bar { justify-content: space-between; padding: 15px 10%; }
            .logos-group { display: flex; gap: 20px; }
        }
    </style>
</head>
<body>

    <div class="institutional-bar">
        <div class="logos-group">
            <img src="assets/img/logo_umsnh.svg" alt="UMSNH" class="logo" title="Universidad Michoacana">
        </div>
        
        <div class="logos-group">
            <img src="assets/img/logo_idiomas.png" alt="Idiomas" class="logo" title="Coordinación de Idiomas">
            <img src="assets/img/logo_fismat.png" alt="Fismat" class="logo" title="Facultad de Ciencias Físico Matemáticas">
        </div>
    </div>

    <div class="main-container">
        <div class="login-card">
            <h2>Bienvenido</h2>
            <span class="subtitle">Software de Lecturas Científicas | UMSNH</span>
            
            <?php if($error): ?>
                <div class="error-msg"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="input-group">
                    <label>Correo Institucional</label>
                    <input type="email" name="email" placeholder="ejemplo@umich.mx" required>
                </div>
                
                <div class="input-group">
                    <label>Contraseña</label>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>
                
                <button type="submit">Iniciar Sesión</button>
            </form>

            <div class="footer-text">
                © 2026 UMSNH - Desarrollo Tecnológico Físico Matemático
            </div>
        </div>
    </div>

</body>
</html>
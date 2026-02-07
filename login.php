<?php
session_start();
require_once 'config/db.php';

// Si ya tiene sesión activa, redirigir según su rol
if (isset($_SESSION['user_id'])) {
    redirectByRole($_SESSION['tipo']);
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (!empty($email) && !empty($password)) {
        // Buscar al usuario por email
        $stmt = $pdo->prepare("SELECT id, nombre, apellido, password, tipo, activo FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Verificar si existe y si la contraseña es correcta
        if ($user && password_verify($password, $user['password'])) {
            
            if ($user['activo'] == 0) {
                $error = "Tu cuenta está desactivada. Contacta al administrador.";
            } else {
                // Credenciales correctas: Iniciar Sesión
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['nombre']    = $user['nombre'];
                $_SESSION['apellido']  = $user['apellido'];
                $_SESSION['tipo']      = $user['tipo'];
                $_SESSION['last_activity'] = time();

                // Actualizar último acceso en la DB
                $update = $pdo->prepare("UPDATE usuarios SET ultimo_acceso = CURRENT_TIMESTAMP WHERE id = ?");
                $update->execute([$user['id']]);

                redirectByRole($user['tipo']);
            }
        } else {
            $error = "Correo electrónico o contraseña incorrectos.";
        }
    } else {
        $error = "Por favor, llena todos los campos.";
    }
}

function redirectByRole($role) {
    switch ($role) {
        case 'admin':
            header("Location: dashboards/admin.php");
            break;
        case 'profesor':
            header("Location: dashboards/profesor.php");
            break;
        default:
            header("Location: catalogo.php");
            break;
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Proyecto Lecturas</title>
    <style>
        /* Estilos Base (Mobile First) */
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            margin: 0;
            background: #f0f2f5; 
            padding: 20px; /* Evita que la tarjeta toque los bordes en celulares muy pequeños */
            box-sizing: border-box;
        }

        .login-card { 
            background: white; 
            padding: 2rem; 
            border-radius: 12px; 
            box-shadow: 0 8px 24px rgba(0,0,0,0.1); 
            width: 100%; /* Ocupa el ancho disponible */
            max-width: 400px; /* Pero no crece más de esto en pantallas grandes */
            text-align: center;
        }

        h2 {
            margin-top: 0;
            color: #333;
            font-size: 1.5rem;
        }

        .error { 
            background-color: #ffeef0;
            color: #d73a49; 
            font-size: 0.9rem; 
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 1.5rem; 
            border: 1px solid #ffcfd4;
        }

        input { 
            width: 100%; 
            padding: 12px; 
            margin: 8px 0; 
            border: 1px solid #ccd0d5; 
            border-radius: 6px; 
            box-sizing: border-box; 
            font-size: 1rem; /* Previene el zoom automático en iOS al enfocar */
            transition: border-color 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
        }

        button { 
            width: 100%; 
            padding: 12px; 
            margin-top: 10px;
            background: #007bff; 
            color: white; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            font-size: 1rem;
            font-weight: bold;
            transition: background 0.3s ease;
        }

        button:hover { 
            background: #0056b3; 
        }

        /* Ajustes para Desktop */
        @media (min-width: 768px) {
            .login-card {
                padding: 2.5rem;
            }
            
            h2 {
                font-size: 1.75rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>Iniciar Sesión</h2>
        
        <?php if($error): ?>
            <div class="error"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="email" name="email" placeholder="Correo institucional" required>
            <input type="password" name="password" placeholder="Contraseña" required>
            <button type="submit">Entrar</button>
        </form>
    </div>
</body>
</html>
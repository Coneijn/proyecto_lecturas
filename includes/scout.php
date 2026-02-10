<?php
// Patrones de "Ataque" (o Curiosidad Técnica)
$patterns = [
    'XSS' => '/(<script|javascript:|on\w+=")/i', // Busca scripts
    'SQLi' => '/(UNION SELECT|OR 1=1|DROP TABLE|-- )/i', // Inyecciones SQL clásicas
    'System' => '/(etc\/passwd|cmd\.exe|bin\/sh)/i' // Intentos de acceso a sistema
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST as $key => $value) {
        if (is_array($value)) $value = json_encode($value); // Manejar arrays

        foreach ($patterns as $type => $regex) {
            if (preg_match($regex, $value)) {
                
                // 1. ¡AJÁ! TE ATRAPÉ. REGISTRAR EL EVENTO
                // Usamos una conexión aislada o la global si está disponible
                global $pdo; 
                if ($pdo) {
                    $stmt = $pdo->prepare("INSERT INTO security_logs (user_id, tipo_ataque, payload, url_origen) VALUES (?, ?, ?, ?)");
                    $stmt->execute([
                        $_SESSION['user_id'] ?? 0, 
                        $type, 
                        substr($value, 0, 500), // Guardamos una muestra
                        $_SERVER['REQUEST_URI']
                    ]);
                }

                // 2. LA RESPUESTA "GAMIFICADA" (Frontend Reaction)
                // Detenemos la ejecución y mostramos el mensaje de "Reclutamiento"
                ?>
                <!DOCTYPE html>
                <html lang="es">
                <head>
                    <meta charset="UTF-8">
                    <title>Protocolo de Seguridad Activado</title>
                    <style>
                        body { background-color: #0f172a; color: #00d2ff; font-family: 'Courier New', monospace; display: flex; height: 100vh; justify-content: center; align-items: center; margin: 0; }
                        .terminal { border: 1px solid #00d2ff; padding: 40px; max-width: 600px; box-shadow: 0 0 20px rgba(0, 210, 255, 0.2); background: rgba(15, 23, 42, 0.9); }
                        h1 { color: #f43f5e; text-transform: uppercase; margin-top: 0; }
                        .blink { animation: blinker 1s linear infinite; }
                        @keyframes blinker { 50% { opacity: 0; } }
                        .btn { margin-top: 20px; display: inline-block; padding: 10px 20px; border: 1px solid #00d2ff; color: #00d2ff; text-decoration: none; transition: 0.3s; }
                        .btn:hover { background: #00d2ff; color: #0f172a; }
                    </style>
                </head>
                <body>
                    <div class="terminal">
                        <h1>⚠ Anomalía de Sintaxis Detectada</h1>
                        <p>> Análisis Heurístico: <span style="color: #f43f5e;">PATRÓN DE INYECCIÓN <?php echo $type; ?></span></p>
                        <p>> Origen: <?php echo $_SESSION['nombre'] ?? 'Usuario'; ?></p>
                        <hr style="border-color: #1e293b;">
                        <p>No te preocupes, no serás sancionado.</p>
                        <p>Hemos notado que tienes curiosidad por cómo funciona este sistema. Esa curiosidad es valiosa.</p>
                        <p>> <strong>Notificación enviada al Profesor:</strong> "Estudiante con potencial en Ciberseguridad/Informática Médica detectado".</p>
                        <p class="blink">_Esperando instrucciones del docente...</p>
                        
                        <br>
                        <a href="<?php echo $_SERVER['HTTP_REFERER'] ?? 'index.php'; ?>" class="btn">Volver y usar input estándar</a>
                    </div>
                </body>
                </html>
                <?php
                exit; // Detenemos el script aquí. El ataque no pasa.
            }
        }
    }
}
?>
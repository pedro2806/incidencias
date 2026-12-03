<?php
/**
 * auth.php — validación central de sesión para incidencias.
 *
 * Incluir como PRIMERA línea en vistas y endpoints, antes de cualquier
 * salida (HTML, echo o header), por ejemplo:
 *   <?php require_once __DIR__ . '/auth.php'; ?>
 *
 * Aún NO conectado en ninguna vista ni endpoint en esta rama: este PR solo
 * crea el archivo. Conectarlo es un paso aparte, vista por vista.
 *
 * Reglas:
 *  1. Si $_SESSION['noEmpleado'] ya existe y es numérico, se acepta.
 *  2. Si no, se intenta restaurar desde $_COOKIE['noEmpleado'] solo si es
 *     solo dígitos, validando contra BD con prepared statement. Los datos
 *     de sesión se toman de la fila de BD, nunca del POST ni de la cookie.
 *  3. Si no hay sesión ni cookie válida, se niega y se hace exit SIEMPRE:
 *     - AJAX/JSON -> 401 con JSON {success:false, message:'Sesión no válida.',
 *       redirect:'../loginMaster/inicio'} para que el JS redirija ahí.
 *     - Vista normal -> header('Location: ../loginMaster/inicio') + fallback
 *       JS + exit (mismo destino que trace: ../loginMaster/inicio).
 *
 * No emite salida en el camino feliz (return del include). No toca menu.php.
 */

// 1. Sesión, antes de cualquier salida.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 1. Sesión ya activa y con noEmpleado numérico: pasa.
$noEmpleadoSesion = isset($_SESSION['noEmpleado']) ? (string) $_SESSION['noEmpleado'] : '';
if ($noEmpleadoSesion !== '' && ctype_digit($noEmpleadoSesion)) {
    return;
}

// 2. Restaurar desde la cookie noEmpleado, solo si es solo dígitos.
$noEmpleadoCookie = isset($_COOKIE['noEmpleado']) ? (string) $_COOKIE['noEmpleado'] : '';
if ($noEmpleadoCookie !== '' && ctype_digit($noEmpleadoCookie)) {
    require_once __DIR__ . '/conn.php';
    $stmt = $conn->prepare("SELECT id_usuario, nombre, noEmpleado, rol, correo FROM usuarios WHERE noEmpleado = ? AND estatus = 1 LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $noEmpleadoCookie);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($resultado && $resultado->num_rows === 1) {
            $usuario = $resultado->fetch_assoc();
            $_SESSION['nombredelusuario'] = $usuario['nombre'];
            $_SESSION['noEmpleado'] = $usuario['noEmpleado'];
            $_SESSION['rol'] = $usuario['rol'];
            $_SESSION['correo'] = $usuario['correo'];
            $_SESSION['id_usuario'] = $usuario['id_usuario'];
            $stmt->close();
            return;
        }
        $stmt->close();
    }
}

// 3. Sin sesión ni cookie válida: negar y salir siempre.
$esAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if ($esAjax) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Sesión no válida.', 'redirect' => '../loginMaster/inicio']);
    exit;
}

header('Location: ../loginMaster/inicio');
echo '<script>window.location.assign("../loginMaster/inicio")</script>';
exit;

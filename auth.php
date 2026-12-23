<?php
// =====================================================================
// Manejo de sesion y control de acceso por roles
// =====================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

// Exige que haya un usuario con sesion iniciada
function requerir_login() {
    if (empty($_SESSION['uid'])) {
        header('Location: login.php');
        exit;
    }
    $stmt = db()->prepare('SELECT u.nombre,u.rol,u.departamento_id,d.nombre AS depto_nombre,u.activo
        FROM usuarios u LEFT JOIN departamentos d ON d.id=u.departamento_id
        WHERE u.id=? LIMIT 1');
    $stmt->execute([(int)$_SESSION['uid']]);
    $usuario = $stmt->fetch();
    if (!$usuario || !(int)$usuario['activo']) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['rol'] = $usuario['rol'];
    $_SESSION['depto'] = $usuario['departamento_id'];
    $_SESSION['depto_nombre'] = $usuario['depto_nombre'];
}

// Exige rol administrador
function requerir_admin() {
    requerir_login();
    if (($_SESSION['rol'] ?? '') !== 'admin') {
        http_response_code(403);
        die('Acceso denegado: solo el administrador puede entrar aqui.');
    }
}

function asegurar_esquema_usuarios() {
    $columnas = db()->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    $columnaUsuario = db()->query("SHOW COLUMNS FROM usuarios LIKE 'usuario'")->fetch();
    if ($columnaUsuario && preg_match('/^varchar\((\d+)\)/i', $columnaUsuario['Type'], $limiteUsuario) && (int)$limiteUsuario[1] < 254) {
        db()->exec('ALTER TABLE usuarios MODIFY usuario VARCHAR(254) NOT NULL');
    }
    if (!in_array('permisos', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN permisos JSON NULL AFTER activo');
        $columnas[] = 'permisos';
    }
    if (!in_array('email', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN email VARCHAR(254) NULL UNIQUE AFTER usuario');
    }
    if (!in_array('invitation_token_hash', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN invitation_token_hash CHAR(64) NULL AFTER permisos');
    }
    if (!in_array('invitation_expires_at', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN invitation_expires_at DATETIME NULL AFTER invitation_token_hash');
    }
    if (!in_array('password_reset_token_hash', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN password_reset_token_hash CHAR(64) NULL AFTER invitation_expires_at');
    }
    if (!in_array('password_reset_expires_at', $columnas, true)) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN password_reset_expires_at DATETIME NULL AFTER password_reset_token_hash');
    }
}

function asegurar_esquema_foto_perfil() {
    $columna = db()->query("SHOW COLUMNS FROM usuarios LIKE 'foto_perfil'")->fetch();
    if (!$columna) {
        db()->exec('ALTER TABLE usuarios ADD COLUMN foto_perfil VARCHAR(80) NULL AFTER activo');
    }
}

function usuario_actual() {
    return [
        'id'     => $_SESSION['uid']   ?? null,
        'nombre' => $_SESSION['nombre']?? '',
        'rol'    => $_SESSION['rol']   ?? '',
        'depto'  => $_SESSION['depto'] ?? null,
        'depto_nombre' => $_SESSION['depto_nombre'] ?? '',
    ];
}

function asegurar_inicio_mensajes_conversacion() {
    $columna = db()->query("SHOW COLUMNS FROM conversaciones LIKE 'inicio_mensaje_id'")->fetch();
    if (!$columna) {
        db()->exec('ALTER TABLE conversaciones ADD COLUMN inicio_mensaje_id INT NULL AFTER agente_id');
    }
}

function asegurar_jid_conversacion() {
    $columna = db()->query("SHOW COLUMNS FROM conversaciones LIKE 'wa_jid'")->fetch();
    if (!$columna) {
        db()->exec('ALTER TABLE conversaciones ADD COLUMN wa_jid VARCHAR(100) NULL AFTER wa_numero');
        $columna = db()->query("SHOW COLUMNS FROM conversaciones LIKE 'wa_jid'")->fetch();
    }
    $columnaNumero = db()->query("SHOW COLUMNS FROM conversaciones LIKE 'wa_numero'")->fetch();
    if ($columnaNumero && preg_match('/^varchar\((\d+)\)/i', $columnaNumero['Type'], $limiteNumero) && (int)$limiteNumero[1] < 128) {
        db()->exec('ALTER TABLE conversaciones MODIFY wa_numero VARCHAR(128) NOT NULL');
    }
    if ($columna && preg_match('/^varchar\((\d+)\)/i', $columna['Type'], $limiteJid) && (int)$limiteJid[1] < 128) {
        db()->exec('ALTER TABLE conversaciones MODIFY wa_jid VARCHAR(128) NULL');
    }
}

function asegurar_esquema_atencion() {
    asegurar_jid_conversacion();
    asegurar_inicio_mensajes_conversacion();
    $columnasMensajes = db()->query('SHOW COLUMNS FROM mensajes')->fetchAll(PDO::FETCH_COLUMN);
    $columnasNuevas = [
        'media_path' => 'ALTER TABLE mensajes ADD COLUMN media_path VARCHAR(255) NULL AFTER cuerpo',
        'media_mime' => 'ALTER TABLE mensajes ADD COLUMN media_mime VARCHAR(100) NULL AFTER media_path',
        'media_name' => 'ALTER TABLE mensajes ADD COLUMN media_name VARCHAR(255) NULL AFTER media_mime',
        'wa_attempts' => 'ALTER TABLE mensajes ADD COLUMN wa_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER wa_message_id',
        'wa_error' => 'ALTER TABLE mensajes ADD COLUMN wa_error VARCHAR(1000) NULL AFTER wa_attempts',
        'eliminado_todos_en' => 'ALTER TABLE mensajes ADD COLUMN eliminado_todos_en DATETIME NULL AFTER wa_message_id',
        'wa_delete_status' => "ALTER TABLE mensajes ADD COLUMN wa_delete_status ENUM('no_aplica','pendiente','eliminado','fallido','cancelado') NOT NULL DEFAULT 'no_aplica' AFTER eliminado_todos_en",
        'solicita_calificacion' => 'ALTER TABLE mensajes ADD COLUMN solicita_calificacion TINYINT(1) NOT NULL DEFAULT 0 AFTER wa_delete_status',
    ];
    foreach ($columnasNuevas as $columna => $alter) {
        if (!in_array($columna, $columnasMensajes, true)) {
            db()->exec($alter);
        }
    }
    $columnaWaId = db()->query("SHOW COLUMNS FROM mensajes LIKE 'wa_message_id'")->fetch();
    if ($columnaWaId && preg_match('/^varchar\((\d+)\)/i', $columnaWaId['Type'], $limiteWaId) && (int)$limiteWaId[1] < 255) {
        db()->exec('ALTER TABLE mensajes MODIFY wa_message_id VARCHAR(255) NULL');
    }
    $columnaEstadoMensaje = db()->query("SHOW COLUMNS FROM mensajes LIKE 'estado'")->fetch();
    if ($columnaEstadoMensaje && strpos($columnaEstadoMensaje['Type'], "'fallido'") === false) {
        db()->exec('ALTER TABLE mensajes MODIFY estado ENUM("recibido","pendiente","enviado","fallido") NOT NULL DEFAULT "recibido"');
    }

    db()->exec('CREATE TABLE IF NOT EXISTS calificaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        conversacion_id INT NOT NULL,
        mensaje_solicitud_id INT NOT NULL UNIQUE,
        mensaje_respuesta_id INT NULL,
        estrellas TINYINT UNSIGNED NOT NULL,
        departamento_id INT NULL,
        usuario_id INT NULL,
        creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT chk_calificacion_estrellas CHECK (estrellas BETWEEN 1 AND 5),
        CONSTRAINT fk_calificacion_conversacion FOREIGN KEY (conversacion_id) REFERENCES conversaciones(id) ON DELETE CASCADE,
        CONSTRAINT fk_calificacion_solicitud FOREIGN KEY (mensaje_solicitud_id) REFERENCES mensajes(id) ON DELETE CASCADE,
        CONSTRAINT fk_calificacion_respuesta FOREIGN KEY (mensaje_respuesta_id) REFERENCES mensajes(id) ON DELETE SET NULL,
        CONSTRAINT fk_calificacion_depto FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE SET NULL,
        CONSTRAINT fk_calificacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $columnasCalificaciones = db()->query('SHOW COLUMNS FROM calificaciones')->fetchAll(PDO::FETCH_COLUMN);
    $migrar = false;
    foreach ([
        'departamento_id' => 'ALTER TABLE calificaciones ADD COLUMN departamento_id INT NULL AFTER estrellas',
        'usuario_id' => 'ALTER TABLE calificaciones ADD COLUMN usuario_id INT NULL AFTER departamento_id',
    ] as $columna => $alter) {
        if (!in_array($columna, $columnasCalificaciones, true)) {
            db()->exec($alter);
            $migrar = true;
        }
    }
    if ($migrar) {
        $constraints = db()->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='calificaciones' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('fk_calificacion_depto', $constraints, true)) {
            db()->exec('ALTER TABLE calificaciones ADD CONSTRAINT fk_calificacion_depto FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE SET NULL');
        }
        if (!in_array('fk_calificacion_usuario', $constraints, true)) {
            db()->exec('ALTER TABLE calificaciones ADD CONSTRAINT fk_calificacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL');
        }
        db()->exec('UPDATE calificaciones cal
            INNER JOIN conversaciones c ON c.id=cal.conversacion_id
            LEFT JOIN mensajes solicitud ON solicitud.id=cal.mensaje_solicitud_id
            SET cal.departamento_id=c.departamento_id, cal.usuario_id=solicitud.usuario_id
            WHERE cal.departamento_id IS NULL OR cal.usuario_id IS NULL');
    }
}

function es_admin() {
    return ($_SESSION['rol'] ?? '') === 'admin';
}

function puede_editar_textos() {
    return in_array($_SESSION['rol'] ?? '', ['admin', 'soporte'], true);
}

function puede_ver_conversacion(array $conversacion) {
    if (es_admin()) {
        return true;
    }
    $uid = (int)($_SESSION['uid'] ?? 0);
    $depto = (int)($_SESSION['depto'] ?? 0);
    if ($depto <= 0) {
        return false;
    }
    $departamentoActual = (int)($conversacion['departamento_id'] ?? 0);
    if ($departamentoActual !== $depto) {
        if (!tiene_permiso('ver_todas_conversaciones_departamento')
            && !tiene_permiso('ver_conversaciones_propias')) {
            return false;
        }
        $stmt = db()->prepare('SELECT 1 FROM calificaciones
            WHERE conversacion_id=? AND departamento_id=?
                AND (usuario_id=? OR ?=1)
            LIMIT 1');
        $stmt->execute([
            (int)$conversacion['id'],
            $depto,
            $uid,
            tiene_permiso('ver_todas_conversaciones_departamento') ? 1 : 0,
        ]);
        if (!$stmt->fetchColumn()) {
            return false;
        }
    }
    if ($conversacion['estado'] === 'resuelto'
        && !tiene_permiso('ver_historial_conversaciones')
        && !empty($conversacion['actualizado_en'])
        && $conversacion['actualizado_en'] < date('Y-m-01')) {
        return false;
    }
    if ($departamentoActual !== $depto || tiene_permiso('ver_todas_conversaciones_departamento')) {
        return true;
    }
    return tiene_permiso('ver_conversaciones_propias')
        && (empty($conversacion['agente_id']) || (int)$conversacion['agente_id'] === $uid);
}

function filtrar_mensajes_departamento(array $mensajes, int $conversacionId, int $departamentoId) {
    $stmt = db()->prepare('SELECT nombre,opcion_menu FROM departamentos WHERE id=? LIMIT 1');
    $stmt->execute([$departamentoId]);
    $departamento = $stmt->fetch();
    $stmt = db()->prepare('SELECT mensaje_solicitud_id FROM calificaciones
        WHERE conversacion_id=? AND departamento_id=? ORDER BY mensaje_solicitud_id');
    $stmt->execute([$conversacionId, $departamentoId]);
    $solicitudes = array_map('intval', array_column($stmt->fetchAll(), 'mensaje_solicitud_id'));
    if (!$departamento || !$solicitudes) {
        return [];
    }

    $indices = [];
    foreach ($mensajes as $indice => $mensaje) {
        $indices[(int)$mensaje['id']] = $indice;
    }
    $visibles = [];
    foreach ($solicitudes as $idSolicitud) {
        if (!isset($indices[$idSolicitud])) {
            continue;
        }
        $indiceSolicitud = $indices[$idSolicitud];
        $indiceInicio = null;
        for ($i = $indiceSolicitud - 1; $i >= 0; $i--) {
            if ($mensajes[$i]['direccion'] !== 'in'
                || trim((string)$mensajes[$i]['cuerpo']) !== (string)$departamento['opcion_menu']) {
                continue;
            }
            $confirmacion = $mensajes[$i + 1] ?? null;
            if ($confirmacion && $confirmacion['direccion'] === 'out'
                && stripos((string)$confirmacion['cuerpo'], (string)$departamento['nombre']) !== false
                && stripos((string)$confirmacion['cuerpo'], 'comunic') !== false) {
                $indiceInicio = $i;
                break;
            }
        }
        if ($indiceInicio === null) {
            continue;
        }

        $indiceRespuesta = null;
        for ($i = $indiceSolicitud + 1, $cantidad = count($mensajes); $i < $cantidad; $i++) {
            if ($mensajes[$i]['direccion'] === 'in'
                && preg_match('/^[1-5]$/', trim((string)$mensajes[$i]['cuerpo']))) {
                $indiceRespuesta = $i;
                break;
            }
        }
        $indiceFin = $indiceRespuesta ?? $indiceSolicitud;
        if ($indiceRespuesta !== null) {
            for ($i = $indiceRespuesta + 1, $cantidad = count($mensajes); $i < $cantidad; $i++) {
                if ($mensajes[$i]['direccion'] === 'in') {
                    break;
                }
                $indiceFin = $i;
            }
        }
        for ($i = $indiceInicio; $i <= $indiceFin; $i++) {
            $visibles[(int)$mensajes[$i]['id']] = true;
        }
    }

    return array_values(array_filter($mensajes, static function ($mensaje) use ($visibles) {
        return isset($visibles[(int)$mensaje['id']]);
    }));
}

function permisos_usuario($uid = null) {
    $uid = $uid ?? ($_SESSION['uid'] ?? null);
    if (!$uid) {
        return [];
    }

    $row = db()->prepare('SELECT permisos, rol FROM usuarios WHERE id = ? LIMIT 1');
    $row->execute([$uid]);
    $data = $row->fetch();
    if (!$data) {
        return [];
    }

    if ($data['permisos'] === null || $data['permisos'] === '') {
        return permisos_compatibles([
            'ver_todos_los_tickets_del_departamento' => true,
            'ver_tickets_historicos' => true,
            'responder_cualquier_ticket' => true,
            'cambiar_estado_de_tickets' => true,
            'ver_metricas' => $data['rol'] === 'admin',
        ]);
    }

    $permisos = json_decode((string)$data['permisos'], true);
    return permisos_compatibles($permisos);
}

function permisos_compatibles($permisos) {
    if (!is_array($permisos)) {
        return [];
    }
    $equivalencias = [
        'ver_tickets_propios' => 'ver_conversaciones_propias',
        'ver_todos_los_tickets_del_departamento' => 'ver_todas_conversaciones_departamento',
        'ver_tickets_historicos' => 'ver_historial_conversaciones',
        'responder_tickets_propios' => 'responder_conversaciones_propias',
        'responder_cualquier_ticket' => 'responder_cualquier_conversacion',
        'cambiar_estado_de_tickets' => 'cambiar_estado_conversaciones',
    ];
    foreach ($equivalencias as $anterior => $actual) {
        if (!empty($permisos[$anterior]) && empty($permisos[$actual])) {
            $permisos[$actual] = true;
        }
    }
    return $permisos;
}

function tiene_permiso($clave, $uid = null) {
    if (es_admin()) {
        return true;
    }
    $permisos = permisos_usuario($uid);
    return !empty($permisos[$clave]);
}

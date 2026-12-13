<?php
/*
 * inc/db.php
 * Capa delgada sobre mysqli en modo procedural.
 *   db_conectar()                 → mysqli
 *   db_query_prep($sql, $types, $args, $fetch='all'|'row'|'none'|'id') → resultado
 *   db_fetch_all($mysqli, $sql)   → array (sin binds)
 *
 * Toda consulta con parámetros usa SIEMPRE prepared statements.
 */

require_once __DIR__ . '/../config.php';

function db_conectar() {
    static $mysqli = null;
    if ($mysqli instanceof mysqli) {
        return $mysqli;
    }
    // Reporte estricto para no silenciar errores
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if (!$mysqli) {
        http_response_code(500);
        die('Error de conexión BD: ' . htmlspecialchars(mysqli_connect_error(), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_set_charset($mysqli, DB_CHARSET);
    return $mysqli;
}

/**
 * Ejecuta un statement preparado y devuelve lo pedido.
 * @param string $sql    SQL con placeholders "?"
 * @param string $types  cadena de tipos (s,i,d,b)
 * @param array  $args   valores en orden
 * @param string $fetch  'all' | 'row' | 'none' | 'id'
 * @return mixed
 */
function db_query_prep($sql, $types = '', $args = array(), $fetch = 'all') {
    $mysqli = db_conectar();
    $stmt = mysqli_prepare($mysqli, $sql);
    if (!$stmt) {
        error_log('SQL prepare error: ' . mysqli_error($mysqli) . ' | SQL: ' . $sql);
        return $fetch === 'all' ? array() : null;
    }
    if ($types !== '' && !empty($args)) {
        mysqli_stmt_bind_param($stmt, $types, ...$args);
    }
    if (!mysqli_stmt_execute($stmt)) {
        error_log('SQL execute error: ' . mysqli_stmt_error($stmt) . ' | SQL: ' . $sql);
        mysqli_stmt_close($stmt);
        return $fetch === 'all' ? array() : null;
    }

    if ($fetch === 'id') {
        $id = mysqli_insert_id($mysqli);
        mysqli_stmt_close($stmt);
        return $id;
    }
    if ($fetch === 'none') {
        $aff = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        return $aff;
    }

    $res = mysqli_stmt_get_result($stmt);
    if (!$res) {
        // INSERT/UPDATE sin datos
        mysqli_stmt_close($stmt);
        return $fetch === 'all' ? array() : null;
    }
    if ($fetch === 'row') {
        $row = mysqli_fetch_assoc($res);
        mysqli_free_result($res);
        mysqli_stmt_close($stmt);
        return $row;
    }
    $rows = array();
    while (($row = mysqli_fetch_assoc($res)) !== null) {
        $rows[] = $row;
    }
    mysqli_free_result($res);
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Lee todas las filas de una consulta sin parámetros (SELECT fijos de admin).
 */
function db_fetch_all($sql) {
    $mysqli = db_conectar();
    $res = mysqli_query($mysqli, $sql);
    if (!$res) {
        error_log('SQL error: ' . mysqli_error($mysqli));
        return array();
    }
    $rows = array();
    while (($row = mysqli_fetch_assoc($res)) !== null) {
        $rows[] = $row;
    }
    mysqli_free_result($res);
    return $rows;
}

/**
 * Sanitiza salida HTML.
 */
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Genera y valida CSRF tokens (usado en formularios admin).
 */
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_check($t) {
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/**
 * Rate limit por IP+endpoint usando la BD (tabla rate_limit en schema.sql).
 */
function rate_limit_check($endpoint) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
    $ventana = (int)(time() / RATE_LIMIT_WINDOW);
    $sql = "INSERT INTO rate_limit (ip, endpoint, ventana, hits)
            VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE hits = hits + 1";
    db_query_prep($sql, 'ssi', array($ip, $endpoint, $ventana), 'none');
    $row = db_query_prep(
        "SELECT hits FROM rate_limit WHERE ip=? AND endpoint=? AND ventana=?",
        'ssi', array($ip, $endpoint, $ventana), 'row'
    );
    $hits = $row ? (int)$row['hits'] : 0;
    return $hits <= RATE_LIMIT_MAX;
}

/**
 * Responde JSON y termina.
 */
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

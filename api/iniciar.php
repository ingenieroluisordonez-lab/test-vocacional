<?php
/*
 * api/iniciar.php
 * POST JSON {nombre, edad, pais, nivel_edu, situacion} → {token, sesion_id}
 * También acepta {token} para reanudar.
 */

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/cat.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('error' => 'metodo'), 405);
}
if (!rate_limit_check('iniciar')) {
    json_out(array('error' => 'rate_limit'), 429);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST;

// -------- Reanudar sesión --------
if (!empty($data['token'])) {
    $token = preg_replace('/[^a-f0-9]/i', '', (string)$data['token']);
    $sesion = db_query_prep(
        "SELECT id, estado, fase, nombre FROM sesiones WHERE token=?",
        's', array($token), 'row'
    );
    if (!$sesion) json_out(array('error'=>'token_invalido'), 404);
    if ($sesion['estado'] === 'finalizada') {
        json_out(array('token'=>$token, 'sesion_id'=>(int)$sesion['id'], 'estado'=>'finalizada'));
    }
    if ($sesion['estado'] === 'pausada') {
        db_query_prep(
            "UPDATE sesiones SET estado='activa' WHERE id=?",
            'i', array((int)$sesion['id']), 'none'
        );
    }
    json_out(array(
        'token' => $token,
        'sesion_id' => (int)$sesion['id'],
        'fase' => (int)$sesion['fase'],
        'nombre' => $sesion['nombre'],
        'estado' => 'activa'
    ));
}

// -------- Nueva sesión --------
$nombre    = trim((string)($data['nombre']    ?? ''));
$edad      = (int)   ($data['edad']      ?? 0);
$pais      = trim((string)($data['pais']      ?? ''));
$nivel_edu = trim((string)($data['nivel_edu'] ?? ''));
$situacion = trim((string)($data['situacion'] ?? 'otro'));

if ($nombre === '' || mb_strlen($nombre) > 120) {
    json_out(array('error'=>'nombre_invalido'), 400);
}
if ($edad < 10 || $edad > 90) {
    json_out(array('error'=>'edad_invalida'), 400);
}
$situaciones_ok = array('estudiante','trabajador','cambio_carrera','otro');
if (!in_array($situacion, $situaciones_ok, true)) $situacion = 'otro';

$token = bin2hex(random_bytes(24));
$ip    = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;

$id = db_query_prep(
    "INSERT INTO sesiones (token, nombre, edad, pais, nivel_edu, situacion, fase, inicio, estado, ip_origen)
     VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), 'activa', ?)",
    'ssissss',
    array($token, $nombre, $edad, $pais, $nivel_edu, $situacion, $ip),
    'id'
);
if (!$id) json_out(array('error'=>'insert_fallo'), 500);

json_out(array('token'=>$token, 'sesion_id'=>(int)$id, 'fase'=>1, 'estado'=>'activa'));

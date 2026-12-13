<?php
/*
 * api/resultado.php
 * GET ?token=...
 * Devuelve JSON con puntajes, top carreras y narrativa.
 */

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/match.php';
require_once __DIR__ . '/../inc/reporte.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

if (!rate_limit_check('resultado')) json_out(array('error'=>'rate_limit'), 429);

$token = preg_replace('/[^a-f0-9]/i', '', (string)($_GET['token'] ?? ''));
if ($token === '') json_out(array('error'=>'token'), 400);

$ses = db_query_prep(
    "SELECT id, estado, nombre FROM sesiones WHERE token=?",
    's', array($token), 'row'
);
if (!$ses) json_out(array('error'=>'token_invalido'), 404);
$sid = (int)$ses['id'];
if ($ses['estado'] !== 'finalizada') {
    json_out(array('error'=>'incompleto', 'estado'=>$ses['estado']));
}

$puntajes = rep_puntajes_sesion($sid);
$top      = match_top_carreras($sid, 10);
$narrativa = rep_generar_narrativa($sid);

json_out(array(
    'nombre'    => $ses['nombre'],
    'puntajes'  => $puntajes,
    'carreras'  => $top,
    'narrativa' => $narrativa
));

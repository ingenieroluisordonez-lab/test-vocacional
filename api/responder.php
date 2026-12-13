<?php
/*
 * api/responder.php
 * POST JSON {token, item_id?, valor?, tiempo_ms?, accion?='pausar'}
 *
 * Si se envía item_id + valor: registra la respuesta y devuelve el siguiente ítem.
 * Si no se envía respuesta: devuelve el ítem siguiente (útil para arrancar la fase 1).
 * accion='pausar' pone la sesión en estado 'pausada' y devuelve estado.
 */

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/cat.php';
require_once __DIR__ . '/../inc/match.php';
require_once __DIR__ . '/../inc/reporte.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(array('error'=>'metodo'), 405);
if (!rate_limit_check('responder')) json_out(array('error'=>'rate_limit'), 429);

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) json_out(array('error'=>'json'), 400);

$token = preg_replace('/[^a-f0-9]/i', '', (string)($data['token'] ?? ''));
if ($token === '') json_out(array('error'=>'token'), 400);

$ses = db_query_prep(
    "SELECT id, estado FROM sesiones WHERE token=?",
    's', array($token), 'row'
);
if (!$ses) json_out(array('error'=>'token_invalido'), 404);
$sid = (int)$ses['id'];

if ($ses['estado'] === 'finalizada') {
    json_out(array('fin'=>true));
}

// -------- Pausar --------
if (isset($data['accion']) && $data['accion'] === 'pausar') {
    db_query_prep(
        "UPDATE sesiones SET estado='pausada' WHERE id=?",
        'i', array($sid), 'none'
    );
    json_out(array('ok'=>true, 'estado'=>'pausada'));
}

// Asegurar sesión activa
if ($ses['estado'] !== 'activa') {
    db_query_prep("UPDATE sesiones SET estado='activa' WHERE id=?", 'i', array($sid), 'none');
}

// -------- Registrar respuesta si corresponde --------
$termina = false;
if (isset($data['item_id'], $data['valor'])) {
    $iid = (int)$data['item_id'];
    $val = (int)$data['valor'];
    $tms = (int)($data['tiempo_ms'] ?? 0);

    // Validar que el ítem pertenezca al banco
    $it = db_query_prep(
        "SELECT id FROM items WHERE id=? AND activo=1",
        'i', array($iid), 'row'
    );
    if (!$it) json_out(array('error'=>'item_invalido'), 400);

    // Evitar doble respuesta del mismo ítem en la sesión
    $exis = db_query_prep(
        "SELECT id FROM respuestas WHERE sesion_id=? AND item_id=?",
        'ii', array($sid, $iid), 'row'
    );
    if (!$exis) {
        $termina = cat_registrar_respuesta($sid, $iid, $val, $tms);
    }
}

// -------- Siguiente ítem (o finalización) --------
$next = cat_siguiente_item($sid);
if (!empty($next['fin']) || $termina) {
    // Finalizar sesión si no lo estaba y disparar cálculo/narrativa
    db_query_prep(
        "UPDATE sesiones SET estado='finalizada', fase=6, fin=COALESCE(fin,NOW()) WHERE id=? AND estado<>'finalizada'",
        'i', array($sid), 'none'
    );
    match_top_carreras($sid, 10);
    rep_generar_narrativa($sid);
    rep_pdf($sid);
    json_out(array('fin'=>true, 'token'=>$token));
}

// Contadores de progreso
$orden = db_query_prep(
    "SELECT COUNT(*) AS c FROM respuestas WHERE sesion_id=?",
    'i', array($sid), 'row'
);
$progreso = $orden ? (int)$orden['c'] : 0;

$it = $next['item'];
json_out(array(
    'fin'      => false,
    'fase'     => (int)$next['fase'],
    'rama'     => isset($next['rama']) ? $next['rama'] : null,
    'progreso' => $progreso,
    'min_total'=> CAT_ITEMS_MIN_GLOBAL,
    'max_total'=> CAT_ITEMS_MAX_GLOBAL,
    'item'     => array(
        'id'        => (int)$it['id'],
        'texto'     => $it['texto'],
        'dimension' => $it['dimension'],
        'tipo'      => $it['tipo']
    )
));

<?php
/*
 * public/test.php
 * Interfaz adaptativa: muestra un ítem, recibe la respuesta Likert 1..5,
 * y pide el siguiente a /api/responder.php hasta que la sesión termina.
 */
require_once __DIR__ . '/../inc/db.php';
$token = preg_replace('/[^a-f0-9]/i','', (string)($_GET['token'] ?? ''));
if ($token === '') { header('Location: index.php'); exit; }
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Test en progreso</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f6f8fc}
  .cardq{max-width:720px;margin:2rem auto;border:none;box-shadow:0 10px 30px rgba(0,0,0,.08)}
  .likert .btn{min-width:60px}
  .label-small{font-size:.8rem;color:#6b7280}
  .progress{height:10px}
  .token-box{font-family:monospace;font-size:.8rem;background:#f1f5f9;padding:.4rem .6rem;border-radius:6px}
</style>
</head>
<body>
<div class="container">
  <div class="card cardq p-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="label-small">Progreso <span id="progreso">0</span> / <span id="minTotal">24</span>+</span>
      <button id="btnPausar" class="btn btn-sm btn-outline-secondary">Pausar</button>
    </div>
    <div class="progress mb-4"><div id="barra" class="progress-bar" role="progressbar" style="width:0%"></div></div>

    <h4 id="pregunta" class="mb-4">Cargando…</h4>
    <div class="label-small text-center mb-2">
      <span>Totalmente en desacuerdo</span> &nbsp;·&nbsp; <span>Totalmente de acuerdo</span>
    </div>
    <div class="likert d-flex justify-content-center gap-2 mb-3">
      <button class="btn btn-outline-primary" data-v="1">1</button>
      <button class="btn btn-outline-primary" data-v="2">2</button>
      <button class="btn btn-outline-primary" data-v="3">3</button>
      <button class="btn btn-outline-primary" data-v="4">4</button>
      <button class="btn btn-outline-primary" data-v="5">5</button>
    </div>
    <div id="dimInfo" class="text-center label-small"></div>

    <div class="mt-4 d-none" id="pausado">
      <div class="alert alert-info mb-2">
        Sesión pausada. Guarda este token para reanudar:
      </div>
      <div class="token-box" id="tokenBox"></div>
    </div>
  </div>
</div>

<script>
const token = <?php echo json_encode($token); ?>;
let itemActual = null;
let tInicio = Date.now();

async function postJSON(url, body){
  const r = await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});
  return await r.json();
}

function pintar(data){
  if (data.fin){
    location.href = 'resultado.php?token=' + encodeURIComponent(token);
    return;
  }
  itemActual = data.item;
  document.getElementById('pregunta').textContent = itemActual.texto;
  document.getElementById('dimInfo').textContent =
    'Fase ' + data.fase + ' · ' + (itemActual.tipo || '') + ' · ' + (itemActual.dimension || '');
  const prog = data.progreso || 0;
  const minT = data.min_total || 24;
  const maxT = data.max_total || 60;
  document.getElementById('progreso').textContent = prog;
  document.getElementById('minTotal').textContent = minT;
  const pct = Math.min(100, Math.round((prog/minT)*100));
  document.getElementById('barra').style.width = pct + '%';
  tInicio = Date.now();
}

async function siguiente(valor){
  const payload = {token};
  if (valor !== null && itemActual){
    payload.item_id = itemActual.id;
    payload.valor   = valor;
    payload.tiempo_ms = Date.now() - tInicio;
  }
  const data = await postJSON('../api/responder.php', payload);
  if (data.error){ alert('Error: '+data.error); return; }
  pintar(data);
}

document.querySelectorAll('.likert .btn').forEach(b=>{
  b.addEventListener('click', ()=> siguiente(parseInt(b.dataset.v,10)));
});
document.addEventListener('keydown', ev=>{
  if (ev.key>='1' && ev.key<='5') siguiente(parseInt(ev.key,10));
});

document.getElementById('btnPausar').addEventListener('click', async ()=>{
  await postJSON('../api/responder.php', {token, accion:'pausar'});
  document.getElementById('pausado').classList.remove('d-none');
  document.getElementById('tokenBox').textContent = token;
});

// Arranque: no envía respuesta, solo pide el primer ítem
siguiente(null);
</script>
</body>
</html>

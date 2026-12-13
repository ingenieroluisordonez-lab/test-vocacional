<?php
/*
 * public/index.php
 * Landing + formulario inicial del test.
 */
require_once __DIR__ . '/../inc/db.php';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Test Vocacional Adaptativo</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f6f8fc}
  .hero{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;padding:3rem 0}
  .card{border:none;box-shadow:0 10px 30px rgba(0,0,0,.06)}
  .aviso{font-size:.85rem;color:#6b7280}
</style>
</head>
<body>
<section class="hero">
  <div class="container text-center">
    <h1 class="fw-bold">Descubre tu perfil vocacional</h1>
    <p class="lead mb-0">Test adaptativo basado en RIASEC, Big Five y valores laborales.</p>
    <p class="mb-0 small opacity-75">Entre 24 y 60 preguntas · 10 a 15 minutos · Pausable</p>
  </div>
</section>

<section class="container my-5">
  <div class="row g-4 justify-content-center">
    <div class="col-md-7">
      <div class="card p-4">
        <h4 class="mb-3">Comenzar</h4>
        <form id="formIniciar">
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label">Nombre</label>
              <input class="form-control" name="nombre" required maxlength="120">
            </div>
            <div class="col-md-4">
              <label class="form-label">Edad</label>
              <input class="form-control" type="number" min="10" max="90" name="edad" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">País</label>
              <input class="form-control" name="pais" maxlength="60">
            </div>
            <div class="col-md-6">
              <label class="form-label">Nivel educativo</label>
              <select class="form-select" name="nivel_edu">
                <option value="secundaria">Secundaria</option>
                <option value="técnico">Técnico</option>
                <option value="profesional" selected>Profesional</option>
                <option value="posgrado">Posgrado</option>
              </select>
            </div>
            <div class="col-md-12">
              <label class="form-label">Situación actual</label>
              <select class="form-select" name="situacion">
                <option value="estudiante">Estudiante</option>
                <option value="trabajador">Trabajador</option>
                <option value="cambio_carrera">En cambio de carrera</option>
                <option value="otro">Otro</option>
              </select>
            </div>
          </div>
          <button class="btn btn-primary mt-4 px-4">Empezar test</button>
        </form>
        <hr class="my-4">
        <div>
          <p class="mb-2">¿Tienes una sesión pausada? Pega tu token:</p>
          <form id="formReanudar" class="d-flex gap-2">
            <input class="form-control" name="token" placeholder="token" pattern="[a-f0-9]{48}" required>
            <button class="btn btn-outline-primary">Reanudar</button>
          </form>
        </div>
        <p class="aviso mt-4 mb-0">
          Resultado orientativo; no reemplaza a un orientador profesional.
          Catálogo de carreras basado en el <em>O*NET Interest Profiler</em>.
        </p>
      </div>
    </div>
  </div>
</section>

<script>
async function postJSON(url, data){
  const r = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify(data)});
  return await r.json();
}
document.getElementById('formIniciar').addEventListener('submit', async (ev)=>{
  ev.preventDefault();
  const fd = new FormData(ev.target);
  const payload = Object.fromEntries(fd.entries());
  payload.edad = parseInt(payload.edad,10);
  const resp = await postJSON('../api/iniciar.php', payload);
  if (resp.error) { alert('Error: '+resp.error); return; }
  location.href = 'test.php?token=' + encodeURIComponent(resp.token);
});
document.getElementById('formReanudar').addEventListener('submit', async (ev)=>{
  ev.preventDefault();
  const fd = new FormData(ev.target);
  const resp = await postJSON('../api/iniciar.php', {token: fd.get('token')});
  if (resp.error) { alert('Token inválido'); return; }
  if (resp.estado === 'finalizada') location.href = 'resultado.php?token=' + encodeURIComponent(resp.token);
  else                              location.href = 'test.php?token='      + encodeURIComponent(resp.token);
});
</script>
</body>
</html>

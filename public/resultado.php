<?php
/*
 * public/resultado.php
 * Muestra perfil, radar, top carreras y narrativa. Si ?print=1, estilo de impresión.
 */
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/match.php';
require_once __DIR__ . '/../inc/reporte.php';

$token = preg_replace('/[^a-f0-9]/i','', (string)($_GET['token'] ?? ''));
if ($token === '') { header('Location: index.php'); exit; }

$ses = db_query_prep(
    "SELECT id, estado, nombre FROM sesiones WHERE token=?",
    's', array($token), 'row'
);
if (!$ses) { http_response_code(404); echo 'Sesión no encontrada'; exit; }
if ($ses['estado'] !== 'finalizada') {
    echo '<p>El test aún no está finalizado. <a href="test.php?token='.h($token).'">Continuar</a></p>';
    exit;
}
$sid = (int)$ses['id'];
$puntajes  = rep_puntajes_sesion($sid);
$top       = match_top_carreras($sid, 10);
$narrativa = rep_generar_narrativa($sid);
rep_pdf($sid);

$print = isset($_GET['print']);
$riasec_labels = array('R'=>'Realista','I'=>'Investigador','A'=>'Artístico','S'=>'Social','E'=>'Emprendedor','C'=>'Convencional');
$bf_labels     = array('O'=>'Apertura','C_BF'=>'Responsabilidad','E_BF'=>'Extraversión','A_BF'=>'Amabilidad','N'=>'Neuroticismo');
$val_labels    = array('logro'=>'Logro','independencia'=>'Independencia','reconocimiento'=>'Reconocimiento','relaciones'=>'Relaciones','apoyo'=>'Apoyo','condiciones'=>'Condiciones');
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Resultado · <?php echo h($ses['nombre']); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
  body{background:#f6f8fc}
  .section{background:#fff;padding:1.5rem;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.05);margin-bottom:1.5rem}
  .bar{height:10px;border-radius:5px;background:#e5e7eb}
  .bar>span{display:block;height:100%;border-radius:5px;background:#2563eb}
  .emergente-badge{background:#f59e0b;color:#fff;font-size:.7rem;padding:.2rem .4rem;border-radius:4px;margin-left:.3rem;vertical-align:middle}
  .tend-alta{color:#059669}.tend-media{color:#6b7280}.tend-baja{color:#dc2626}
  .narrativa{white-space:pre-wrap;line-height:1.55}
  .aviso{font-size:.8rem;color:#6b7280}
  @media print {
    body{background:#fff}
    .no-print{display:none !important}
    .section{box-shadow:none;border:1px solid #e5e7eb;page-break-inside:avoid}
  }
</style>
</head>
<body>
<div class="container my-4">
  <?php if (!$print): ?>
  <div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="index.php" class="btn btn-sm btn-outline-secondary">← Inicio</a>
    <button class="btn btn-sm btn-primary" onclick="window.print()">Descargar PDF</button>
  </div>
  <?php endif; ?>

  <div class="section">
    <h2 class="mb-0">Informe vocacional de <?php echo h($ses['nombre']); ?></h2>
    <p class="aviso mb-0">Generado el <?php echo date('Y-m-d H:i'); ?></p>
  </div>

  <div class="row">
    <div class="col-md-6">
      <div class="section">
        <h5>Perfil RIASEC</h5>
        <canvas id="radarRiasec" height="260"></canvas>
      </div>
    </div>
    <div class="col-md-6">
      <div class="section">
        <h5>Rasgos de personalidad (Big Five)</h5>
        <canvas id="radarBF" height="260"></canvas>
      </div>
    </div>
  </div>

  <div class="section">
    <h5>Valores laborales</h5>
    <?php foreach ($val_labels as $k=>$lbl):
      $v = (float)$puntajes['valores'][$k]; ?>
      <div class="d-flex justify-content-between small"><span><?php echo h($lbl); ?></span><span><?php echo round($v,1); ?></span></div>
      <div class="bar mb-2"><span style="width:<?php echo (float)$v; ?>%"></span></div>
    <?php endforeach; ?>
  </div>

  <div class="section">
    <h5>Top 10 carreras recomendadas</h5>
    <ol>
    <?php foreach ($top as $c): ?>
      <li>
        <strong><?php echo h($c['nombre']); ?></strong>
        <?php if (!empty($c['emergente'])): ?><span class="emergente-badge">Emergente</span><?php endif; ?>
        · <?php echo round($c['afinidad']*100,1); ?>%
        · <span class="tend-<?php echo h($c['tendencia']); ?>">tendencia <?php echo h($c['tendencia']); ?></span>
        · <?php echo h($c['nivel_edu']); ?>
        <br><span class="aviso"><?php echo h($c['descripcion']); ?></span>
      </li>
    <?php endforeach; ?>
    </ol>
    <p class="aviso mb-0">Catálogo basado en el <em>O*NET Interest Profiler</em>.</p>
  </div>

  <div class="section">
    <h5>Descripción del perfil</h5>
    <div class="narrativa"><?php echo h($narrativa); ?></div>
  </div>

  <div class="section aviso">
    Resultado orientativo; no reemplaza a un orientador profesional.
  </div>
</div>

<script>
const riasec = <?php echo json_encode($puntajes['riasec']); ?>;
const bf     = <?php echo json_encode($puntajes['bigfive']); ?>;
new Chart(document.getElementById('radarRiasec'), {
  type:'radar',
  data:{
    labels:['Realista','Investigador','Artístico','Social','Emprendedor','Convencional'],
    datasets:[{label:'Percentil',
      data:[riasec.R,riasec.I,riasec.A,riasec.S,riasec.E,riasec.C],
      backgroundColor:'rgba(37,99,235,.25)', borderColor:'#2563eb'}]
  },
  options:{scales:{r:{min:0,max:100}}}
});
new Chart(document.getElementById('radarBF'), {
  type:'radar',
  data:{
    labels:['Apertura','Responsabilidad','Extraversión','Amabilidad','Neuroticismo'],
    datasets:[{label:'Percentil',
      data:[bf.O,bf.C_BF,bf.E_BF,bf.A_BF,bf.N],
      backgroundColor:'rgba(124,58,237,.25)', borderColor:'#7c3aed'}]
  },
  options:{scales:{r:{min:0,max:100}}}
});
</script>
</body>
</html>

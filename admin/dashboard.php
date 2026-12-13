<?php
/*
 * admin/dashboard.php
 * KPIs: tests completados, tasa de abandono, distribución de perfiles, ítems más usados.
 */
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/includes/layout.php';

$tot    = db_query_prep("SELECT COUNT(*) AS c FROM sesiones", '', array(), 'row');
$fin    = db_query_prep("SELECT COUNT(*) AS c FROM sesiones WHERE estado='finalizada'", '', array(), 'row');
$aband  = db_query_prep("SELECT COUNT(*) AS c FROM sesiones WHERE estado IN ('abandonada','pausada')", '', array(), 'row');

// Ítems más usados
$items_top = db_fetch_all(
    "SELECT dimension, tipo, veces_usado, LEFT(texto, 90) AS t
       FROM items
      WHERE activo=1
      ORDER BY veces_usado DESC
      LIMIT 10"
);

// Distribución de perfiles dominantes RIASEC
$dom = db_fetch_all(
    "SELECT dimension, COUNT(*) AS c
       FROM (
         SELECT sesion_id, dimension,
                ROW_NUMBER() OVER (PARTITION BY sesion_id ORDER BY theta DESC) AS rn
           FROM puntajes
          WHERE dimension IN ('R','I','A','S','E','C')
       ) t
      WHERE rn=1
      GROUP BY dimension"
);
$dom_lbl = array('R','I','A','S','E','C');
$dom_cnt = array_fill(0, 6, 0);
foreach ($dom as $d) {
    $k = array_search($d['dimension'], $dom_lbl, true);
    if ($k !== false) $dom_cnt[$k] = (int)$d['c'];
}
$tot_c = max(1, (int)$tot['c']);
$tasa_fin  = round(100 * (int)$fin['c']  / $tot_c, 1);
$tasa_aban = round(100 * (int)$aband['c'] / $tot_c, 1);

layout_header('Dashboard');
?>
<h3>Dashboard</h3>
<div class="row">
  <div class="col-md-3"><div class="small-box bg-info"><div class="inner"><h3><?php echo (int)$tot['c']; ?></h3><p>Sesiones totales</p></div></div></div>
  <div class="col-md-3"><div class="small-box bg-success"><div class="inner"><h3><?php echo (int)$fin['c']; ?></h3><p>Completadas (<?php echo $tasa_fin; ?>%)</p></div></div></div>
  <div class="col-md-3"><div class="small-box bg-warning"><div class="inner"><h3><?php echo (int)$aband['c']; ?></h3><p>Abandonadas/pausadas (<?php echo $tasa_aban; ?>%)</p></div></div></div>
  <div class="col-md-3"><div class="small-box bg-primary"><div class="inner"><h3>240+</h3><p>Ítems activos</p></div></div></div>
</div>

<div class="row">
  <div class="col-md-6">
    <div class="card"><div class="card-header"><strong>Distribución de perfiles dominantes RIASEC</strong></div>
      <div class="card-body"><canvas id="cdom" height="200"></canvas></div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card"><div class="card-header"><strong>Ítems más usados</strong></div>
      <div class="card-body p-0">
        <table class="table table-sm mb-0"><thead><tr><th>Dim</th><th>Tipo</th><th>Texto</th><th class="text-right">Veces</th></tr></thead>
        <tbody>
        <?php foreach ($items_top as $it): ?>
          <tr><td><?php echo h($it['dimension']); ?></td><td><?php echo h($it['tipo']); ?></td>
              <td><?php echo h($it['t']); ?></td><td class="text-right"><?php echo (int)$it['veces_usado']; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div>
    </div>
  </div>
</div>

<script>
new Chart(document.getElementById('cdom'), {
  type:'bar',
  data:{labels:<?php echo json_encode($dom_lbl); ?>,
        datasets:[{label:'Sesiones', data:<?php echo json_encode($dom_cnt); ?>, backgroundColor:'#3b82f6'}]},
  options:{scales:{y:{beginAtZero:true}}}
});
</script>
<?php layout_footer();

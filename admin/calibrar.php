<?php
/*
 * admin/calibrar.php
 * Recalibración simple de parámetros IRT.
 *
 * Método: para ítems con ≥300 respuestas, calculamos
 *   - correlación ítem-total dentro de su dimensión (como proxy de 'a')
 *     a' = clamp( 2.5 * r_it , 0.5 , 2.5 )
 *   - umbrales b_k basados en los cuantiles acumulados de las categorías
 *     (0.25, 0.50, 0.75 del total acumulado) convertidos a probit.
 *
 * Es una aproximación computable sin dependencias externas (no es MML/EM
 * puro). Se registra en calibracion_log y queda para ser auditado por un
 * psicómetra humano. Los ítems modificados dejan de ser 'provisionales'.
 */

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/irt.php';
require_once __DIR__ . '/includes/layout.php';

$msg = '';
$minN = (int)($_GET['min'] ?? 300);

/** Aproximación de probit (inversa de CDF normal estándar) de Beasley-Springer. */
function probit($p) {
    if ($p <= 0) return -4.0;
    if ($p >= 1) return  4.0;
    $a = array(-3.969683028665376e+01, 2.209460984245205e+02, -2.759285104469687e+02,
               1.383577518672690e+02, -3.066479806614716e+01, 2.506628277459239e+00);
    $b = array(-5.447609879822406e+01, 1.615858368580409e+02, -1.556989798598866e+02,
               6.680131188771972e+01, -1.328068155288572e+01);
    $c = array(-7.784894002430293e-03, -3.223964580411365e-01, -2.400758277161838e+00,
               -2.549732539343734e+00, 4.374664141464968e+00, 2.938163982698783e+00);
    $d = array( 7.784695709041462e-03,  3.224671290700398e-01, 2.445134137142996e+00, 3.754408661907416e+00);
    $plow = 0.02425; $phigh = 1 - $plow;
    if ($p < $plow) {
        $q = sqrt(-2*log($p));
        return ((((($c[0]*$q+$c[1])*$q+$c[2])*$q+$c[3])*$q+$c[4])*$q+$c[5]) / ((((($d[0]*$q+$d[1])*$q+$d[2])*$q+$d[3])*$q)+1);
    } elseif ($p <= $phigh) {
        $q = $p - 0.5; $r = $q*$q;
        return ((((($a[0]*$r+$a[1])*$r+$a[2])*$r+$a[3])*$r+$a[4])*$r+$a[5])*$q /
               ((((($b[0]*$r+$b[1])*$r+$b[2])*$r+$b[3])*$r+$b[4])*$r+1);
    } else {
        $q = sqrt(-2*log(1-$p));
        return -((((($c[0]*$q+$c[1])*$q+$c[2])*$q+$c[3])*$q+$c[4])*$q+$c[5]) / ((((($d[0]*$q+$d[1])*$q+$d[2])*$q+$d[3])*$q)+1);
    }
}

function calibrar_item($item_id) {
    global $msg;
    $it = db_query_prep("SELECT * FROM items WHERE id=?", 'i', array($item_id), 'row');
    if (!$it) return 'Ítem inexistente';
    // Respuestas del ítem
    $rows = db_query_prep(
        "SELECT r.valor AS v, r.sesion_id FROM respuestas r WHERE r.item_id=?",
        'i', array($item_id), 'all'
    );
    $n = count($rows);
    if ($n < 50) return "Muestra insuficiente (n=$n)";

    // Theta por sesión en la misma dimensión (ítem-total)
    $thetas = array();
    foreach ($rows as $r) {
        $t = db_query_prep(
            "SELECT theta FROM puntajes WHERE sesion_id=? AND dimension=?",
            'is', array((int)$r['sesion_id'], $it['dimension']), 'row'
        );
        $thetas[(int)$r['sesion_id']] = $t ? (float)$t['theta'] : 0.0;
    }

    // Correlación Pearson valor↔theta (ajustando por 'invertido')
    $xs = array(); $ys = array();
    foreach ($rows as $r) {
        $v = (int)$r['v'];
        if (!empty($it['invertido'])) $v = 6 - $v;
        $xs[] = $v; $ys[] = $thetas[(int)$r['sesion_id']];
    }
    $nn = count($xs);
    if ($nn < 50) return "Muestra insuficiente tras pareo (n=$nn)";
    $mx = array_sum($xs)/$nn; $my = array_sum($ys)/$nn;
    $sxy=0; $sxx=0; $syy=0;
    for ($k=0;$k<$nn;$k++){ $dx=$xs[$k]-$mx; $dy=$ys[$k]-$my; $sxy+=$dx*$dy; $sxx+=$dx*$dx; $syy+=$dy*$dy; }
    if ($sxx<=0 || $syy<=0) return 'Varianza cero';
    $rcorr = $sxy / sqrt($sxx*$syy);
    $a_nuevo = max(0.5, min(2.5, 2.5 * abs($rcorr)));

    // Umbrales: cuantiles acumulados de categorías
    $cnt = array_fill(1,5,0);
    foreach ($xs as $x) $cnt[$x]++;
    $acum = 0.0;
    $probs = array();
    for ($k=1;$k<=5;$k++){ $acum += $cnt[$k]/$nn; $probs[$k] = $acum; }
    // b_k = probit(P(X<=k)) para k=1..4  (asumiendo theta ~ N(0,1))
    $b1 = probit($probs[1]);
    $b2 = probit($probs[2]);
    $b3 = probit($probs[3]);
    $b4 = probit($probs[4]);
    // asegurar monotonicidad
    $bs = array($b1,$b2,$b3,$b4);
    sort($bs);
    list($b1,$b2,$b3,$b4) = $bs;

    $a_ant = (float)$it['a_param'];
    $b_ant_str = sprintf('%.2f;%.2f;%.2f;%.2f', $it['b1'],$it['b2'],$it['b3'],$it['b4']);
    $b_nue_str = sprintf('%.2f;%.2f;%.2f;%.2f', $b1,$b2,$b3,$b4);

    db_query_prep(
        "UPDATE items SET a_param=?, b1=?, b2=?, b3=?, b4=?, provisional=0 WHERE id=?",
        'dddddi', array($a_nuevo, $b1,$b2,$b3,$b4, $item_id), 'none'
    );
    db_query_prep(
        "INSERT INTO calibracion_log (item_id, a_anterior, a_nuevo, b_anterior, b_nuevo, n_muestras)
         VALUES (?,?,?,?,?,?)",
        'iddssi', array($item_id, $a_ant, $a_nuevo, $b_ant_str, $b_nue_str, $nn), 'id'
    );
    return "Calibrado (n=$nn, r=".number_format($rcorr,3).", a=".number_format($a_nuevo,2).")";
}

if ($_SERVER['REQUEST_METHOD']==='POST' && csrf_check($_POST['csrf'] ?? '')) {
    if (!empty($_POST['item_id'])) {
        $r = calibrar_item((int)$_POST['item_id']);
        $msg = '<div class="alert alert-info">'.h($r).'</div>';
    } elseif (!empty($_POST['todos'])) {
        $cands = db_fetch_all("SELECT id FROM items WHERE activo=1");
        $n_ok = 0;
        foreach ($cands as $c) {
            $rrows = db_query_prep("SELECT COUNT(*) AS c FROM respuestas WHERE item_id=?", 'i', array((int)$c['id']), 'row');
            if ($rrows && (int)$rrows['c'] >= $minN) {
                calibrar_item((int)$c['id']);
                $n_ok++;
            }
        }
        $msg = '<div class="alert alert-success">Recalibrados '.$n_ok.' ítems con n≥'.$minN.'.</div>';
    }
}

$cands = db_fetch_all(
    "SELECT i.id, i.dimension, i.tipo, LEFT(i.texto,80) AS t, i.a_param, i.b1,i.b2,i.b3,i.b4, i.provisional,
            COUNT(r.id) AS n
       FROM items i LEFT JOIN respuestas r ON r.item_id=i.id
      WHERE i.activo=1
      GROUP BY i.id
      ORDER BY n DESC
      LIMIT 100"
);

layout_header('Recalibración');
?>
<h3>Recalibración IRT</h3>
<?php echo $msg; ?>

<form method="post" class="mb-3">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
  <input type="hidden" name="todos" value="1">
  <button class="btn btn-warning" onclick="return confirm('¿Recalibrar todos los ítems con muestras suficientes?')">
    Recalibrar todos con n ≥ <?php echo (int)$minN; ?>
  </button>
  <small class="text-muted ml-2">(cambia el umbral agregando <code>?min=XXX</code> a la URL)</small>
</form>

<div class="card"><div class="card-body p-0"><div class="table-responsive" style="max-height:600px">
<table class="table table-sm"><thead><tr>
  <th>#</th><th>Dim</th><th>Tipo</th><th>Texto</th>
  <th class="text-right">a</th><th class="text-right">b1</th><th class="text-right">b2</th>
  <th class="text-right">b3</th><th class="text-right">b4</th>
  <th class="text-right">n</th><th>prov</th><th></th>
</tr></thead><tbody>
<?php foreach ($cands as $c): ?>
  <tr>
    <td><?php echo (int)$c['id']; ?></td>
    <td><?php echo h($c['dimension']); ?></td>
    <td><?php echo h($c['tipo']); ?></td>
    <td><?php echo h($c['t']); ?></td>
    <td class="text-right"><?php echo h($c['a_param']); ?></td>
    <td class="text-right"><?php echo h($c['b1']); ?></td>
    <td class="text-right"><?php echo h($c['b2']); ?></td>
    <td class="text-right"><?php echo h($c['b3']); ?></td>
    <td class="text-right"><?php echo h($c['b4']); ?></td>
    <td class="text-right"><?php echo (int)$c['n']; ?></td>
    <td><?php echo $c['provisional']?'sí':'no'; ?></td>
    <td>
      <form method="post" class="d-inline">
        <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
        <input type="hidden" name="item_id" value="<?php echo (int)$c['id']; ?>">
        <button class="btn btn-xs btn-primary" <?php echo ((int)$c['n']<50?'disabled':''); ?>>Calibrar</button>
      </form>
    </td>
  </tr>
<?php endforeach; ?>
</tbody></table>
</div></div></div>
<?php layout_footer();

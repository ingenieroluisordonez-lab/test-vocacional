<?php
/*
 * tests/simular.php
 * Simulación de 500 usuarios con perfiles RIASEC+BF conocidos.
 *
 * Para cada usuario sintético generamos thetas "verdaderas" por dimensión
 * (muestreadas de N(0,1)). Luego el usuario responde según el modelo GRM
 * del ítem (valor categoría aleatoria con prob. P(X=k|theta,a,b)). El motor
 * CAT recupera un theta estimado por dimensión; comparamos con el real.
 *
 * Métrica objetivo: r(theta_real, theta_estimado) > 0.85 con <45 ítems.
 *
 * Ejecutar (desde la raíz del proyecto):
 *   php tests/simular.php [N=500]
 */

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/irt.php';
require_once __DIR__ . '/../inc/cat.php';
require_once __DIR__ . '/../inc/match.php';

if (php_sapi_name() !== 'cli') { die('Ejecutar vía CLI: php tests/simular.php'); }

$N = isset($argv[1]) ? max(10, (int)$argv[1]) : 500;
echo "Simulando $N usuarios...\n";

/** Normal estándar via Box–Muller. */
function nrand() {
    $u1 = max(1e-12, mt_rand() / mt_getrandmax());
    $u2 = mt_rand() / mt_getrandmax();
    return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
}

/** Muestrea categoría 1..5 según GRM probabilities. */
function sample_grm($theta, $a, $b_arr, $invertido) {
    $P = irt_prob_grm($theta, $a, $b_arr);
    $u = mt_rand() / mt_getrandmax();
    $acc = 0.0;
    for ($k=0; $k<5; $k++) {
        $acc += $P[$k];
        if ($u <= $acc) {
            $cat = $k + 1;
            if ($invertido) $cat = 6 - $cat;
            return $cat;
        }
    }
    $cat = 5;
    if ($invertido) $cat = 6 - $cat;
    return $cat;
}

$dims_todas = array('R','I','A','S','E','C','O','C_BF','E_BF','A_BF','N');
$reales   = array_fill_keys($dims_todas, array());
$estim    = array_fill_keys($dims_todas, array());
$items_us = array();

$mysqli = db_conectar();
mysqli_autocommit($mysqli, false);

for ($u = 1; $u <= $N; $u++) {
    // Perfil "verdadero"
    $theta_real = array();
    foreach ($dims_todas as $d) $theta_real[$d] = nrand();

    // Crear sesión
    $token = bin2hex(random_bytes(16));
    $sid = db_query_prep(
        "INSERT INTO sesiones (token, nombre, edad, pais, nivel_edu, situacion, fase, estado)
         VALUES (?, ?, ?, ?, ?, ?, 1, 'activa')",
        'ssisss', array($token, 'SIM_'.$u, 25, 'SIM', 'profesional', 'estudiante'), 'id'
    );

    // Iterar CAT hasta fin
    $n_items = 0;
    while (true) {
        $next = cat_siguiente_item($sid);
        if (!empty($next['fin'])) break;
        $it = $next['item'];
        // Dimensión del ítem → theta real
        $d = $it['dimension'];
        // Para ramas y valores no tenemos theta "real" explícita: usamos combinación o 0
        if (isset($theta_real[$d])) {
            $th = $theta_real[$d];
        } else if (in_array($d, array('IA','AS','SE','EC','RI','RC'), true)) {
            $m = array('IA'=>array('I','A'),'AS'=>array('A','S'),'SE'=>array('S','E'),
                       'EC'=>array('E','C'),'RI'=>array('R','I'),'RC'=>array('R','C'));
            $th = ($theta_real[$m[$d][0]] + $theta_real[$m[$d][1]]) / 2;
        } else {
            $th = 0.0; // valores
        }
        // Necesitamos los parámetros IRT del ítem
        $itp = db_query_prep(
            "SELECT a_param AS a, b1,b2,b3,b4, invertido FROM items WHERE id=?",
            'i', array((int)$it['id']), 'row'
        );
        $val = sample_grm(
            $th, (float)$itp['a'],
            array((float)$itp['b1'],(float)$itp['b2'],(float)$itp['b3'],(float)$itp['b4']),
            (int)$itp['invertido']
        );
        cat_registrar_respuesta($sid, (int)$it['id'], $val, 1000);
        $n_items++;
        if ($n_items >= CAT_ITEMS_MAX_GLOBAL) break;
    }

    // Recuperar estimaciones finales
    $rows = db_query_prep(
        "SELECT dimension, theta FROM puntajes WHERE sesion_id=?",
        'i', array($sid), 'all'
    );
    foreach ($rows as $r) {
        $d = $r['dimension'];
        if (isset($reales[$d])) {
            $reales[$d][] = $theta_real[$d];
            $estim[$d][]  = (float)$r['theta'];
        }
    }
    $items_us[] = $n_items;

    if ($u % 25 === 0) {
        mysqli_commit($mysqli);
        echo "  simuladas $u / $N\n";
    }
}
mysqli_commit($mysqli);
mysqli_autocommit($mysqli, true);

function pearson($xs, $ys) {
    $n = count($xs); if ($n < 2) return 0.0;
    $mx = array_sum($xs)/$n; $my = array_sum($ys)/$n;
    $sxy=0;$sxx=0;$syy=0;
    for ($i=0;$i<$n;$i++){ $dx=$xs[$i]-$mx; $dy=$ys[$i]-$my; $sxy+=$dx*$dy; $sxx+=$dx*$dx; $syy+=$dy*$dy; }
    if ($sxx<=0||$syy<=0) return 0.0;
    return $sxy/sqrt($sxx*$syy);
}

echo "\n==== REPORTE DE SIMULACIÓN ====\n";
echo str_pad('Dim',6) . str_pad('n',6) . str_pad('r(theta_real,theta_est)', 24) . "\n";
foreach ($dims_todas as $d) {
    $r = pearson($reales[$d], $estim[$d]);
    echo str_pad($d,6) . str_pad(count($reales[$d]),6) . number_format($r, 4) . "\n";
}
$prom = array_sum($items_us) / max(1, count($items_us));
$min  = $items_us ? min($items_us) : 0;
$max  = $items_us ? max($items_us) : 0;
echo "\nÍtems usados por simulado: promedio=" . round($prom,1) . "  min=$min  max=$max\n";

$total_r = array(); $total_e = array();
foreach ($dims_todas as $d) {
    $total_r = array_merge($total_r, $reales[$d]);
    $total_e = array_merge($total_e, $estim[$d]);
}
$r_global = pearson($total_r, $total_e);
echo "r global agregada = " . number_format($r_global, 4) . "\n";
echo ($r_global > 0.85 && $prom < 45 ? "OBJETIVO ALCANZADO (r>0.85, prom<45 ítems).\n" : "Revisar: no se alcanzó el objetivo (r>0.85 y <45 ítems).\n");

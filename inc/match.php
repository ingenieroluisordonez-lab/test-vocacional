<?php
/*
 * inc/match.php
 * Cálculo de afinidad usuario↔ocupación.
 *   match_coseno($a, $b)                 → similitud [0..1] (negativos recortados)
 *   match_vector_usuario($sesion_id)     → ['riasec'=>[], 'bf'=>[], 'valores'=>[]]
 *   match_top_carreras($sesion_id, $n=10) → top-N ocupaciones con % afinidad
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/irt.php';

/**
 * Similitud coseno (vectores asociativos con mismas claves).
 * Asume escala comparable (0..1 para ocupaciones, theta normalizado para usuario).
 */
function match_coseno($a, $b) {
    $num = 0.0; $na = 0.0; $nb = 0.0;
    foreach ($a as $k => $va) {
        $vb = isset($b[$k]) ? (float)$b[$k] : 0.0;
        $num += $va * $vb;
        $na  += $va * $va;
        $nb  += $vb * $vb;
    }
    if ($na == 0 || $nb == 0) return 0.0;
    $sim = $num / (sqrt($na) * sqrt($nb));
    if ($sim < 0) $sim = 0.0;
    if ($sim > 1) $sim = 1.0;
    return $sim;
}

/**
 * Normaliza theta a [0,1] vía CDF normal estándar.
 */
function match_theta_01($theta) {
    return irt_theta_a_percentil($theta) / 100.0;
}

/**
 * Construye los tres vectores del usuario a partir de puntajes.
 */
function match_vector_usuario($sesion_id) {
    $rows = db_query_prep(
        "SELECT dimension, theta FROM puntajes WHERE sesion_id=?",
        'i', array($sesion_id), 'all'
    );
    $riasec = array('R'=>0.5,'I'=>0.5,'A'=>0.5,'S'=>0.5,'E'=>0.5,'C'=>0.5);
    $bf     = array('O'=>0.5,'C_BF'=>0.5,'E_BF'=>0.5,'A_BF'=>0.5,'N'=>0.5);
    $valores = array('logro'=>0.5,'independencia'=>0.5,'reconocimiento'=>0.5,
                     'relaciones'=>0.5,'apoyo'=>0.5,'condiciones'=>0.5);
    foreach ($rows as $r) {
        $d = $r['dimension'];
        $v = match_theta_01((float)$r['theta']);
        if (isset($riasec[$d]))  $riasec[$d] = $v;
        elseif (isset($bf[$d]))  $bf[$d]     = $v;
        elseif (isset($valores[$d])) $valores[$d] = $v;
    }
    return array('riasec'=>$riasec, 'bf'=>$bf, 'valores'=>$valores);
}

/**
 * Afinidad combinada entre usuario y una ocupación.
 */
function match_afinidad_ocupacion($u, $ocup) {
    $riasec_o = array(
        'R'=>(float)$ocup['r'], 'I'=>(float)$ocup['i'], 'A'=>(float)$ocup['a'],
        'S'=>(float)$ocup['s'], 'E'=>(float)$ocup['e'], 'C'=>(float)$ocup['c']
    );
    $bf_o = array(
        'O'=>(float)$ocup['o_bf'], 'C_BF'=>(float)$ocup['c_bf'], 'E_BF'=>(float)$ocup['e_bf'],
        'A_BF'=>(float)$ocup['a_bf'], 'N'=>(float)$ocup['n_bf']
    );
    // Vector sintético de valores para la ocupación a partir de Big Five + RIASEC:
    // No todas las ocupaciones tienen puntajes de valores en el seed, por lo que
    // construimos una aproximación lineal (ver seed_ocupaciones.sql, documentado en README).
    $valores_o = array(
        'logro'           => 0.3*$riasec_o['E'] + 0.4*$bf_o['C_BF'] + 0.3*$riasec_o['I'],
        'independencia'   => 0.5*$riasec_o['I'] + 0.3*$riasec_o['A'] + 0.2*(1-$bf_o['A_BF']),
        'reconocimiento'  => 0.5*$riasec_o['E'] + 0.3*$bf_o['E_BF'] + 0.2*$riasec_o['A'],
        'relaciones'      => 0.5*$riasec_o['S'] + 0.3*$bf_o['A_BF'] + 0.2*$bf_o['E_BF'],
        'apoyo'           => 0.4*$riasec_o['S'] + 0.3*$bf_o['A_BF'] + 0.3*(1-$bf_o['N']),
        'condiciones'     => 0.4*$riasec_o['C'] + 0.3*$bf_o['C_BF'] + 0.3*(1-$bf_o['N']),
    );

    $sim_r = match_coseno($u['riasec'],  $riasec_o);
    $sim_b = match_coseno($u['bf'],      $bf_o);
    $sim_v = match_coseno($u['valores'], $valores_o);

    return MATCH_W_RIASEC*$sim_r + MATCH_W_BIGFIVE*$sim_b + MATCH_W_VALORES*$sim_v;
}

/**
 * Calcula top-N carreras y guarda en tabla `resultados`.
 * Garantiza al menos 3 emergentes en el top 10 cuando su afinidad > 0.60.
 */
function match_top_carreras($sesion_id, $n = 10) {
    $u = match_vector_usuario($sesion_id);
    $ocs = db_fetch_all("SELECT * FROM ocupaciones WHERE activo=1");
    $out = array();
    foreach ($ocs as $o) {
        $af = match_afinidad_ocupacion($u, $o);
        $out[] = array(
            'id'         => (int)$o['id'],
            'nombre'     => $o['nombre'],
            'descripcion'=> $o['descripcion'],
            'emergente'  => (int)$o['emergente'],
            'tendencia'  => $o['tendencia'],
            'nivel_edu'  => $o['nivel_edu'],
            'afinidad'   => $af
        );
    }
    // Ordenar de mayor a menor afinidad
    usort($out, function($x,$y) {
        if ($x['afinidad'] == $y['afinidad']) return 0;
        return ($x['afinidad'] < $y['afinidad']) ? 1 : -1;
    });

    // Garantizar al menos 3 emergentes >0.60 en top-N si existen
    $top = array_slice($out, 0, $n);
    $cuenta_em = 0;
    foreach ($top as $t) if ($t['emergente']) $cuenta_em++;
    if ($cuenta_em < 3) {
        $faltan = 3 - $cuenta_em;
        // Buscar emergentes con af>0.60 fuera del top
        $candidatas = array();
        foreach ($out as $o) {
            if ($o['emergente'] && $o['afinidad'] > 0.60) {
                $en_top = false;
                foreach ($top as $t) if ($t['id'] == $o['id']) { $en_top = true; break; }
                if (!$en_top) $candidatas[] = $o;
            }
        }
        $candidatas = array_slice($candidatas, 0, $faltan);
        if (!empty($candidatas)) {
            // Reemplazar al final las no-emergentes de menor afinidad
            usort($top, function($x,$y) {
                if ($x['emergente'] == $y['emergente']) {
                    return ($x['afinidad'] < $y['afinidad']) ? -1 : 1;
                }
                return $x['emergente'] ? 1 : -1; // no-emergentes primero
            });
            $i = 0;
            foreach ($candidatas as $c) {
                if ($i >= count($top)) break;
                $top[$i] = $c; $i++;
            }
            usort($top, function($x,$y) {
                if ($x['afinidad'] == $y['afinidad']) return 0;
                return ($x['afinidad'] < $y['afinidad']) ? 1 : -1;
            });
        }
    }

    // Persistir resultados (reemplazando los previos)
    db_query_prep("DELETE FROM resultados WHERE sesion_id=?", 'i', array($sesion_id), 'none');
    $pos = 1;
    foreach ($top as $t) {
        db_query_prep(
            "INSERT INTO resultados (sesion_id, ocupacion_id, afinidad, posicion) VALUES (?,?,?,?)",
            'iidi', array($sesion_id, (int)$t['id'], (float)$t['afinidad'], $pos), 'id'
        );
        $pos++;
    }
    // Añadir porcentaje legible
    foreach ($top as &$t) $t['pct'] = round($t['afinidad']*100, 1);
    return $top;
}

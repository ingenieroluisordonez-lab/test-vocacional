<?php
/*
 * inc/cat.php
 * Motor CAT: selección del siguiente ítem, control de parada y transición de fase.
 *
 * Fases (sesion.fase):
 *   1 = Semilla RIASEC     (1 ítem por cada dimensión R,I,A,S,E,C)
 *   2 = CAT RIASEC adaptativo
 *   3 = Ramificación por top-2 RIASEC
 *   4 = Big Five adaptativo
 *   5 = Valores laborales (ítems fijos)
 *   6 = Finalizada
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/irt.php';

/**
 * Determina si una dimensión concreta ya cumplió criterio de parada.
 */
function cat_dim_detener($sesion_id, $dimension) {
    $n = db_query_prep(
        "SELECT COUNT(*) AS c FROM respuestas r
           JOIN items i ON i.id=r.item_id
          WHERE r.sesion_id=? AND i.dimension=?",
        'is', array($sesion_id, $dimension), 'row'
    );
    $n_resp = $n ? (int)$n['c'] : 0;
    if ($n_resp >= CAT_ITEMS_MAX_DIM) return true;

    $p = db_query_prep(
        "SELECT error_std FROM puntajes WHERE sesion_id=? AND dimension=?",
        'is', array($sesion_id, $dimension), 'row'
    );
    if ($p && isset($p['error_std']) && (float)$p['error_std'] > 0) {
        // Exigir al menos 3 respuestas antes de permitir corte por SE
        if ($n_resp >= 3 && (float)$p['error_std'] < CAT_ERROR_MIN) return true;
    }
    return false;
}

/**
 * Lista de ítems ya respondidos en la sesión.
 */
function cat_items_respondidos($sesion_id) {
    $rows = db_query_prep(
        "SELECT item_id FROM respuestas WHERE sesion_id=?",
        'i', array($sesion_id), 'all'
    );
    $ids = array();
    foreach ($rows as $r) $ids[] = (int)$r['item_id'];
    return $ids;
}

/**
 * Lee el theta actual de una dimensión (0 si no existe aún).
 */
function cat_theta_dimension($sesion_id, $dimension) {
    $p = db_query_prep(
        "SELECT theta, error_std FROM puntajes WHERE sesion_id=? AND dimension=?",
        'is', array($sesion_id, $dimension), 'row'
    );
    if (!$p) return array('theta' => 0.0, 'se' => 1.0);
    return array('theta' => (float)$p['theta'], 'se' => (float)$p['error_std']);
}

/**
 * Recalcula theta y SE para una dimensión (llamado tras cada respuesta).
 */
function cat_recalcular_puntaje($sesion_id, $dimension) {
    $rows = db_query_prep(
        "SELECT r.valor, i.a_param AS a, i.b1, i.b2, i.b3, i.b4, i.invertido
           FROM respuestas r JOIN items i ON i.id=r.item_id
          WHERE r.sesion_id=? AND i.dimension=?
          ORDER BY r.orden ASC",
        'is', array($sesion_id, $dimension), 'all'
    );
    if (!$rows) return array('theta' => 0.0, 'se' => 1.0);
    $resp = array();
    $params = array();
    foreach ($rows as $r) {
        $resp[]   = (int)$r['valor'];
        $params[] = array(
            'a'  => (float)$r['a'],
            'b1' => (float)$r['b1'], 'b2' => (float)$r['b2'],
            'b3' => (float)$r['b3'], 'b4' => (float)$r['b4'],
            'invertido' => (int)$r['invertido']
        );
    }
    $eap = irt_eap($resp, $params);
    $pct = irt_theta_a_percentil($eap['theta']);

    // upsert manual (no hay unique sesion_id+dimension en schema por simplicidad al semillar)
    $existe = db_query_prep(
        "SELECT id FROM puntajes WHERE sesion_id=? AND dimension=?",
        'is', array($sesion_id, $dimension), 'row'
    );
    if ($existe) {
        db_query_prep(
            "UPDATE puntajes SET theta=?, error_std=?, percentil=? WHERE id=?",
            'dddi', array($eap['theta'], $eap['se'], $pct, (int)$existe['id']), 'none'
        );
    } else {
        db_query_prep(
            "INSERT INTO puntajes (sesion_id, dimension, theta, error_std, percentil)
             VALUES (?, ?, ?, ?, ?)",
            'isddd', array($sesion_id, $dimension, $eap['theta'], $eap['se'], $pct), 'id'
        );
    }
    return array('theta' => $eap['theta'], 'se' => $eap['se']);
}

/**
 * Elige la siguiente dimensión a evaluar DENTRO del conjunto activo.
 * Devuelve la dimensión con mayor error estándar (más incertidumbre).
 */
function cat_dim_proxima($sesion_id, $dims) {
    $peor_dim = null;
    $peor_se  = -1.0;
    foreach ($dims as $d) {
        if (cat_dim_detener($sesion_id, $d)) continue;
        $p = cat_theta_dimension($sesion_id, $d);
        // Si aún no se ha respondido en esa dim, se asume SE=1 (prioritaria)
        $se = ($p['se'] > 0) ? $p['se'] : 1.0;
        if ($se > $peor_se) {
            $peor_se = $se;
            $peor_dim = $d;
        }
    }
    return $peor_dim;
}

/**
 * Determina las 2 dimensiones RIASEC con MAYOR theta (top-2) y arma el código de rama.
 * Mapa de 6 ramas asociadas a las combinaciones típicas:
 *   IA, AS, SE, EC, RI, RC  (2 letras ordenadas alfabéticamente dentro del par)
 * Si el top-2 no coincide con una rama explícita, se usa la más cercana
 * por frecuencia Holland.
 */
function cat_rama_por_top2($sesion_id) {
    $rows = db_query_prep(
        "SELECT dimension, theta FROM puntajes
          WHERE sesion_id=? AND dimension IN ('R','I','A','S','E','C')
          ORDER BY theta DESC",
        'i', array($sesion_id), 'all'
    );
    if (count($rows) < 2) return 'IA';
    $t1 = $rows[0]['dimension'];
    $t2 = $rows[1]['dimension'];
    $pair = array($t1, $t2);
    sort($pair);
    $key = $pair[0] . $pair[1];
    $ramas_validas = array('IA','AS','SE','EC','RI','RC');
    if (in_array($key, $ramas_validas, true)) return $key;
    // Mapear al vecino más común de Holland si no hay match exacto
    $mapa_vecino = array(
        'RA' => 'IA', 'RS' => 'RI', 'RE' => 'EC', 'IC' => 'RC',
        'IS' => 'AS', 'IE' => 'EC', 'AC' => 'IA', 'AE' => 'SE',
        'CS' => 'SE'
    );
    return isset($mapa_vecino[$key]) ? $mapa_vecino[$key] : 'IA';
}

/**
 * Selecciona el siguiente ítem (máxima información de Fisher + control de exposición).
 * @param int    $sesion_id
 * @param string $tipo        'riasec'|'bigfive'|'valores'|'rama'
 * @param string $dimension   dim o rama a evaluar
 * @return array|null         item con campos (id, texto, dimension, invertido...) o null si no hay
 */
function cat_elegir_item($sesion_id, $tipo, $dimension) {
    $respondidos = cat_items_respondidos($sesion_id);
    $placeholders = '';
    $types = 'ss';
    $args  = array($tipo, $dimension);
    if (!empty($respondidos)) {
        $placeholders = ' AND id NOT IN (' . implode(',', array_fill(0, count($respondidos), '?')) . ')';
        $types .= str_repeat('i', count($respondidos));
        foreach ($respondidos as $rid) $args[] = $rid;
    }
    $sql = "SELECT id, texto, dimension, tipo, rama, a_param AS a, b1, b2, b3, b4, invertido
              FROM items
             WHERE activo=1 AND tipo=? AND dimension=?"
           . $placeholders;
    $items = db_query_prep($sql, $types, $args, 'all');
    if (empty($items)) return null;

    // Theta actual en la dimensión
    $p = cat_theta_dimension($sesion_id, $dimension);
    $theta = $p['theta'];

    // Calcular info de Fisher y quedarnos con los K de mayor info
    $puntuados = array();
    foreach ($items as $it) {
        $info = irt_info_fisher(
            $theta, (float)$it['a'],
            array((float)$it['b1'], (float)$it['b2'], (float)$it['b3'], (float)$it['b4'])
        );
        $it['info'] = $info;
        $puntuados[] = $it;
    }
    usort($puntuados, function($x, $y) {
        if ($x['info'] == $y['info']) return 0;
        return ($x['info'] < $y['info']) ? 1 : -1;
    });
    $top = array_slice($puntuados, 0, CAT_TOP_INFO_K);
    $elegido = $top[array_rand($top)];

    // Incrementar contador de uso (control de exposición global)
    db_query_prep(
        "UPDATE items SET veces_usado = veces_usado + 1 WHERE id=?",
        'i', array((int)$elegido['id']), 'none'
    );
    return $elegido;
}

/**
 * Lógica central: devuelve el siguiente ítem o 'fin' si la sesión terminó.
 * También avanza automáticamente de fase cuando corresponde.
 */
function cat_siguiente_item($sesion_id) {
    $sesion = db_query_prep(
        "SELECT * FROM sesiones WHERE id=?",
        'i', array($sesion_id), 'row'
    );
    if (!$sesion || $sesion['estado'] !== 'activa') {
        return array('fin' => true);
    }
    $fase = (int)$sesion['fase'];

    // -------- Fase 1: semilla RIASEC --------
    if ($fase === 1) {
        $dims_riasec = array('R','I','A','S','E','C');
        $respondidos_por_dim = db_query_prep(
            "SELECT i.dimension AS d, COUNT(*) AS c
               FROM respuestas r JOIN items i ON i.id=r.item_id
              WHERE r.sesion_id=? AND i.tipo='riasec'
              GROUP BY i.dimension",
            'i', array($sesion_id), 'all'
        );
        $cuenta = array('R'=>0,'I'=>0,'A'=>0,'S'=>0,'E'=>0,'C'=>0);
        foreach ($respondidos_por_dim as $r) $cuenta[$r['d']] = (int)$r['c'];
        foreach ($dims_riasec as $d) {
            if ($cuenta[$d] === 0) {
                $it = cat_elegir_item($sesion_id, 'riasec', $d);
                if ($it) return array('item' => $it, 'fase' => $fase);
            }
        }
        // Todas las semillas respondidas → avanzar
        db_query_prep("UPDATE sesiones SET fase=2 WHERE id=?", 'i', array($sesion_id), 'none');
        $fase = 2;
    }

    // -------- Fase 2: CAT RIASEC adaptativo --------
    if ($fase === 2) {
        $dims = array('R','I','A','S','E','C');
        $dim = cat_dim_proxima($sesion_id, $dims);
        if ($dim !== null) {
            $it = cat_elegir_item($sesion_id, 'riasec', $dim);
            if ($it) return array('item' => $it, 'fase' => 2);
        }
        // Avanzar a ramificación
        db_query_prep("UPDATE sesiones SET fase=3 WHERE id=?", 'i', array($sesion_id), 'none');
        $fase = 3;
    }

    // -------- Fase 3: Ramificación por top-2 --------
    if ($fase === 3) {
        $rama = cat_rama_por_top2($sesion_id);
        // ¿cuántos ítems de rama ya respondió?
        $n = db_query_prep(
            "SELECT COUNT(*) AS c FROM respuestas r JOIN items i ON i.id=r.item_id
              WHERE r.sesion_id=? AND i.tipo='rama'",
            'i', array($sesion_id), 'row'
        );
        $n_resp = $n ? (int)$n['c'] : 0;
        if ($n_resp < 4) { // 4 ítems de la rama elegida
            $it = cat_elegir_item($sesion_id, 'rama', $rama);
            if ($it) return array('item' => $it, 'fase' => 3, 'rama' => $rama);
        }
        db_query_prep("UPDATE sesiones SET fase=4 WHERE id=?", 'i', array($sesion_id), 'none');
        $fase = 4;
    }

    // -------- Fase 4: Big Five adaptativo --------
    if ($fase === 4) {
        $dims = array('O','C_BF','E_BF','A_BF','N');
        $dim = cat_dim_proxima($sesion_id, $dims);
        if ($dim !== null) {
            $it = cat_elegir_item($sesion_id, 'bigfive', $dim);
            if ($it) return array('item' => $it, 'fase' => 4);
        }
        db_query_prep("UPDATE sesiones SET fase=5 WHERE id=?", 'i', array($sesion_id), 'none');
        $fase = 5;
    }

    // -------- Fase 5: Valores laborales (fijos) --------
    if ($fase === 5) {
        $respondidos = cat_items_respondidos($sesion_id);
        $placeholders = '';
        $types = 's';
        $args  = array('valores');
        if (!empty($respondidos)) {
            $placeholders = ' AND id NOT IN (' . implode(',', array_fill(0, count($respondidos), '?')) . ')';
            $types .= str_repeat('i', count($respondidos));
            foreach ($respondidos as $rid) $args[] = $rid;
        }
        $sql = "SELECT id, texto, dimension, tipo, rama, a_param AS a, b1, b2, b3, b4, invertido
                  FROM items WHERE activo=1 AND tipo=?" . $placeholders .
                " ORDER BY dimension ASC, id ASC LIMIT 1";
        $it = db_query_prep($sql, $types, $args, 'row');
        if ($it) {
            db_query_prep("UPDATE items SET veces_usado=veces_usado+1 WHERE id=?",
                          'i', array((int)$it['id']), 'none');
            return array('item' => $it, 'fase' => 5);
        }
        db_query_prep("UPDATE sesiones SET fase=6, estado='finalizada', fin=NOW() WHERE id=?",
                      'i', array($sesion_id), 'none');
    }

    return array('fin' => true);
}

/**
 * Registra una respuesta, actualiza puntaje y devuelve si la sesión debe parar.
 */
function cat_registrar_respuesta($sesion_id, $item_id, $valor, $tiempo_ms) {
    $valor = (int)$valor;
    if ($valor < 1) $valor = 1;
    if ($valor > 5) $valor = 5;
    $orden_row = db_query_prep(
        "SELECT COUNT(*) AS c FROM respuestas WHERE sesion_id=?",
        'i', array($sesion_id), 'row'
    );
    $orden = $orden_row ? ((int)$orden_row['c'] + 1) : 1;

    db_query_prep(
        "INSERT INTO respuestas (sesion_id, item_id, valor, orden, tiempo_ms, fecha)
         VALUES (?, ?, ?, ?, ?, NOW())",
        'iiiii', array($sesion_id, $item_id, $valor, $orden, (int)$tiempo_ms), 'id'
    );

    $it = db_query_prep(
        "SELECT dimension, tipo FROM items WHERE id=?",
        'i', array($item_id), 'row'
    );
    if ($it) {
        cat_recalcular_puntaje($sesion_id, $it['dimension']);
    }

    // ¿llegamos al máximo global?
    if ($orden >= CAT_ITEMS_MAX_GLOBAL) {
        db_query_prep("UPDATE sesiones SET fase=6, estado='finalizada', fin=NOW() WHERE id=?",
                      'i', array($sesion_id), 'none');
        return true;
    }
    return false;
}

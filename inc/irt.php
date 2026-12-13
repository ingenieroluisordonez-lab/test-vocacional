<?php
/*
 * inc/irt.php
 * Modelo de Respuesta Graduada (Samejima, 1969) para ítems Likert 1–5.
 *
 *   irt_prob_grm($theta, $a, $b_array)
 *       → array P[k] con k=1..5 (prob. de responder categoría k)
 *   irt_info_fisher($theta, $a, $b_array)
 *       → información de Fisher del ítem en theta
 *   irt_eap($respuestas, $items_params, $prior_media=0, $prior_sd=1)
 *       → array('theta'=>float, 'se'=>float)
 *
 * Supuestos:
 *  - 5 categorías ordenadas (escala Likert 1..5).
 *  - Umbrales b1<b2<b3<b4 estrictamente crecientes (el seed los garantiza).
 *  - Si un ítem está marcado como "invertido" el valor se gira antes de entrar
 *    al modelo (se asume que el llamador ya lo hizo; aquí solo matemática).
 *  - Cuadratura de Gauss-Hermite se aproxima con malla equiespaciada EAP
 *    (41 nodos entre -4 y 4) + prior normal(0,1). Suficiente para este uso.
 */

require_once __DIR__ . '/../config.php';

/**
 * P*(k|theta) = 1 / (1 + exp(-a*(theta - b_k)))
 */
function irt_pstar($theta, $a, $b) {
    $z = $a * ($theta - $b);
    if ($z >  35) return 1.0;
    if ($z < -35) return 0.0;
    return 1.0 / (1.0 + exp(-$z));
}

/**
 * Probabilidad por categoría en el modelo GRM.
 * Devuelve array 0-indexed de longitud 5 con P(X=1)..P(X=5).
 */
function irt_prob_grm($theta, $a, $b_array) {
    // b_array es [b1,b2,b3,b4]
    $Pstar = array();
    $Pstar[0] = 1.0; // P*(X >= 1) siempre 1
    for ($k = 1; $k <= 4; $k++) {
        $Pstar[$k] = irt_pstar($theta, $a, $b_array[$k-1]);
    }
    $Pstar[5] = 0.0; // P*(X >= 6) siempre 0

    $P = array();
    for ($k = 1; $k <= 5; $k++) {
        $p = $Pstar[$k-1] - $Pstar[$k];
        if ($p < 1e-12) $p = 1e-12; // estabilidad numérica
        $P[$k-1] = $p;
    }
    return $P; // índices 0..4 correspondiendo a Likert 1..5
}

/**
 * Información de Fisher del ítem en theta (GRM).
 *   I(theta) = sum_k [ (dPk/dtheta)^2 / Pk ]
 * Derivada de P* respecto de theta = a * P* * (1-P*).
 */
function irt_info_fisher($theta, $a, $b_array) {
    $Pstar = array();
    $Pstar[0] = 1.0;
    for ($k = 1; $k <= 4; $k++) {
        $Pstar[$k] = irt_pstar($theta, $a, $b_array[$k-1]);
    }
    $Pstar[5] = 0.0;

    $info = 0.0;
    for ($k = 1; $k <= 5; $k++) {
        $p = $Pstar[$k-1] - $Pstar[$k];
        if ($p < 1e-10) continue;
        $dPk_dtheta = $a * ( $Pstar[$k-1] * (1 - $Pstar[$k-1]) - $Pstar[$k] * (1 - $Pstar[$k]) );
        $info += ($dPk_dtheta * $dPk_dtheta) / $p;
    }
    return $info;
}

/**
 * Estimación EAP de theta para un conjunto de respuestas.
 * @param array $respuestas  lista de enteros 1..5
 * @param array $items_params lista de arrays con claves a, b1..b4, invertido
 * @return array('theta'=>..., 'se'=>...)
 */
function irt_eap($respuestas, $items_params, $prior_media = 0.0, $prior_sd = 1.0) {
    if (count($respuestas) !== count($items_params) || count($respuestas) === 0) {
        return array('theta' => 0.0, 'se' => 1.0);
    }
    $n_nodos = EAP_NODOS;
    $paso    = (EAP_MAX - EAP_MIN) / ($n_nodos - 1);

    // Preparar nodos y log-prior
    $nodos = array();
    $log_prior = array();
    for ($i = 0; $i < $n_nodos; $i++) {
        $t = EAP_MIN + $i * $paso;
        $nodos[$i] = $t;
        $z = ($t - $prior_media) / $prior_sd;
        $log_prior[$i] = -0.5 * $z * $z; // constante se cancela al normalizar
    }

    // Log-likelihood acumulada por nodo
    $log_post = $log_prior;
    foreach ($respuestas as $idx => $r) {
        $it = $items_params[$idx];
        $b  = array($it['b1'], $it['b2'], $it['b3'], $it['b4']);
        $a  = (float)$it['a'];
        // Si el ítem es "invertido", rotar la categoría: 1↔5, 2↔4, 3 queda igual
        $cat = (int)$r;
        if (!empty($it['invertido'])) {
            $cat = 6 - $cat;
        }
        if ($cat < 1) $cat = 1;
        if ($cat > 5) $cat = 5;

        for ($i = 0; $i < $n_nodos; $i++) {
            $P = irt_prob_grm($nodos[$i], $a, $b);
            $log_post[$i] += log($P[$cat - 1]);
        }
    }

    // Normalizar (resta máx para estabilidad), convertir a densidad discreta
    $max = max($log_post);
    $w_sum = 0.0;
    $w = array();
    for ($i = 0; $i < $n_nodos; $i++) {
        $w[$i] = exp($log_post[$i] - $max);
        $w_sum += $w[$i];
    }
    if ($w_sum <= 0) return array('theta' => 0.0, 'se' => 1.0);

    $theta = 0.0;
    for ($i = 0; $i < $n_nodos; $i++) {
        $theta += $nodos[$i] * $w[$i];
    }
    $theta /= $w_sum;

    $var = 0.0;
    for ($i = 0; $i < $n_nodos; $i++) {
        $d = $nodos[$i] - $theta;
        $var += $d * $d * $w[$i];
    }
    $var /= $w_sum;
    $se = sqrt($var);

    return array('theta' => $theta, 'se' => $se);
}

/**
 * Convierte theta (aprox N(0,1)) a percentil 0..100.
 */
function irt_theta_a_percentil($theta) {
    // CDF normal estándar (aprox Abramowitz 7.1.26)
    $z = $theta;
    $t = 1.0 / (1.0 + 0.2316419 * abs($z));
    $d = 0.3989422804 * exp(-$z * $z / 2.0);
    $p = $d * $t * ((((1.330274429 * $t - 1.821255978) * $t + 1.781477937) * $t - 0.356563782) * $t + 0.319381530);
    if ($z > 0) $p = 1.0 - $p;
    return max(0.0, min(100.0, 100.0 * $p));
}

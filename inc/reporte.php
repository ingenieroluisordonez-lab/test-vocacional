<?php
/*
 * inc/reporte.php
 * Generación del informe vocacional.
 *   rep_puntajes_sesion($sesion_id)
 *   rep_generar_narrativa($sesion_id) → texto narrativo (LLM o fallback)
 *   rep_pdf($sesion_id)               → path al HTML imprimible
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/match.php';

/**
 * Devuelve array con RIASEC, Big Five y Valores ya normalizados a percentil.
 */
function rep_puntajes_sesion($sesion_id) {
    $rows = db_query_prep(
        "SELECT dimension, theta, error_std, percentil FROM puntajes WHERE sesion_id=?",
        'i', array($sesion_id), 'all'
    );
    $riasec = array('R'=>50.0,'I'=>50.0,'A'=>50.0,'S'=>50.0,'E'=>50.0,'C'=>50.0);
    $bf     = array('O'=>50.0,'C_BF'=>50.0,'E_BF'=>50.0,'A_BF'=>50.0,'N'=>50.0);
    $val    = array('logro'=>50.0,'independencia'=>50.0,'reconocimiento'=>50.0,
                    'relaciones'=>50.0,'apoyo'=>50.0,'condiciones'=>50.0);
    $theta_raw = array();
    foreach ($rows as $r) {
        $d = $r['dimension'];
        $theta_raw[$d] = (float)$r['theta'];
        $p = round((float)$r['percentil'], 1);
        if (isset($riasec[$d])) $riasec[$d] = $p;
        elseif (isset($bf[$d])) $bf[$d]     = $p;
        elseif (isset($val[$d])) $val[$d]   = $p;
    }
    return array('riasec'=>$riasec, 'bigfive'=>$bf, 'valores'=>$val, 'theta_raw'=>$theta_raw);
}

/**
 * Plantillas de respaldo si el LLM falla o no hay API key.
 */
function rep_narrativa_fallback($puntajes, $top_carreras, $sesion) {
    $r = $puntajes['riasec'];
    arsort($r);
    $dims = array_keys($r);
    $dom  = $dims[0];
    $sec  = $dims[1];
    $nombres = array(
        'R' => 'realizador (práctico, orientado a lo tangible)',
        'I' => 'investigador (analítico, curioso)',
        'A' => 'artístico (creativo, expresivo)',
        'S' => 'social (empático, orientado a las personas)',
        'E' => 'emprendedor (persuasivo, orientado a liderazgo)',
        'C' => 'convencional (organizado, metódico)'
    );
    $fortalezas = array(
        'R' => 'resolución práctica de problemas, habilidad manual, pensamiento concreto',
        'I' => 'pensamiento crítico, curiosidad intelectual, análisis de datos',
        'A' => 'creatividad, sensibilidad estética, originalidad',
        'S' => 'empatía, comunicación interpersonal, trabajo en equipo',
        'E' => 'liderazgo, persuasión, toma de decisiones',
        'C' => 'organización, atención al detalle, disciplina'
    );
    $ambientes = array(
        'R' => 'entornos técnicos, talleres, campo, laboratorios físicos',
        'I' => 'centros de investigación, equipos de datos, academia',
        'A' => 'estudios creativos, agencias, entornos flexibles',
        'S' => 'educación, salud, trabajo comunitario, RRHH',
        'E' => 'ventas, consultoría, startups, dirección de equipos',
        'C' => 'administración, finanzas, calidad, operaciones'
    );
    $riesgos = array(
        'R' => 'puede resistirse a entornos muy abstractos o teóricos',
        'I' => 'puede aislarse si no cultiva vínculos sociales',
        'A' => 'puede frustrarse con estructuras rígidas',
        'S' => 'puede descuidar sus propios límites al ayudar a otros',
        'E' => 'puede subestimar los detalles técnicos',
        'C' => 'puede rigidizarse ante el cambio o la ambigüedad'
    );

    $lista_carreras = array();
    foreach (array_slice($top_carreras, 0, 5) as $c) {
        $marca = $c['emergente'] ? ' (emergente)' : '';
        $lista_carreras[] = '• ' . $c['nombre'] . $marca . ' — afinidad ' . round($c['afinidad']*100,1) . '%';
    }

    $t  = "Quién eres\n";
    $t .= "Tu perfil dominante es " . $nombres[$dom] . ", con una fuerte presencia del tipo " . $nombres[$sec] . ". ";
    $t .= "Es un patrón habitual en personas que combinan " . $fortalezas[$dom] . " con elementos de " . $fortalezas[$sec] . ".\n\n";
    $t .= "Fortalezas\n" . ucfirst($fortalezas[$dom]) . "; también destacas en " . $fortalezas[$sec] . ".\n\n";
    $t .= "Estilo de trabajo\n";
    $bf = $puntajes['bigfive'];
    $t .= "Tus rasgos de personalidad sugieren apertura " . intval($bf['O']) . "%, responsabilidad " . intval($bf['C_BF']) . "%, extraversión " . intval($bf['E_BF']) . "%, amabilidad " . intval($bf['A_BF']) . "% y estabilidad emocional " . intval(100-$bf['N']) . "%.\n\n";
    $t .= "Ambientes ideales\n" . ucfirst($ambientes[$dom]) . "; también " . $ambientes[$sec] . ".\n\n";
    $t .= "Áreas a desarrollar\n" . ucfirst($riesgos[$dom]) . ". ";
    $t .= "Complementar con habilidades de la dimensión opuesta puede ampliar tus opciones profesionales.\n\n";
    $t .= "Por qué estas carreras encajan contigo\n";
    $t .= "Las ocupaciones recomendadas movilizan tus dos dimensiones dominantes:\n" . implode("\n", $lista_carreras);
    return $t;
}

/**
 * Llama a la API de Anthropic Claude (curl). Devuelve string o null si falla.
 */
function rep_llm_llamar($payload_json) {
    if (!LLM_API_KEY) return null;
    $ch = curl_init();
    curl_setopt_array($ch, array(
        CURLOPT_URL => LLM_URL,
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'x-api-key: ' . LLM_API_KEY,
            'anthropic-version: 2023-06-01'
        ),
        CURLOPT_POSTFIELDS => $payload_json
    ));
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code >= 400) {
        error_log('LLM error (' . $code . '): ' . $err . ' ' . substr((string)$resp, 0, 400));
        return null;
    }
    $data = json_decode($resp, true);
    if (!isset($data['content'][0]['text'])) {
        error_log('LLM respuesta inesperada: ' . substr($resp, 0, 400));
        return null;
    }
    return $data['content'][0]['text'];
}

/**
 * Genera la narrativa y la cachea en BD.
 */
function rep_generar_narrativa($sesion_id) {
    // ¿ya existe informe?
    $exis = db_query_prep(
        "SELECT narrativa FROM informes WHERE sesion_id=?",
        'i', array($sesion_id), 'row'
    );
    if ($exis && !empty($exis['narrativa'])) {
        return $exis['narrativa'];
    }
    $sesion = db_query_prep(
        "SELECT nombre, edad, pais, nivel_edu, situacion FROM sesiones WHERE id=?",
        'i', array($sesion_id), 'row'
    );
    if (!$sesion) return '';
    $puntajes = rep_puntajes_sesion($sesion_id);
    $top      = match_top_carreras($sesion_id, 10);

    $payload = array(
        'model' => LLM_MODEL,
        'max_tokens' => LLM_MAX_TOKENS,
        'system' => "Eres un psicólogo vocacional. Redacta en español un perfil vocacional basado SOLO en los puntajes entregados. No inventes datos. Tono profesional y cercano. Secciones obligatorias en este orden, cada una con un encabezado corto en línea propia: Quién eres, Fortalezas, Estilo de trabajo, Ambientes ideales, Áreas a desarrollar, Por qué estas carreras encajan contigo. Máximo 600 palabras. No uses viñetas con guiones; usa frases completas.",
        'messages' => array(
            array(
                'role' => 'user',
                'content' => "Datos de la persona: " . json_encode($sesion, JSON_UNESCAPED_UNICODE)
                           . "\nPuntajes (0-100): " . json_encode($puntajes, JSON_UNESCAPED_UNICODE)
                           . "\nTop carreras: "    . json_encode(array_slice($top,0,10), JSON_UNESCAPED_UNICODE)
            )
        )
    );
    $texto = rep_llm_llamar(json_encode($payload, JSON_UNESCAPED_UNICODE));
    if ($texto === null) {
        $texto = rep_narrativa_fallback($puntajes, $top, $sesion);
    }

    // Guardar
    $existe_informe = db_query_prep(
        "SELECT sesion_id FROM informes WHERE sesion_id=?",
        'i', array($sesion_id), 'row'
    );
    if ($existe_informe) {
        db_query_prep(
            "UPDATE informes SET narrativa=?, fecha=NOW() WHERE sesion_id=?",
            'si', array($texto, $sesion_id), 'none'
        );
    } else {
        db_query_prep(
            "INSERT INTO informes (sesion_id, narrativa, pdf_path, fecha) VALUES (?,?,?,NOW())",
            'iss', array($sesion_id, $texto, ''), 'id'
        );
    }
    return $texto;
}

/**
 * Devuelve la URL del PDF "imprimible". Para no depender de librerías externas
 * generamos un HTML con @media print y el navegador lo exporta a PDF. Guarda
 * un placeholder en BD para trazabilidad.
 */
function rep_pdf($sesion_id) {
    $sesion = db_query_prep(
        "SELECT token FROM sesiones WHERE id=?", 'i', array($sesion_id), 'row'
    );
    if (!$sesion) return '';
    $url = 'resultado.php?token=' . urlencode($sesion['token']) . '&print=1';
    db_query_prep(
        "UPDATE informes SET pdf_path=? WHERE sesion_id=?",
        'si', array($url, $sesion_id), 'none'
    );
    return $url;
}

<?php
/*
 * config.php
 * Configuración central del Test Vocacional Adaptativo (CAT).
 * NO se permiten clases ni frameworks. Todo es procedural con mysqli.
 *
 * Decisiones documentadas (ver README):
 *  - El PDF del informe se genera como HTML con hoja de estilos "@media print"
 *    y el usuario lo descarga mediante window.print() → Guardar como PDF. Así
 *    no se requieren dependencias externas (fpdf, dompdf, mpdf, etc.).
 *  - El LLM es Anthropic Claude. Si falta API key o falla la llamada se usa
 *    narrativa plantillada por dimensión dominante (ver inc/reporte.php).
 */

// ---------- Base de datos ----------
// En shared hosting (cPanel) MySQL escucha en localhost, no en la IP pública.
// Si el panel indica otra cosa (p.ej. localhost:3307 o 127.0.0.1), ajustar aquí.
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', (int)(getenv('DB_PORT') ?: 3306));
define('DB_USER', getenv('DB_USER') ?: 'vocacional_vocacional');
define('DB_PASS', getenv('DB_PASS') ?: 'aRhGi!.IRIduSQQ5aRhGi!.IRIduSQQ5');
define('DB_NAME', getenv('DB_NAME') ?: 'vocacional_datebase');
define('DB_CHARSET', 'utf8mb4');

// ---------- LLM (Anthropic Claude) ----------
// Si está vacío se activa el fallback plantillado.
define('LLM_API_KEY', getenv('ANTHROPIC_API_KEY') ?: '');
define('LLM_MODEL',   'claude-sonnet-4-6');
define('LLM_URL',     'https://api.anthropic.com/v1/messages');
define('LLM_MAX_TOKENS', 1200);

// ---------- Umbrales del motor CAT ----------
define('CAT_ERROR_MIN',        0.35); // Parada por dimensión: SE(theta) < 0.35
define('CAT_ITEMS_MAX_DIM',    8);    // Máx. ítems por dimensión
define('CAT_ITEMS_MIN_GLOBAL', 24);   // Mínimo global de ítems
define('CAT_ITEMS_MAX_GLOBAL', 60);   // Máximo global de ítems
define('CAT_TOP_INFO_K',       3);    // Aleatorizar entre K de mayor info (exposición)

// ---------- Cuadratura EAP ----------
define('EAP_NODOS', 41);
define('EAP_MIN',  -4.0);
define('EAP_MAX',   4.0);

// ---------- Pesos del matching de carreras ----------
define('MATCH_W_RIASEC', 0.60);
define('MATCH_W_BIGFIVE', 0.25);
define('MATCH_W_VALORES', 0.15);

// ---------- Seguridad ----------
define('CSRF_SECRET', 'cambia-esta-clave-por-una-aleatoria-larga-en-produccion');
define('RATE_LIMIT_WINDOW', 60);     // segundos
// 240 req/min por IP+endpoint. Un test puede tener 60 ítems respondidos a
// 1 por segundo, más un par de recargas accidentales; 40 se quedaba corto.
define('RATE_LIMIT_MAX',    240);

// ---------- Rutas ----------
define('BASE_PATH',      __DIR__);
define('INFORMES_PATH',  __DIR__ . DIRECTORY_SEPARATOR . 'informes');
define('UPLOADS_PATH',   __DIR__ . DIRECTORY_SEPARATOR . 'uploads');

// ---------- Localización / salida ----------
date_default_timezone_set('America/Bogota');
mb_internal_encoding('UTF-8');

// ---------- Sesión PHP (para admin y token CSRF) ----------
if (session_status() === PHP_SESSION_NONE) {
    session_name('TVCAT');
    session_start();
}

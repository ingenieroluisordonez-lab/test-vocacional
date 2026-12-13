<?php
/*
 * admin/exportar.php
 * Exporta resultados (sesiones finalizadas + puntajes + top carrera) a CSV.
 */
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/includes/auth.php';
admin_requerir();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="resultados_' . date('Ymd_His') . '.csv"');
echo "sesion_id;token;nombre;edad;pais;nivel_edu;situacion;fin;R;I;A;S;E;C;O;C_BF;E_BF;A_BF;N;top1;top1_pct\r\n";

$rows = db_fetch_all(
    "SELECT s.id, s.token, s.nombre, s.edad, s.pais, s.nivel_edu, s.situacion, s.fin
       FROM sesiones s
      WHERE s.estado='finalizada'
      ORDER BY s.fin DESC
      LIMIT 10000"
);
foreach ($rows as $s) {
    $p = db_query_prep(
        "SELECT dimension, percentil FROM puntajes WHERE sesion_id=?",
        'i', array((int)$s['id']), 'all'
    );
    $pm = array('R'=>'','I'=>'','A'=>'','S'=>'','E'=>'','C'=>'','O'=>'','C_BF'=>'','E_BF'=>'','A_BF'=>'','N'=>'');
    foreach ($p as $pp) if (array_key_exists($pp['dimension'],$pm)) $pm[$pp['dimension']] = $pp['percentil'];
    $top = db_query_prep(
        "SELECT o.nombre, r.afinidad FROM resultados r JOIN ocupaciones o ON o.id=r.ocupacion_id
          WHERE r.sesion_id=? ORDER BY r.posicion ASC LIMIT 1",
        'i', array((int)$s['id']), 'row'
    );
    $top_n = $top ? $top['nombre'] : '';
    $top_p = $top ? round(((float)$top['afinidad'])*100,1) : '';

    $cols = array($s['id'],$s['token'],$s['nombre'],$s['edad'],$s['pais'],$s['nivel_edu'],$s['situacion'],$s['fin'],
                  $pm['R'],$pm['I'],$pm['A'],$pm['S'],$pm['E'],$pm['C'],
                  $pm['O'],$pm['C_BF'],$pm['E_BF'],$pm['A_BF'],$pm['N'],
                  $top_n, $top_p);
    $cols = array_map(function($v){ return str_replace(array("\r","\n",";"),' ', (string)$v); }, $cols);
    echo implode(';', $cols) . "\r\n";
}

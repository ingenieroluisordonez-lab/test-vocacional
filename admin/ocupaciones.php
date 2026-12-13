<?php
/*
 * admin/ocupaciones.php
 * CRUD de ocupaciones y perfiles RIASEC+BF.
 */
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/includes/layout.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $msg = '<div class="alert alert-danger">CSRF inválido.</div>';
    } else {
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'guardar') {
            $id = (int)($_POST['id'] ?? 0);
            $f  = function($k, $def=0.5) { return max(0.0, min(1.0, (float)($_POST[$k] ?? $def))); };
            $nombre     = trim((string)($_POST['nombre'] ?? ''));
            $descripcion= trim((string)($_POST['descripcion'] ?? ''));
            $nivel_edu  = trim((string)($_POST['nivel_edu'] ?? 'técnico'));
            $emergente  = isset($_POST['emergente']) ? 1 : 0;
            $tendencia  = in_array($_POST['tendencia'] ?? 'media', array('alta','media','baja'), true) ? $_POST['tendencia'] : 'media';
            $activo     = isset($_POST['activo']) ? 1 : 0;
            $r=$f('r'); $i=$f('i'); $a=$f('a'); $s=$f('s'); $e=$f('e'); $c=$f('c');
            $o=$f('o_bf'); $cb=$f('c_bf'); $eb=$f('e_bf'); $ab=$f('a_bf'); $nb=$f('n_bf');
            if ($nombre === '') {
                $msg = '<div class="alert alert-warning">El nombre es obligatorio.</div>';
            } else if ($id > 0) {
                db_query_prep(
                    "UPDATE ocupaciones SET nombre=?, descripcion=?, r=?, i=?, a=?, s=?, e=?, c=?,
                       o_bf=?, c_bf=?, e_bf=?, a_bf=?, n_bf=?, nivel_edu=?, emergente=?, tendencia=?, activo=? WHERE id=?",
                    'ssdddddddddddsisii',
                    array($nombre,$descripcion,$r,$i,$a,$s,$e,$c,$o,$cb,$eb,$ab,$nb,$nivel_edu,$emergente,$tendencia,$activo,$id),
                    'none'
                );
                $msg = '<div class="alert alert-success">Ocupación actualizada.</div>';
            } else {
                db_query_prep(
                    "INSERT INTO ocupaciones (nombre,descripcion,r,i,a,s,e,c,o_bf,c_bf,e_bf,a_bf,n_bf,nivel_edu,emergente,tendencia,activo)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    'ssdddddddddddsisi',
                    array($nombre,$descripcion,$r,$i,$a,$s,$e,$c,$o,$cb,$eb,$ab,$nb,$nivel_edu,$emergente,$tendencia,$activo),
                    'id'
                );
                $msg = '<div class="alert alert-success">Ocupación creada.</div>';
            }
        } elseif ($accion === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            db_query_prep("UPDATE ocupaciones SET activo=1-activo WHERE id=?", 'i', array($id), 'none');
        }
    }
}

$ocs = db_fetch_all("SELECT * FROM ocupaciones ORDER BY nombre LIMIT 500");
$edit = isset($_GET['edit'])
    ? db_query_prep("SELECT * FROM ocupaciones WHERE id=?", 'i', array((int)$_GET['edit']), 'row')
    : null;

layout_header('Ocupaciones');
?>
<h3>Ocupaciones <small class="text-muted">(<?php echo count($ocs); ?>)</small></h3>
<?php echo $msg; ?>

<div class="row">
<div class="col-md-5">
  <div class="card"><div class="card-header"><strong><?php echo $edit?'Editar #'.(int)$edit['id']:'Nueva'; ?></strong></div>
    <div class="card-body">
      <form method="post">
        <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?php echo $edit?(int)$edit['id']:0; ?>">
        <div class="form-group"><label>Nombre</label>
          <input class="form-control" name="nombre" value="<?php echo h($edit['nombre'] ?? ''); ?>" required></div>
        <div class="form-group"><label>Descripción</label>
          <textarea class="form-control" name="descripcion" rows="2"><?php echo h($edit['descripcion'] ?? ''); ?></textarea></div>
        <label>RIASEC (0..1)</label>
        <div class="form-row">
          <?php foreach (array('r','i','a','s','e','c') as $k): ?>
            <div class="form-group col-2"><label><?php echo strtoupper($k); ?></label>
              <input class="form-control" type="number" step="0.01" min="0" max="1" name="<?php echo $k; ?>" value="<?php echo h($edit[$k] ?? '0.5'); ?>"></div>
          <?php endforeach; ?>
        </div>
        <label>Big Five (0..1)</label>
        <div class="form-row">
          <?php foreach (array('o_bf','c_bf','e_bf','a_bf','n_bf') as $k): ?>
            <div class="form-group col"><label><?php echo strtoupper($k); ?></label>
              <input class="form-control" type="number" step="0.01" min="0" max="1" name="<?php echo $k; ?>" value="<?php echo h($edit[$k] ?? '0.5'); ?>"></div>
          <?php endforeach; ?>
        </div>
        <div class="form-row">
          <div class="form-group col-md-4"><label>Nivel edu</label>
            <select class="form-control" name="nivel_edu">
              <?php foreach (array('secundaria','técnico','profesional','posgrado') as $n): ?>
                <option value="<?php echo $n; ?>" <?php echo (($edit['nivel_edu'] ?? '')===$n?'selected':''); ?>><?php echo $n; ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="form-group col-md-4"><label>Tendencia</label>
            <select class="form-control" name="tendencia">
              <?php foreach (array('alta','media','baja') as $n): ?>
                <option value="<?php echo $n; ?>" <?php echo (($edit['tendencia'] ?? 'media')===$n?'selected':''); ?>><?php echo $n; ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="form-group col-md-4 d-flex align-items-end">
            <div class="form-check mr-3"><input class="form-check-input" type="checkbox" name="emergente" id="em" <?php echo !empty($edit['emergente'])?'checked':''; ?>>
              <label class="form-check-label" for="em">Emergente</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="activo" id="ac" <?php echo (!isset($edit['activo']) || $edit['activo'])?'checked':''; ?>>
              <label class="form-check-label" for="ac">Activo</label></div>
          </div>
        </div>
        <button class="btn btn-primary">Guardar</button>
        <?php if ($edit): ?><a class="btn btn-link" href="ocupaciones.php">Cancelar</a><?php endif; ?>
      </form>
    </div>
  </div>
</div>
<div class="col-md-7">
  <div class="card"><div class="card-body p-0">
    <div class="table-responsive" style="max-height:650px">
    <table class="table table-sm mb-0"><thead><tr><th>#</th><th>Nombre</th><th>Nivel</th><th>Em.</th><th>Tend.</th><th>Act</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($ocs as $o): ?>
      <tr>
        <td><?php echo (int)$o['id']; ?></td>
        <td><?php echo h($o['nombre']); ?></td>
        <td><?php echo h($o['nivel_edu']); ?></td>
        <td><?php echo $o['emergente']?'<span class="badge badge-warning">sí</span>':''; ?></td>
        <td><?php echo h($o['tendencia']); ?></td>
        <td><?php echo $o['activo']?'✔':'✘'; ?></td>
        <td><a class="btn btn-xs btn-info" href="?edit=<?php echo (int)$o['id']; ?>">Editar</a>
            <form method="post" class="d-inline">
              <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
              <input type="hidden" name="accion" value="toggle">
              <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
              <button class="btn btn-xs btn-outline-secondary">Toggle</button>
            </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
    </div>
  </div></div>
</div>
</div>
<?php layout_footer();

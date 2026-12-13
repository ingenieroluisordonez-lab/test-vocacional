<?php
/*
 * admin/items.php
 * CRUD de ítems (listar, crear, editar, activar/desactivar).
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
            $id        = (int)($_POST['id'] ?? 0);
            $texto     = trim((string)($_POST['texto'] ?? ''));
            $dimension = trim((string)($_POST['dimension'] ?? ''));
            $tipo      = (string)($_POST['tipo'] ?? 'riasec');
            $rama      = trim((string)($_POST['rama'] ?? '')); if ($rama==='') $rama = null;
            $a         = (float)($_POST['a_param'] ?? 1.2);
            $b1        = (float)($_POST['b1'] ?? -1.5);
            $b2        = (float)($_POST['b2'] ?? -0.5);
            $b3        = (float)($_POST['b3'] ?? 0.5);
            $b4        = (float)($_POST['b4'] ?? 1.5);
            $inv       = isset($_POST['invertido']) ? 1 : 0;
            $act       = isset($_POST['activo']) ? 1 : 0;
            if ($texto === '' || $dimension === '') {
                $msg = '<div class="alert alert-warning">Texto y dimensión son obligatorios.</div>';
            } else if ($id > 0) {
                db_query_prep(
                    "UPDATE items SET texto=?, dimension=?, tipo=?, rama=?, a_param=?, b1=?, b2=?, b3=?, b4=?, invertido=?, activo=? WHERE id=?",
                    'ssssdddddiii',
                    array($texto,$dimension,$tipo,$rama,$a,$b1,$b2,$b3,$b4,$inv,$act,$id),
                    'none'
                );
                $msg = '<div class="alert alert-success">Ítem actualizado.</div>';
            } else {
                db_query_prep(
                    "INSERT INTO items (texto,dimension,tipo,rama,a_param,b1,b2,b3,b4,invertido,activo,provisional)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,1)",
                    'ssssdddddii',
                    array($texto,$dimension,$tipo,$rama,$a,$b1,$b2,$b3,$b4,$inv,$act),
                    'id'
                );
                $msg = '<div class="alert alert-success">Ítem creado.</div>';
            }
        } elseif ($accion === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            db_query_prep("UPDATE items SET activo = 1-activo WHERE id=?", 'i', array($id), 'none');
        }
    }
}

$filtro_tipo = $_GET['tipo'] ?? '';
$where = $filtro_tipo ? "WHERE tipo='" . mysqli_real_escape_string(db_conectar(), $filtro_tipo) . "'" : '';
$items = db_fetch_all("SELECT * FROM items $where ORDER BY tipo, dimension, id LIMIT 500");

$edit = null;
if (isset($_GET['edit'])) {
    $edit = db_query_prep("SELECT * FROM items WHERE id=?", 'i', array((int)$_GET['edit']), 'row');
}

layout_header('Ítems');
?>
<h3>Ítems <small class="text-muted">(<?php echo count($items); ?>)</small></h3>
<?php echo $msg; ?>

<div class="row">
<div class="col-md-5">
  <div class="card"><div class="card-header"><strong><?php echo $edit? 'Editar ítem #'.$edit['id'] : 'Nuevo ítem'; ?></strong></div>
    <div class="card-body">
      <form method="post">
        <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?php echo $edit?(int)$edit['id']:0; ?>">
        <div class="form-group"><label>Texto</label>
          <textarea class="form-control" name="texto" rows="2" required><?php echo h($edit['texto'] ?? ''); ?></textarea></div>
        <div class="form-row">
          <div class="form-group col-md-6"><label>Dimensión</label>
            <input class="form-control" name="dimension" value="<?php echo h($edit['dimension'] ?? ''); ?>" required></div>
          <div class="form-group col-md-6"><label>Tipo</label>
            <select class="form-control" name="tipo">
              <?php foreach (array('riasec','bigfive','valores','rama') as $t): ?>
                <option value="<?php echo $t; ?>" <?php echo (($edit['tipo'] ?? '')===$t?'selected':''); ?>><?php echo $t; ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="form-group col-md-6"><label>Rama (solo tipo rama)</label>
            <input class="form-control" name="rama" value="<?php echo h($edit['rama'] ?? ''); ?>"></div>
          <div class="form-group col-md-6"><label>a (discriminación)</label>
            <input class="form-control" type="number" step="0.01" name="a_param" value="<?php echo h($edit['a_param'] ?? '1.2'); ?>"></div>
          <?php foreach (array('b1','b2','b3','b4') as $i=>$b): ?>
          <div class="form-group col-md-3"><label><?php echo $b; ?></label>
            <input class="form-control" type="number" step="0.01" name="<?php echo $b; ?>" value="<?php echo h($edit[$b] ?? ''); ?>"></div>
          <?php endforeach; ?>
        </div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="invertido" id="inv" <?php echo !empty($edit['invertido'])?'checked':''; ?>>
          <label class="form-check-label" for="inv">Invertido</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="activo" id="act" <?php echo (!isset($edit['activo']) || $edit['activo'])?'checked':''; ?>>
          <label class="form-check-label" for="act">Activo</label></div>
        <button class="btn btn-primary mt-2">Guardar</button>
        <?php if ($edit): ?><a class="btn btn-link" href="items.php">Cancelar</a><?php endif; ?>
      </form>
    </div>
  </div>
</div>

<div class="col-md-7">
  <div class="card"><div class="card-header d-flex justify-content-between">
    <strong>Listado</strong>
    <form class="form-inline" method="get">
      <select name="tipo" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
        <option value="">— todos —</option>
        <?php foreach (array('riasec','bigfive','valores','rama') as $t): ?>
          <option value="<?php echo $t; ?>" <?php echo $filtro_tipo===$t?'selected':''; ?>><?php echo $t; ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="card-body p-0"><div class="table-responsive" style="max-height:600px">
    <table class="table table-sm mb-0"><thead><tr><th>#</th><th>Dim</th><th>Tipo</th><th>Texto</th><th>a</th><th>uso</th><th>Act</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><?php echo (int)$it['id']; ?></td>
        <td><?php echo h($it['dimension']); ?></td>
        <td><?php echo h($it['tipo']); ?></td>
        <td><?php echo h(mb_substr($it['texto'],0,70)); ?><?php if (!empty($it['invertido'])): ?> <span class="badge badge-warning">inv</span><?php endif; ?></td>
        <td><?php echo h($it['a_param']); ?></td>
        <td><?php echo (int)$it['veces_usado']; ?></td>
        <td><?php echo $it['activo']?'✔':'✘'; ?></td>
        <td><a class="btn btn-xs btn-info" href="?edit=<?php echo (int)$it['id']; ?>">Editar</a>
            <form method="post" class="d-inline" onsubmit="return confirm('¿Cambiar estado?')">
              <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
              <input type="hidden" name="accion" value="toggle">
              <input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
              <button class="btn btn-xs btn-outline-secondary">Toggle</button>
            </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
  </div></div></div>
</div>
</div>

<?php layout_footer();

<?php
/*
 * admin/login.php
 * Autenticación de administrador (password_hash + bcrypt).
 */
require_once __DIR__ . '/../inc/db.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $error = 'Token CSRF inválido.';
    } else {
        $u = trim((string)($_POST['usuario'] ?? ''));
        $p = (string)($_POST['pass'] ?? '');
        $row = db_query_prep(
            "SELECT id, pass_hash FROM admins WHERE usuario=?",
            's', array($u), 'row'
        );
        if ($row && password_verify($p, $row['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$row['id'];
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Usuario o contraseña inválidos.';
    }
}
?><!DOCTYPE html>
<html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin · Login</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
</head>
<body class="hold-transition login-page">
<div class="login-box">
  <div class="card card-outline card-primary">
    <div class="card-header text-center"><a href="#" class="h1"><b>TVCAT</b> Admin</a></div>
    <div class="card-body">
      <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
        <div class="input-group mb-3"><input class="form-control" name="usuario" placeholder="Usuario" required></div>
        <div class="input-group mb-3"><input class="form-control" type="password" name="pass" placeholder="Contraseña" required></div>
        <button class="btn btn-primary btn-block">Ingresar</button>
      </form>
      <p class="small text-muted mt-3 mb-0">Credencial inicial: <code>admin / admin123</code> (cambiar en producción).</p>
    </div>
  </div>
</div>
</body></html>

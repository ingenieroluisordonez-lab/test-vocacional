<?php
/*
 * admin/includes/layout.php
 * Encabezado y pie común AdminLTE 3 vía CDN.
 */
require_once __DIR__ . '/auth.php';
admin_requerir();
if (!function_exists('layout_header')) {
function layout_header($titulo) {
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($titulo); ?> · Admin</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
  <nav class="main-header navbar navbar-expand navbar-white navbar-light">
    <ul class="navbar-nav">
      <li class="nav-item"><a class="nav-link" data-widget="pushmenu" href="#"><i class="fas fa-bars"></i></a></li>
    </ul>
    <ul class="navbar-nav ml-auto">
      <li class="nav-item"><a class="nav-link" href="logout.php"><i class="fas fa-sign-out-alt"></i> Salir</a></li>
    </ul>
  </nav>
  <aside class="main-sidebar sidebar-dark-primary elevation-4">
    <a href="dashboard.php" class="brand-link"><span class="brand-text font-weight-light">TVCAT · Admin</span></a>
    <div class="sidebar">
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" role="menu">
          <li class="nav-item"><a href="dashboard.php"   class="nav-link"><i class="nav-icon fas fa-chart-line"></i><p>Dashboard</p></a></li>
          <li class="nav-item"><a href="items.php"       class="nav-link"><i class="nav-icon fas fa-list-check"></i><p>Ítems</p></a></li>
          <li class="nav-item"><a href="ocupaciones.php" class="nav-link"><i class="nav-icon fas fa-briefcase"></i><p>Ocupaciones</p></a></li>
          <li class="nav-item"><a href="calibrar.php"    class="nav-link"><i class="nav-icon fas fa-wrench"></i><p>Recalibración</p></a></li>
          <li class="nav-item"><a href="exportar.php"    class="nav-link"><i class="nav-icon fas fa-file-csv"></i><p>Exportar CSV</p></a></li>
        </ul>
      </nav>
    </div>
  </aside>
  <div class="content-wrapper p-3">
<?php
}
function layout_footer() {
?>
  </div>
  <footer class="main-footer small">Test Vocacional Adaptativo · <?php echo date('Y'); ?></footer>
</div>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/js/adminlte.min.js"></script>
</body></html>
<?php
}
}

<?php
/*
 * admin/includes/auth.php
 * Verifica sesión activa de admin. Si no hay, redirige a login.php.
 */
require_once __DIR__ . '/../../inc/db.php';

function admin_actual() {
    return isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : 0;
}
function admin_requerir() {
    if (!admin_actual()) {
        header('Location: login.php');
        exit;
    }
}

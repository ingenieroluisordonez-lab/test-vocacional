<?php
require_once __DIR__ . '/../inc/db.php';
$_SESSION = array();
session_destroy();
header('Location: login.php');

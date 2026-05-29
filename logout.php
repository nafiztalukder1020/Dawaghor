<?php
// logout.php
require_once 'includes/db.php';
require_once 'includes/functions.php';
session_destroy();
setcookie('remember_token', '', time() - 3600, '/');
header('Location: ' . SITE_URL . '/login.php');
exit;

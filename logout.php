<?php
require_once 'config/config.php';

requirePostRequest();
requireCsrfToken();
clearAuthenticatedSession();

// Redirect ke halaman login
header('Location: login.php');
exit();
?>

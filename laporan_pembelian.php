<?php
require_once 'config/config.php';
requireLogin();
header('Location: laporan.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit();

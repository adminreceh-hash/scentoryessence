<?php
// Aliasing barang.php to material.php for IR Parfum
require_once 'config/config.php';
requireLogin();
header('Location: material.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit();

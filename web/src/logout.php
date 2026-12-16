<?php
require_once '/var/www/app/auth.php';
$_SESSION = [];
session_destroy();
header('Location: login.php');

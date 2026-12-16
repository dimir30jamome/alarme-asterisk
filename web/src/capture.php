<?php
// Sert une image de /data/captures, seulement aux utilisateurs connectés
require_once '/var/www/app/auth.php';
exiger_connexion();

$f = basename($_GET['f'] ?? '');
$chemin = '/data/captures/' . $f;
if (!preg_match('/^[\w.-]+\.(jpg|jpeg|png)$/i', $f) || !is_file($chemin)) {
    http_response_code(404);
    exit('Image introuvable');
}
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($chemin);

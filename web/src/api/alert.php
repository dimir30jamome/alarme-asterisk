<?php
// Appelé par Motion (on_event.sh) quand un mouvement est détecté
require_once '/var/www/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(env('ALERT_TOKEN'), (string)($_POST['token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['erreur' => 'jeton invalide']);
    exit;
}

ignore_user_abort(true);
set_time_limit(170);

$camera = mb_substr(trim($_POST['camera'] ?? 'Camera'), 0, 100);
$evenement = (int)($_POST['event'] ?? 0);

echo json_encode(declencher_alerte($camera, $evenement, 'motion'), JSON_UNESCAPED_UNICODE);

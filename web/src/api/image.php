<?php
// Appelé par Motion (on_picture.sh) : rattache l'image à l'alerte de l'événement
require_once '/var/www/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(env('ALERT_TOKEN'), (string)($_POST['token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['erreur' => 'jeton invalide']);
    exit;
}

$image = basename((string)($_POST['image'] ?? ''));
$evenement = (int)($_POST['event'] ?? 0);

$st = db()->prepare("UPDATE alertes SET image = :img
                     WHERE id = (SELECT id FROM (SELECT id FROM alertes
                                 WHERE evenement = :evt AND source = 'motion' AND image IS NULL
                                   AND cree_le >= :depuis ORDER BY id DESC LIMIT 1) t)");
$st->execute(['img' => $image, 'evt' => $evenement, 'depuis' => date('Y-m-d H:i:s', time() - 600)]);

echo json_encode(['ok' => $st->rowCount() > 0]);

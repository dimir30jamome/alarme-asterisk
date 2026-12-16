<?php
// Sessions, connexion et protection CSRF pour les pages du site
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function utilisateur(): ?array
{
    return $_SESSION['user'] ?? null;
}

function exiger_connexion(): array
{
    $u = utilisateur();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function jeton_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function verifier_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Requête invalide (CSRF).');
    }
}

function entete(string $titre, string $actif = ''): void
{
    $u = utilisateur();
    $liens = ['index.php' => 'Tableau de bord', 'alertes.php' => 'Historique'];
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . h($titre) . ' · Alarme</title>'
       . '<link rel="stylesheet" href="assets/style.css"></head><body>';
    if ($u) {
        echo '<header class="barre"><a class="logo" href="index.php"><span class="point"></span>Alarme</a><nav>';
        foreach ($liens as $href => $txt) {
            echo '<a href="' . $href . '"' . ($actif === $href ? ' class="actif"' : '') . '>' . $txt . '</a>';
        }
        echo '</nav><span class="moi">' . h($u['nom'] ?: $u['login'])
           . ' · <a href="logout.php">Déconnexion</a></span></header>';
    }
    echo '<main>';
}

function pied(): void
{
    echo '</main></body></html>';
}

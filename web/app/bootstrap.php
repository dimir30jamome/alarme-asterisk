<?php
// Chargé par toutes les pages, l'API et les commandes
declare(strict_types=1);

require_once '/var/www/vendor/autoload.php';

date_default_timezone_set(getenv('TZ') ?: 'Africa/Dakar');

function env(string $cle, string $defaut = ''): string
{
    $v = getenv($cle);
    return ($v === false || $v === '') ? $defaut : trim($v);
}

/** Liste "a,b , c" -> ['a','b','c'] */
function env_liste(string $cle): array
{
    return array_values(array_filter(array_map('trim', explode(',', env($cle)))));
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=mysql;dbname=' . env('MYSQL_DATABASE', 'alarme') . ';charset=utf8mb4',
            env('MYSQL_USER', 'alarme'),
            env('MYSQL_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }
    return $pdo;
}

function maintenant(): string
{
    return date('Y-m-d H:i:s');
}

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

require_once __DIR__ . '/ami.php';
require_once __DIR__ . '/notify.php';

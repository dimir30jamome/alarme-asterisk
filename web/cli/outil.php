<?php
// Outil en ligne de commande, appelé par ./alarme.sh (ne pas lancer depuis le web)
// Usage : php /var/www/cli/outil.php <commande> [arguments]
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once '/var/www/app/bootstrap.php';

$cmd = $argv[1] ?? 'aide';
$args = array_slice($argv, 2);

function sortir(string $msg, int $code = 0): never
{
    fwrite($code ? STDERR : STDOUT, $msg . PHP_EOL);
    exit($code);
}

function lire_mdp(): string
{
    $mdp = trim((string)stream_get_contents(STDIN));
    if (strlen($mdp) < 6) {
        sortir('Mot de passe trop court (6 caractères minimum).', 1);
    }
    return $mdp;
}

try {
    switch ($cmd) {
        case 'add-user':
            $login = $args[0] ?? '';
            if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $login)) {
                sortir('Identifiant invalide (3 à 50 caractères : lettres, chiffres, . _ -).', 1);
            }
            $nom = $args[1] ?? $login;
            $role = in_array($args[2] ?? '', ['admin', 'lecteur'], true) ? $args[2] : 'admin';
            $mdp = lire_mdp();
            $st = db()->prepare('SELECT COUNT(*) FROM utilisateurs WHERE login = ?');
            $st->execute([$login]);
            if ($st->fetchColumn() > 0) {
                sortir("Le compte « $login » existe déjà. Pour changer son mot de passe : ./alarme.sh passwd $login", 1);
            }
            db()->prepare('INSERT INTO utilisateurs (login, nom, mot_de_passe, role, cree_le) VALUES (?, ?, ?, ?, ?)')
                ->execute([$login, $nom, password_hash($mdp, PASSWORD_DEFAULT), $role, maintenant()]);
            sortir("✔ Compte web « $login » créé ($role).");

        case 'passwd':
            $login = $args[0] ?? '';
            $mdp = lire_mdp();
            $st = db()->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE login = ?');
            $st->execute([password_hash($mdp, PASSWORD_DEFAULT), $login]);
            sortir($st->rowCount() ? "✔ Mot de passe de « $login » changé." : "Compte « $login » introuvable.", $st->rowCount() ? 0 : 1);

        case 'del-user':
            $st = db()->prepare('DELETE FROM utilisateurs WHERE login = ?');
            $st->execute([$args[0] ?? '']);
            sortir($st->rowCount() ? '✔ Compte supprimé.' : 'Compte introuvable.', $st->rowCount() ? 0 : 1);

        case 'list-users':
            $rows = db()->query('SELECT login, nom, role, cree_le, derniere_connexion FROM utilisateurs ORDER BY login')->fetchAll();
            if (!$rows) {
                sortir('Aucun compte. Créez-en un : ./alarme.sh add-user admin');
            }
            printf("%-20s %-25s %-8s %-20s %s\n", 'LOGIN', 'NOM', 'ROLE', 'CRÉÉ LE', 'DERNIÈRE CONNEXION');
            foreach ($rows as $r) {
                printf("%-20s %-25s %-8s %-20s %s\n", $r['login'], $r['nom'], $r['role'], $r['cree_le'], $r['derniere_connexion'] ?? '-');
            }
            exit(0);

        case 'test-alert':
            echo "Déclenchement d'une alerte de test (jusqu'à 45 s si l'appel sonne)...\n";
            $a = declencher_alerte('Test console', 0, 'test');
            echo "Alerte #{$a['id']}\n  Appel  : {$a['appel_statut']}\n  SMS    : {$a['sms_statut']}\n  E-mail : {$a['email_statut']}\n";
            sortir("Détails :\n  " . str_replace("\n", "\n  ", (string)$a['details']));

        case 'test-call':
            $poste = $args[0] ?? (env_liste('CALL_TARGETS')[0] ?? '1001');
            echo "Appel du poste $poste (décrochez le softphone)...\n";
            $r = ami_appeler($poste, 0);
            sortir(($r['ok'] ? '✔ ' : '✘ ') . $r['message'], $r['ok'] ? 0 : 1);

        case 'test-sms':
            if (!empty($args[0])) {
                putenv('SMS_TARGETS=' . $args[0]);
            }
            [$s, $d] = envoyer_sms('Test du systeme d\'alarme : les SMS fonctionnent.');
            sortir(($s === 'ok' ? '✔ ' : '✘ ') . $d, $s === 'ok' ? 0 : 1);

        case 'test-mail':
            [$s, $d] = envoyer_email('Test du système d\'alarme', "Si vous lisez ceci, l'envoi d'e-mails fonctionne.");
            sortir(($s === 'ok' ? '✔ ' : '✘ ') . $d, $s === 'ok' ? 0 : 1);

        case 'stats':
            $r = db()->query("SELECT COUNT(*) total,
                                SUM(cree_le >= CURDATE()) aujourdhui,
                                SUM(cree_le >= CURDATE() - INTERVAL 6 DAY) semaine
                              FROM alertes WHERE source = 'motion'")->fetch();
            sortir(sprintf("Alertes : %d au total · %d aujourd'hui · %d sur 7 jours (%.1f / jour)",
                $r['total'], $r['aujourdhui'], $r['semaine'], $r['semaine'] / 7));

        case 'db-check':
            db()->query('SELECT 1');
            sortir('✔ Base de données joignable.');

        default:
            sortir("Commandes : add-user, passwd, del-user, list-users, test-alert, test-call, test-sms, test-mail, stats, db-check");
    }
} catch (Throwable $e) {
    sortir('Erreur : ' . $e->getMessage(), 1);
}

<?php
// Envoi des notifications : SMS (gammu), e-mail (PHPMailer), appel (Asterisk)
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function message_alerte(int $id, string $camera, string $date): string
{
    return "ALERTE #$id : mouvement detecte par la camera $camera le " . date('d/m/Y a H:i:s', strtotime($date));
}

/** SMS via gammu. Retourne [statut, détail] */
function envoyer_sms(string $texte): array
{
    if (env('GSM_ENABLED', '0') !== '1') {
        return ['desactive', 'SMS désactivés (GSM_ENABLED=0)'];
    }
    $numeros = env_liste('SMS_TARGETS');
    if (!$numeros) {
        return ['echec', 'Aucun numéro dans SMS_TARGETS'];
    }
    $erreurs = [];
    foreach ($numeros as $num) {
        $cmd = 'gammu -c /etc/gammurc sendsms TEXT ' . escapeshellarg($num)
             . ' -text ' . escapeshellarg(mb_substr($texte, 0, 160)) . ' 2>&1';
        exec($cmd, $sortie, $code);
        if ($code !== 0) {
            $erreurs[] = "$num : " . trim(implode(' ', array_slice($sortie, -2)));
        }
        $sortie = [];
    }
    return $erreurs ? ['echec', implode(' | ', $erreurs)] : ['ok', count($numeros) . ' SMS envoyé(s)'];
}

/** E-mail via SMTP. Retourne [statut, détail] */
function envoyer_email(string $sujet, string $texte, ?string $image = null): array
{
    $dest = env_liste('MAIL_TO');
    if (!$dest || env('SMTP_USER') === '' || str_contains(env('SMTP_USER'), 'votre.adresse')) {
        return ['desactive', 'SMTP non configuré dans .env'];
    }
    try {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = env('SMTP_HOST', 'smtp.gmail.com');
        $m->Port = (int)env('SMTP_PORT', '587');
        $m->SMTPAuth = true;
        $m->Username = env('SMTP_USER');
        $m->Password = str_replace(' ', '', env('SMTP_PASS'));
        $m->SMTPSecure = $m->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $m->Timeout = 20;
        $m->CharSet = 'UTF-8';
        $m->setFrom(env('MAIL_FROM', env('SMTP_USER')), 'Alarme');
        foreach ($dest as $d) {
            $m->addAddress($d);
        }
        $m->Subject = $sujet;
        $m->Body = $texte;
        if ($image && is_file($image)) {
            $m->addAttachment($image);
        }
        $m->send();
        return ['ok', 'Envoyé à ' . implode(', ', $dest)];
    } catch (Throwable $e) {
        return ['echec', 'E-mail : ' . $e->getMessage()];
    }
}

/** Appel de tous les postes de CALL_TARGETS. Retourne [statut, détail] */
function lancer_appels(int $alerteId): array
{
    $postes = env_liste('CALL_TARGETS');
    if (!$postes) {
        return ['desactive', 'Aucun poste dans CALL_TARGETS'];
    }
    $unOk = false;
    $details = [];
    foreach ($postes as $p) {
        $r = ami_appeler($p, $alerteId);
        $unOk = $unOk || $r['ok'];
        $details[] = "$p : " . $r['message'];
    }
    return [$unOk ? 'ok' : 'echec', implode(' | ', $details)];
}

function maj_alerte(int $id, array $champs): void
{
    $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($champs)));
    $champs['id'] = $id;
    db()->prepare("UPDATE alertes SET $set WHERE id = :id")->execute($champs);
}

/**
 * Crée une alerte et envoie les notifications (sauf pendant le délai anti-rafale).
 * Retourne la ligne de l'alerte.
 */
function declencher_alerte(string $camera, int $evenement, string $source = 'motion'): array
{
    $pdo = db();
    $date = maintenant();

    // Anti-rafale : une notification au maximum toutes les ALERT_COOLDOWN secondes
    $delai = (int)env('ALERT_COOLDOWN', '60');
    $st = $pdo->prepare("SELECT COUNT(*) FROM alertes
                         WHERE cree_le >= :depuis AND appel_statut <> 'ignore' AND source = :src");
    $st->execute(['depuis' => date('Y-m-d H:i:s', time() - $delai), 'src' => $source]);
    $ignorer = $source === 'motion' && (int)$st->fetchColumn() > 0;

    $pdo->prepare("INSERT INTO alertes (cree_le, camera, evenement, source, appel_statut, sms_statut, email_statut, details)
                   VALUES (:d, :c, :e, :s, :st, :st2, :st3, :det)")
        ->execute([
            'd' => $date, 'c' => $camera, 'e' => $evenement, 's' => $source,
            'st' => $ignorer ? 'ignore' : 'en_cours',
            'st2' => $ignorer ? 'ignore' : 'en_cours',
            'st3' => $ignorer ? 'ignore' : 'en_cours',
            'det' => $ignorer ? "Notifications non envoyées : alerte précédente il y a moins de {$delai}s" : null,
        ]);
    $id = (int)$pdo->lastInsertId();

    if (!$ignorer) {
        $texte = message_alerte($id, $camera, $date);
        $details = [];

        [$s, $d] = envoyer_sms($texte);
        maj_alerte($id, ['sms_statut' => $s]);
        $details[] = "SMS : $d";

        [$s, $d] = envoyer_email("ALERTE #$id - Mouvement détecté ($camera)",
            $texte . "\n\nVoir le tableau de bord pour l'image et les statistiques.");
        maj_alerte($id, ['email_statut' => $s]);
        $details[] = "E-mail : $d";

        [$s, $d] = lancer_appels($id);
        maj_alerte($id, ['appel_statut' => $s, 'details' => implode("\n", array_merge($details, ["Appel : $d"]))]);
    }

    $st = $pdo->prepare('SELECT * FROM alertes WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

<?php
// Client AMI (Asterisk Manager Interface) minimal pour lancer un appel
declare(strict_types=1);

/**
 * Appelle un poste SIP et attend la réponse (décroché ou non).
 * Retourne ['ok' => bool, 'message' => string]
 */
function ami_appeler(string $poste, int $alerteId, int $attente = 35): array
{
    $hote = env('AMI_HOST', 'host.docker.internal');
    $port = (int)env('AMI_PORT', '5038');

    $sock = @fsockopen($hote, $port, $errno, $errstr, 5);
    if (!$sock) {
        return ['ok' => false, 'message' => "Connexion AMI impossible ($hote:$port) : $errstr"];
    }
    stream_set_timeout($sock, 5);

    $envoyer = function (array $champs) use ($sock): void {
        $txt = '';
        foreach ($champs as $k => $v) {
            $txt .= "$k: $v\r\n";
        }
        fwrite($sock, $txt . "\r\n");
    };

    // Lit un bloc "Clé: valeur" terminé par une ligne vide
    $lireBloc = function () use ($sock): ?array {
        $bloc = [];
        while (($ligne = fgets($sock)) !== false) {
            $ligne = rtrim($ligne, "\r\n");
            if ($ligne === '') {
                if ($bloc) {
                    return $bloc;
                }
                continue;
            }
            $pos = strpos($ligne, ':');
            if ($pos !== false) {
                $bloc[substr($ligne, 0, $pos)] = trim(substr($ligne, $pos + 1));
            }
        }
        return $bloc ?: null;
    };

    fgets($sock); // bannière "Asterisk Call Manager/x.y"

    $envoyer([
        'Action'   => 'Login',
        'Username' => env('AMI_USER', 'alarme'),
        'Secret'   => env('AMI_SECRET'),
        'Events'   => 'call',
    ]);
    $rep = $lireBloc();
    if (($rep['Response'] ?? '') !== 'Success') {
        fclose($sock);
        return ['ok' => false, 'message' => 'Login AMI refusé : ' . ($rep['Message'] ?? 'pas de réponse')];
    }

    $actionId = 'alarme-' . $alerteId . '-' . $poste . '-' . mt_rand(1000, 9999);
    $envoyer([
        'Action'   => 'Originate',
        'ActionID' => $actionId,
        'Channel'  => 'PJSIP/' . $poste,
        'Context'  => 'alarme',
        'Exten'    => 's',
        'Priority' => '1',
        'CallerID' => '"ALARME" <9999>',
        'Timeout'  => (string)($attente * 1000),
        'Variable' => 'ALERTE_ID=' . $alerteId,
        'Async'    => 'true',
    ]);

    // Attendre l'événement OriginateResponse correspondant
    $fin = time() + $attente + 10;
    $resultat = ['ok' => false, 'message' => 'Pas de réponse d\'Asterisk'];
    stream_set_timeout($sock, 2);
    while (time() < $fin) {
        $bloc = $lireBloc();
        if ($bloc === null) {
            $meta = stream_get_meta_data($sock);
            if ($meta['eof']) {
                break;
            }
            continue;
        }
        if (($bloc['Response'] ?? '') === 'Error' && ($bloc['ActionID'] ?? '') === $actionId) {
            $resultat = ['ok' => false, 'message' => 'Originate refusé : ' . ($bloc['Message'] ?? '')];
            break;
        }
        if (($bloc['Event'] ?? '') === 'OriginateResponse' && ($bloc['ActionID'] ?? '') === $actionId) {
            $ok = ($bloc['Response'] ?? '') === 'Success';
            $raisons = ['0' => 'poste introuvable / non connecté', '1' => 'raccroché', '3' => 'sonne sans réponse',
                        '4' => 'décroché', '5' => 'occupé', '8' => 'poste injoignable'];
            $r = $bloc['Reason'] ?? '';
            $resultat = ['ok' => $ok, 'message' => $ok ? 'décroché' : ($raisons[$r] ?? "échec (code $r)")];
            break;
        }
    }

    $envoyer(['Action' => 'Logoff']);
    fclose($sock);
    return $resultat;
}

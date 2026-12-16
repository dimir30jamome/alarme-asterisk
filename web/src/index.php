<?php
require_once '/var/www/app/auth.php';
$moi = exiger_connexion();
$pdo = db();

// ---------- Bouton "Tester l'alarme" ----------
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    verifier_csrf();
    if ($moi['role'] !== 'admin') {
        http_response_code(403);
        exit('Réservé aux comptes admin.');
    }
    set_time_limit(170);
    $a = declencher_alerte('Test manuel', 0, 'test');
    $flash = "Alerte de test #{$a['id']} : appel {$a['appel_statut']}, SMS {$a['sms_statut']}, e-mail {$a['email_statut']}.";
}

// ---------- Période ----------
$jours = (int)($_GET['j'] ?? 30);
if (!in_array($jours, [7, 30, 90, 365], true)) {
    $jours = 30;
}
$debut = date('Y-m-d 00:00:00', strtotime('-' . ($jours - 1) . ' days'));
$p = ['d' => $debut];
$filtre = "source = 'motion' AND cree_le >= :d";

$st = $pdo->prepare("SELECT COUNT(*) FROM alertes WHERE $filtre");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM alertes WHERE source = 'motion' AND cree_le >= :d");
$st->execute(['d' => date('Y-m-d 00:00:00')]);
$aujourdhui = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM alertes WHERE source = 'motion' AND cree_le >= :d AND cree_le < :f");
$st->execute(['d' => date('Y-m-d 00:00:00', strtotime('-' . (2 * $jours - 1) . ' days')), 'f' => $debut]);
$precedent = (int)$st->fetchColumn();

$parJour = $total / $jours;
$st = $pdo->prepare("SELECT SUM(appel_statut <> 'ignore') FROM alertes WHERE $filtre");
$st->execute($p);
$notifiees = (int)$st->fetchColumn();

// Alertes par jour
$serieJours = [];
for ($i = $jours - 1; $i >= 0; $i--) {
    $serieJours[date('Y-m-d', strtotime("-$i days"))] = 0;
}
$st = $pdo->prepare("SELECT DATE(cree_le) j, COUNT(*) n FROM alertes WHERE $filtre GROUP BY j");
$st->execute($p);
foreach ($st as $r) {
    $serieJours[$r['j']] = (int)$r['n'];
}

// Alertes par heure
$serieHeures = array_fill(0, 24, 0);
$st = $pdo->prepare("SELECT HOUR(cree_le) h, COUNT(*) n FROM alertes WHERE $filtre GROUP BY h");
$st->execute($p);
foreach ($st as $r) {
    $serieHeures[(int)$r['h']] = (int)$r['n'];
}
$heurePic = $total ? array_search(max($serieHeures), $serieHeures) : null;

// Réussite par canal (hors "ignore" et "desactive")
$canaux = [];
foreach (['appel_statut' => 'Appel', 'sms_statut' => 'SMS', 'email_statut' => 'E-mail'] as $col => $nom) {
    $st = $pdo->prepare("SELECT SUM($col = 'ok') ok, SUM($col = 'echec') ko, SUM($col = 'desactive') off
                         FROM alertes WHERE $filtre");
    $st->execute($p);
    $r = $st->fetch();
    $ok = (int)$r['ok'];
    $ko = (int)$r['ko'];
    $canaux[] = ['nom' => $nom, 'ok' => $ok, 'ko' => $ko, 'off' => (int)$r['off'],
                 'taux' => ($ok + $ko) ? round(100 * $ok / ($ok + $ko)) : null];
}

// Dernières alertes (tests compris)
$dernieres = $pdo->query('SELECT * FROM alertes ORDER BY id DESC LIMIT 8')->fetchAll();

$tendance = $precedent ? round(100 * ($total - $precedent) / $precedent) : null;

function pastille(string $s): string
{
    $txt = ['ok' => 'OK', 'echec' => 'Échec', 'desactive' => 'Désactivé', 'ignore' => 'Ignoré', 'en_cours' => 'En cours'][$s] ?? $s;
    return '<span class="pastille ' . h($s) . '">' . $txt . '</span>';
}

entete('Tableau de bord', 'index.php');
?>
<section class="tete">
  <div>
    <h1><?= $total ?> alerte<?= $total > 1 ? 's' : '' ?> sur <?= $jours ?> jours</h1>
    <p class="sous">
      Soit <?= number_format($parJour, 1, ',', ' ') ?> alerte(s) par jour en moyenne
      <?php if ($heurePic !== null): ?> · pic d'activité vers <?= $heurePic ?> h<?php endif; ?>
    </p>
  </div>
  <form method="get" class="periode">
    <?php foreach ([7, 30, 90, 365] as $j): ?>
      <button name="j" value="<?= $j ?>" class="<?= $j === $jours ? 'actif' : '' ?>"><?= $j ?> j</button>
    <?php endforeach; ?>
  </form>
</section>

<?php if ($flash): ?><p class="flash"><?= h($flash) ?></p><?php endif; ?>

<section class="chiffres">
  <div><span class="val"><?= $aujourdhui ?></span><span class="lib">aujourd'hui</span></div>
  <div><span class="val"><?= $total ?></span><span class="lib">sur la période
    <?php if ($tendance !== null): ?><em class="<?= $tendance > 0 ? 'hausse' : 'baisse' ?>"><?= $tendance > 0 ? '+' : '' ?><?= $tendance ?> % vs période précédente</em><?php endif; ?></span></div>
  <div><span class="val"><?= number_format($parJour, 1, ',', ' ') ?></span><span class="lib">taux d'alerte (alertes / jour)</span></div>
  <div><span class="val"><?= $total ? round(100 * $notifiees / $total) : 0 ?> %</span><span class="lib">des détections notifiées (le reste : anti-rafale)</span></div>
</section>

<section class="grille">
  <article class="bloc large">
    <h2>Alertes par jour</h2>
    <div class="graphe"><canvas id="gJours"></canvas></div>
  </article>
  <article class="bloc">
    <h2>Heures des détections</h2>
    <div class="graphe"><canvas id="gHeures"></canvas></div>
  </article>
  <article class="bloc">
    <h2>Réussite des notifications</h2>
    <?php foreach ($canaux as $c): ?>
      <div class="canal">
        <div class="canal-tete"><strong><?= $c['nom'] ?></strong>
          <span><?= $c['taux'] === null ? 'aucun envoi' : $c['taux'] . ' % réussis' ?></span></div>
        <div class="jauge"><span style="width:<?= (int)($c['taux'] ?? 0) ?>%"></span></div>
        <small><?= $c['ok'] ?> OK · <?= $c['ko'] ?> échec(s)<?= $c['off'] ? ' · ' . $c['off'] . ' désactivé(s)' : '' ?></small>
      </div>
    <?php endforeach; ?>
  </article>
  <article class="bloc">
    <h2>Caméra en direct</h2>
    <a id="lienFlux" class="flux" target="_blank" rel="noopener">Ouvrir le flux vidéo (port <?= h(env('STREAM_PORT', '8081')) ?>)</a>
    <?php if ($moi['role'] === 'admin'): ?>
    <form method="post" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Test en cours (jusqu\'à 45 s)…'">
      <input type="hidden" name="csrf" value="<?= jeton_csrf() ?>">
      <input type="hidden" name="action" value="test">
      <button class="danger">Tester l'alarme (appel + SMS + e-mail)</button>
    </form>
    <?php endif; ?>
    <p class="note">Les tests apparaissent dans l'historique mais ne comptent pas dans les statistiques.</p>
  </article>
</section>

<section class="bloc">
  <h2>Dernières alertes <a class="petit" href="alertes.php">tout voir</a></h2>
  <?php if (!$dernieres): ?>
    <p class="vide">Aucune alerte pour l'instant. Passez la main devant la caméra ou cliquez sur « Tester l'alarme ».</p>
  <?php else: ?>
  <div class="scroll"><table>
    <thead><tr><th>#</th><th>Date</th><th>Caméra</th><th>Image</th><th>Appel</th><th>SMS</th><th>E-mail</th></tr></thead>
    <tbody>
    <?php foreach ($dernieres as $a): ?>
      <tr>
        <td><?= $a['id'] ?></td>
        <td><?= date('d/m H:i:s', strtotime($a['cree_le'])) ?></td>
        <td><?= h($a['camera']) ?><?= $a['source'] === 'test' ? ' <small>(test)</small>' : '' ?></td>
        <td><?php if ($a['image']): ?><a href="capture.php?f=<?= urlencode($a['image']) ?>" target="_blank"><img class="mini" src="capture.php?f=<?= urlencode($a['image']) ?>" alt="Capture"></a><?php else: ?>–<?php endif; ?></td>
        <td><?= pastille($a['appel_statut']) ?></td>
        <td><?= pastille($a['sms_statut']) ?></td>
        <td><?= pastille($a['email_statut']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
<script>
{
  const jours = <?= json_encode(array_map(fn($d) => date('d/m', strtotime($d)), array_keys($serieJours))) ?>;
  const nJours = <?= json_encode(array_values($serieJours)) ?>;
  const nHeures = <?= json_encode($serieHeures) ?>;
  document.getElementById('lienFlux').href = location.protocol + '//' + location.hostname + ':<?= (int)env('STREAM_PORT', '8081') ?>';

  if (window.Chart) {
    const css = getComputedStyle(document.documentElement);
    const rouge = css.getPropertyValue('--accent').trim() || '#d62f2f';
    const encre = css.getPropertyValue('--doux').trim() || '#666';
    Chart.defaults.color = encre;
    Chart.defaults.font.family = 'system-ui, sans-serif';
    const opts = {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } }
    };
    new Chart(document.getElementById('gJours'), {
      type: 'bar',
      data: { labels: jours, datasets: [{ label: 'Alertes', data: nJours, backgroundColor: rouge, borderRadius: 3 }] },
      options: opts
    });
    new Chart(document.getElementById('gHeures'), {
      type: 'bar',
      data: { labels: nHeures.map((_, h) => h + 'h'), datasets: [{ label: 'Alertes', data: nHeures, backgroundColor: '#3a4a5c', borderRadius: 3 }] },
      options: opts
    });
  }
}
</script>
<?php pied();

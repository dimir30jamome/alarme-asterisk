<?php
require_once '/var/www/app/auth.php';
exiger_connexion();
$pdo = db();

$du = $_GET['du'] ?? date('Y-m-d', strtotime('-30 days'));
$au = $_GET['au'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $du)) { $du = date('Y-m-d', strtotime('-30 days')); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $au)) { $au = date('Y-m-d'); }
$avecTests = !empty($_GET['tests']);

$where = 'cree_le >= :du AND cree_le < :au' . ($avecTests ? '' : " AND source = 'motion'");
$params = ['du' => "$du 00:00:00", 'au' => date('Y-m-d 00:00:00', strtotime("$au +1 day"))];

$st = $pdo->prepare("SELECT COUNT(*) FROM alertes WHERE $where");
$st->execute($params);
$nb = (int)$st->fetchColumn();

$parPage = 25;
$pages = max(1, (int)ceil($nb / $parPage));
$page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$st = $pdo->prepare("SELECT * FROM alertes WHERE $where ORDER BY id DESC LIMIT $parPage OFFSET " . (($page - 1) * $parPage));
$st->execute($params);
$lignes = $st->fetchAll();

function pastille(string $s): string
{
    $txt = ['ok' => 'OK', 'echec' => 'Échec', 'desactive' => 'Désactivé', 'ignore' => 'Ignoré', 'en_cours' => 'En cours'][$s] ?? $s;
    return '<span class="pastille ' . h($s) . '">' . $txt . '</span>';
}
$q = fn(array $plus) => '?' . http_build_query(array_merge(['du' => $du, 'au' => $au, 'tests' => $avecTests ? 1 : null], $plus));

entete('Historique', 'alertes.php');
?>
<section class="tete">
  <div><h1>Historique des alertes</h1><p class="sous"><?= $nb ?> alerte(s) du <?= date('d/m/Y', strtotime($du)) ?> au <?= date('d/m/Y', strtotime($au)) ?></p></div>
  <form method="get" class="filtres">
    <label>Du <input type="date" name="du" value="<?= h($du) ?>"></label>
    <label>Au <input type="date" name="au" value="<?= h($au) ?>"></label>
    <label class="case"><input type="checkbox" name="tests" value="1" <?= $avecTests ? 'checked' : '' ?>> inclure les tests</label>
    <button>Filtrer</button>
  </form>
</section>

<section class="bloc">
<?php if (!$lignes): ?>
  <p class="vide">Aucune alerte sur cette période.</p>
<?php else: ?>
  <div class="scroll"><table>
    <thead><tr><th>#</th><th>Date</th><th>Caméra</th><th>Image</th><th>Appel</th><th>SMS</th><th>E-mail</th><th>Détails</th></tr></thead>
    <tbody>
    <?php foreach ($lignes as $a): ?>
      <tr>
        <td><?= $a['id'] ?></td>
        <td><?= date('d/m/Y H:i:s', strtotime($a['cree_le'])) ?></td>
        <td><?= h($a['camera']) ?><?= $a['source'] === 'test' ? ' <small>(test)</small>' : '' ?></td>
        <td><?php if ($a['image']): ?><a href="capture.php?f=<?= urlencode($a['image']) ?>" target="_blank"><img class="mini" src="capture.php?f=<?= urlencode($a['image']) ?>" alt="Capture"></a><?php else: ?>–<?php endif; ?></td>
        <td><?= pastille($a['appel_statut']) ?></td>
        <td><?= pastille($a['sms_statut']) ?></td>
        <td><?= pastille($a['email_statut']) ?></td>
        <td class="details"><?= nl2br(h($a['details'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <nav class="pages">
    <?php if ($page > 1): ?><a href="<?= h($q(['p' => $page - 1])) ?>">← Précédent</a><?php endif; ?>
    <span>Page <?= $page ?> / <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="<?= h($q(['p' => $page + 1])) ?>">Suivant →</a><?php endif; ?>
  </nav>
<?php endif; ?>
</section>
<?php pied();

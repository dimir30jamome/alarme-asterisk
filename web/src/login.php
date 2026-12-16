<?php
require_once '/var/www/app/auth.php';

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = db()->prepare('SELECT * FROM utilisateurs WHERE login = ?');
    $st->execute([trim($_POST['login'] ?? '')]);
    $u = $st->fetch();
    if ($u && password_verify($_POST['mdp'] ?? '', $u['mot_de_passe'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $u['id'], 'login' => $u['login'], 'nom' => $u['nom'], 'role' => $u['role']];
        db()->prepare('UPDATE utilisateurs SET derniere_connexion = ? WHERE id = ?')->execute([maintenant(), $u['id']]);
        header('Location: index.php');
        exit;
    }
    sleep(1);
    $erreur = 'Identifiant ou mot de passe incorrect.';
}

$aucunCompte = (int)db()->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn() === 0;

entete('Connexion');
?>
<section class="connexion">
  <div class="carte-login">
    <p class="logo grand"><span class="point"></span>Alarme</p>
    <h1>Connexion</h1>
    <?php if ($aucunCompte): ?>
      <p class="info">Aucun compte n'existe encore. Dans la VM, tapez :<br>
      <code>./alarme.sh add-user admin</code></p>
    <?php endif; ?>
    <?php if ($erreur): ?><p class="erreur"><?= h($erreur) ?></p><?php endif; ?>
    <form method="post">
      <label for="login">Identifiant</label>
      <input id="login" name="login" autocomplete="username" required autofocus>
      <label for="mdp">Mot de passe</label>
      <input id="mdp" name="mdp" type="password" autocomplete="current-password" required>
      <button type="submit">Se connecter</button>
    </form>
  </div>
</section>
<?php pied();

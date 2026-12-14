<?php ob_start(); ?>
<h1>Connexion</h1>
<?php if (!empty($error)): ?><p style="color:#b00"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form method="post" action="/login">
  <p><label>Utilisateur<br><input name="login" required autofocus></label></p>
  <p><label>Mot de passe<br><input type="password" name="password" required></label></p>
  <button>Se connecter</button>
</form>
<?php $content = ob_get_clean(); include __DIR__ . '/layout.php'; ?>

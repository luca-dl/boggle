<?php
require 'config.php';
exiger_connexion();

$userId = (int) $_SESSION['user_id'];
$erreur = '';
$succes = flash();

$stmt = $pdo->prepare(
    'SELECT id_utilisateur, pseudo, email, mot_de_passe, avatar, coordonnees, profil_public, date_inscription
     FROM utilisateur
     WHERE id_utilisateur = ?'
);
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $erreur = 'Formulaire expiré, merci de réessayer.';
    } else {
        $action = post('action');

        if ($action === 'infos') {
            $pseudo = trim(post('pseudo'));
            $email = strtolower(trim(post('email')));
            $coordonnees = trim(post('coordonnees'));
            $profilPublic = post('profil_public') === '1';

            if (!preg_match('/^[a-zA-Z0-9_-]{3,30}$/', $pseudo)) {
                $erreur = 'Pseudo : 3 à 30 caractères (lettres, chiffres, - ou _).';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Adresse e-mail invalide.';
            } elseif (mb_strlen($coordonnees) > 255) {
                $erreur = 'Coordonnées : 255 caractères maximum.';
            } else {
                $stmtCheck = $pdo->prepare(
                    'SELECT 1 FROM utilisateur WHERE (LOWER(pseudo) = LOWER(?) OR LOWER(email) = LOWER(?)) AND id_utilisateur <> ?'
                );
                $stmtCheck->execute([$pseudo, $email, $userId]);

                if ($stmtCheck->fetch()) {
                    $erreur = 'Ce pseudo ou cet e-mail est déjà utilisé par un autre compte.';
                } else {
                    $valPublic = $isPg ? ($profilPublic ? 'true' : 'false') : ($profilPublic ? 1 : 0);
                    $stmtUpd = $pdo->prepare(
                        'UPDATE utilisateur
                         SET pseudo = ?, email = ?, coordonnees = ?, profil_public = ?
                         WHERE id_utilisateur = ?'
                    );
                    $stmtUpd->execute([
                        $pseudo,
                        $email,
                        $coordonnees !== '' ? $coordonnees : null,
                        $valPublic,
                        $userId,
                    ]);

                    $_SESSION['pseudo'] = $pseudo;
                    unset($_SESSION['initiales']);
                    flash('Informations du profil mises à jour.');
                    header('Location: profil.php');
                    exit;
                }
            }
        } elseif ($action === 'avatar') {
            if (post('supprimer_avatar') === '1') {
                $cheminActuel = ltrim((string) ($user['avatar'] ?? ''), '/');
                if ($cheminActuel !== '' && str_starts_with($cheminActuel, 'uploads/')) {
                    $fichierDisque = __DIR__ . '/' . basename($cheminActuel);
                    $fichierUploads = __DIR__ . '/' . $cheminActuel;
                    if (is_file($fichierUploads)) {
                        @unlink($fichierUploads);
                    } elseif (is_file($fichierDisque)) {
                        @unlink($fichierDisque);
                    }
                }
                $pdo->prepare('UPDATE utilisateur SET avatar = NULL WHERE id_utilisateur = ?')->execute([$userId]);
                unset($_SESSION['avatar']);
                flash('Avatar supprimé.');
                header('Location: profil.php');
                exit;
            }

            if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                $erreur = 'Veuillez sélectionner une image valide.';
            } elseif ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
                $erreur = 'L’image ne doit pas dépasser 2 Mo.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['avatar']['tmp_name']);
                $extensions = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];

                if (!isset($extensions[$mime])) {
                    $erreur = 'Format non supporté (JPG, PNG ou WebP uniquement).';
                } else {
                    $dossier = __DIR__ . '/uploads';
                    if (!is_dir($dossier)) {
                        mkdir($dossier, 0755, true);
                    }

                    $nomFichier = 'avatar_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
                    $destination = $dossier . '/' . $nomFichier;

                    if (!move_uploaded_file($_FILES['avatar']['tmp_name'], $destination)) {
                        $erreur = 'Échec de l’enregistrement de l’image.';
                    } else {
                        $ancienRel = ltrim((string) ($user['avatar'] ?? ''), '/');
                        if ($ancienRel !== '' && str_starts_with($ancienRel, 'uploads/')) {
                            $ancienFichier = __DIR__ . '/' . $ancienRel;
                            if (is_file($ancienFichier)) {
                                @unlink($ancienFichier);
                            }
                        }

                        $cheminRelatif = 'uploads/' . $nomFichier;
                        $pdo->prepare('UPDATE utilisateur SET avatar = ? WHERE id_utilisateur = ?')
                            ->execute([$cheminRelatif, $userId]);
                        $_SESSION['avatar'] = $cheminRelatif;

                        flash('Avatar mis à jour.');
                        header('Location: profil.php');
                        exit;
                    }
                }
            }
        } elseif ($action === 'reset_mdp_mail') {
            $emailCible = (string) ($user['email'] ?? '');
            if (!filter_var($emailCible, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Aucune adresse e-mail valide associée à ce compte.';
            } else {
                $token = bin2hex(random_bytes(32));
                $expireTs = time() + 3600;

                $_SESSION['reset_mdp'] = [
                    'user_id'    => $userId,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => $expireTs,
                ];

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'boggle-58f0.onrender.com';
                $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/module_l3/profil.php'), '/\\');
                $lien = "{$scheme}://{$host}{$dir}/reset_password.php?token=" . urlencode($token);

                $sujet = 'Réinitialisation de votre mot de passe – Boggle';
                $corps = "Bonjour {$user['pseudo']},\n\n"
                    . "Vous avez demandé la réinitialisation de votre mot de passe.\n"
                    . "Cliquez sur ce lien (valable 1 heure) pour définir un nouveau mot de passe :\n"
                    . "{$lien}\n\n"
                    . "Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.";
                $entetes = "Content-Type: text/plain; charset=UTF-8\r\nFrom: noreply@boggle.local";

                @mail($emailCible, $sujet, $corps, $entetes);
                flash('Un e-mail de réinitialisation a été envoyé à ' . $emailCible . '.');
                header('Location: profil.php');
                exit;
            }
        }
    }
}

$estPublic = filter_var($user['profil_public'], FILTER_VALIDATE_BOOLEAN);

$avatarRel = ltrim((string) ($user['avatar'] ?? ''), '/');
if ($avatarRel !== '' && !str_starts_with($avatarRel, 'uploads/')) {
    $avatarRel = 'uploads/' . basename($avatarRel);
}
$avatarUrl = ($avatarRel !== '' && is_file(__DIR__ . '/' . $avatarRel)) ? $avatarRel : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Boggle – Mon profil</title>
  <link rel="stylesheet" href="style.css?v=5">
</head>
<body class="page-parties">

<header class="barre">
  <div class="logo petit"><span>B</span><span>O</span><span>G</span><span>G</span><span>L</span><span>E</span></div>
  <div class="nav-droite">
    <a class="btn btn-petit" href="parties.php">Menu</a>
    <form method="post" action="deconnect.php" class="inline">
      <?= csrf_champ() ?>
      <button type="submit" class="btn-deconnexion" title="Déconnexion" aria-label="Déconnexion">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
      </button>
    </form>
  </div>
</header>

<main class="carte large">
  <div class="entete">
    <h1>Mon profil</h1>
    <span class="info">Inscrit le <?= e(date('d/m/Y', strtotime((string) $user['date_inscription']))) ?></span>
  </div>

  <?php if ($erreur): ?><p class="message erreur"><?= e($erreur) ?></p><?php endif; ?>
  <?php if ($succes): ?><p class="message succes"><?= e($succes) ?></p><?php endif; ?>

  <div class="grille-profil">
    <section class="boite-action">
      <h2 class="titre">Avatar</h2>
      <div class="aperçu-avatar">
        <?php if ($avatarUrl !== ''): ?>
          <img src="<?= e($avatarUrl) ?>" alt="Avatar de <?= e($user['pseudo']) ?>" class="avatar-img">
        <?php else: ?>
          <div class="avatar-placeholder"><?= e(strtoupper(substr((string) $user['pseudo'], 0, 1))) ?></div>
        <?php endif; ?>
      </div>

      <form method="post" enctype="multipart/form-data" class="formulaire">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="avatar">
        <label>Nouvelle image <small>(JPG, PNG ou WebP, 2 Mo max.)</small>
          <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
        </label>
        <button class="btn">Mettre à jour l’avatar</button>
      </form>

      <?php if ($avatarRel !== ''): ?>
        <form method="post" class="formulaire">
          <?= csrf_champ() ?>
          <input type="hidden" name="action" value="avatar">
          <input type="hidden" name="supprimer_avatar" value="1">
          <button type="submit" class="btn-secondaire sans-marge">Supprimer l’avatar</button>
        </form>
      <?php endif; ?>
    </section>

    <section class="boite-action">
      <h2 class="titre">Informations personnelles</h2>
      <form method="post" class="formulaire">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="infos">
        <label>Pseudo
          <input type="text" name="pseudo" required minlength="3" maxlength="30" pattern="[a-zA-Z0-9_\-]{3,30}"
                 value="<?= e($user['pseudo']) ?>">
        </label>
        <label>Adresse e-mail
          <input type="email" name="email" required value="<?= e($user['email']) ?>">
        </label>
        <label>Coordonnées / Bio <small>(optionnel)</small>
          <input type="text" name="coordonnees" maxlength="255" placeholder="Ex : Discord, ville, bio..."
                 value="<?= e($user['coordonnees']) ?>">
        </label>
        <label class="ligne-checkbox">
          <input type="checkbox" name="profil_public" value="1" <?= $estPublic ? 'checked' : '' ?>>
          <span>Rendre mon profil visible aux autres joueurs</span>
        </label>
        <button class="btn btn-accent">Enregistrer les modifications</button>
      </form>
    </section>

    <section class="boite-action">
      <h2 class="titre">Mot de passe</h2>
      <p class="info">Pour changer votre mot de passe, un lien de réinitialisation (valable 1 heure) sera envoyé à <strong><?= e($user['email']) ?></strong>.</p>
      <form method="post" class="formulaire">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="reset_mdp_mail">
        <button type="submit" class="btn">Réinitialiser par e-mail</button>
      </form>
    </section>
  </div>
</main>

</body>
</html>
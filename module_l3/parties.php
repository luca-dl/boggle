<?php
require 'config.php';
exiger_connexion();

$userId = (int) $_SESSION['user_id'];
$erreur = '';
$succes = flash();
$info = '';
$detailPartie = null;
$selection = null;

function genererCodePartie(PDO $pdo): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }
        $stmt = $pdo->prepare('SELECT 1 FROM partie WHERE code_partie = ?');
        $stmt->execute([$code]);
    } while ($stmt->fetch());

    return $code;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $erreur = 'Formulaire expiré, merci de réessayer.';
    } else {
        $action = post('action');

        if ($action === 'creer') {
            $taille = (int) post('taille');
            if (!in_array($taille, [3, 4], true)) {
                $taille = 4;
            }
            $duree = (int) post('duree');
            if (!in_array($duree, [60, 120, 180], true)) {
                $duree = 180;
            }

            try {
                $code = genererCodePartie($pdo);
                $donnees = json_encode([
                    'statut' => 'en_attente',
                    'hote_id' => $userId,
                    'taille' => $taille,
                    'duree' => $duree,
                    'grille' => [],
                    'mots_trouves' => [],
                ], JSON_UNESCAPED_UNICODE);

                $stmt = $pdo->prepare(
                    'INSERT INTO partie (code_partie, donnees_partie) VALUES (?, ?) RETURNING id_partie'
                );
                $stmt->execute([$code, $donnees]);
                $idPartie = (int) $stmt->fetchColumn();

                $stmtPart = $pdo->prepare(
                    'INSERT INTO participer (id_partie, id_utilisateur, score, classement) VALUES (?, ?, 0, NULL)'
                );
                $stmtPart->execute([$idPartie, $userId]);

                flash("Partie créée ! Code à partager : {$code}");
                header('Location: jeu.php?id=' . $idPartie);
                exit;
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $erreur = 'Erreur SQL : ' . $ex->getMessage();
            }
        } elseif ($action === 'rejoindre') {
            $code = strtoupper(trim(post('code_partie')));
            if (!preg_match('/^[A-Z0-9]{4,20}$/', $code)) {
                $erreur = 'Format de code invalide.';
            } else {
                $stmt = $pdo->prepare('SELECT id_partie, donnees_partie FROM partie WHERE UPPER(code_partie) = ?');
                $stmt->execute([$code]);
                $partie = $stmt->fetch();

                if (!$partie) {
                    $erreur = 'Aucune partie trouvée avec ce code.';
                } else {
                    $idPartie = (int) $partie['id_partie'];
                    $donnees = json_decode((string) $partie['donnees_partie'], true);
                    if (!is_array($donnees)) {
                        $donnees = [];
                    }
                    $statut = strtolower((string) ($donnees['statut'] ?? 'en_attente'));

                    $stmtCheck = $pdo->prepare('SELECT 1 FROM participer WHERE id_partie = ? AND id_utilisateur = ?');
                    $stmtCheck->execute([$idPartie, $userId]);

                    if ($stmtCheck->fetch()) {
                        flash("Vous êtes déjà inscrit dans la partie {$code}.");
                        header('Location: jeu.php?id=' . $idPartie);
                        exit;
                    } elseif (in_array($statut, ['terminee', 'terminée', 'finished'], true)) {
                        $erreur = 'Cette partie est déjà terminée.';
                    } else {
                        $pdo->prepare(
                            'INSERT INTO participer (id_partie, id_utilisateur, score, classement) VALUES (?, ?, 0, NULL)'
                        )->execute([$idPartie, $userId]);

                        flash("Vous avez rejoint la partie {$code} !");
                        header('Location: jeu.php?id=' . $idPartie);
                        exit;
                    }
                }
            }
        }
    }
}

$stmt = $pdo->prepare(
    'SELECT p.id_partie, p.code_partie, p.date_partie, p.donnees_partie,
            pa.score, pa.classement,
            (SELECT COUNT(*) FROM participer pa2 WHERE pa2.id_partie = p.id_partie) AS nb_joueurs
     FROM partie p
     INNER JOIN participer pa ON pa.id_partie = p.id_partie
     WHERE pa.id_utilisateur = ?
     ORDER BY p.date_partie DESC'
);
$stmt->execute([$userId]);
$rows = $stmt->fetchAll();

$parties = [];
foreach ($rows as $row) {
    $donnees = json_decode((string) $row['donnees_partie'], true);
    if (!is_array($donnees)) {
        $donnees = [];
    }

    $statutBrut = strtolower((string) ($donnees['statut'] ?? 'en_attente'));
    $terminee = in_array($statutBrut, ['terminee', 'terminée', 'finished'], true);
    $mots = $donnees['mots_trouves'][(string) $userId] ?? $donnees['mots'] ?? null;

    $parties[(int) $row['id_partie']] = [
        'id' => (int) $row['id_partie'],
        'code' => (string) $row['code_partie'],
        'date' => date('d/m/Y H:i', strtotime((string) $row['date_partie'])),
        'joueurs' => (int) $row['nb_joueurs'],
        'mots' => is_array($mots) ? count($mots) : ($mots ?? '—'),
        'score' => (int) $row['score'],
        'classement' => $row['classement'],
        'statut' => $terminee ? 'Terminée' : 'En attente',
        'terminee' => $terminee,
    ];
}

$id = filter_input(INPUT_GET, 'partie', FILTER_VALIDATE_INT);
if ($id !== null && $id !== false) {
    if (isset($parties[$id])) {
        $selection = $id;
        if ($isPg) {
            $stmtDetail = $pdo->prepare('SELECT * FROM afficher_partie(?)');
            $stmtDetail->execute([$id]);
            $detailPartie = $stmtDetail->fetch() ?: null;
        }
        $info = $parties[$id]['terminee']
            ? "Résultats de la partie {$parties[$id]['code']} : {$parties[$id]['score']} points"
            : "Partie {$parties[$id]['code']} sélectionnée ({$parties[$id]['joueurs']} joueur(s)).";
    } else {
        $erreur = 'Partie introuvable ou accès non autorisé.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Boggle – Mes parties</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="page-parties">

<header class="barre">
  <div class="logo petit"><span>B</span><span>O</span><span>G</span><span>G</span><span>L</span><span>E</span></div>
  <div class="nav-droite">
    <a class="btn btn-petit" href="profil.php">Mon profil</a>
    <strong><?= e($_SESSION['pseudo']) ?></strong>
    <form method="post" action="deconnect.php" class="inline">
      <?= csrf_champ() ?>
      <button class="btn-secondaire">Déconnexion</button>
    </form>
  </div>
</header>

<main class="carte large">
  <div class="entete">
    <h1>Mes parties</h1>
  </div>

  <?php if ($erreur): ?><p class="message erreur"><?= e($erreur) ?></p><?php endif; ?>
  <?php if ($succes): ?><p class="message succes"><?= e($succes) ?></p><?php endif; ?>
  <?php if ($info): ?><p class="message dev"><?= e($info) ?></p><?php endif; ?>

  <div class="actions-parties">
    <form method="post" class="boite-action">
      <?= csrf_champ() ?>
      <input type="hidden" name="action" value="creer">
      <h2 class="titre">Nouvelle partie</h2>
      <label>Taille de grille
        <select name="taille">
          <option value="3">3 × 3 (Rapide)</option>
          <option value="4" selected>4 × 4 (Classique)</option>
        </select>
      </label>
      <label>Durée
        <select name="duree">
          <option value="60">1 minute</option>
          <option value="120">2 minutes</option>
          <option value="180" selected>3 minutes</option>
        </select>
      </label>
      <button class="btn btn-accent">+ Créer une partie</button>
    </form>

    <form method="post" class="boite-action">
      <?= csrf_champ() ?>
      <input type="hidden" name="action" value="rejoindre">
      <h2 class="titre">Rejoindre une partie</h2>
      <label>Code de la partie
        <input type="text" name="code_partie" required minlength="4" maxlength="20" placeholder="Ex : A7K9P2" autocomplete="off">
      </label>
      <button class="btn">Rejoindre</button>
    </form>
  </div>

  <?php if ($detailPartie): ?>
    <div class="message succes">
      <?php foreach ($detailPartie as $col => $val): ?>
        <div><strong><?= e($col) ?> :</strong> <?= e(is_scalar($val) ? (string) $val : json_encode($val)) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($parties)): ?>
    <p class="info">Aucune partie enregistrée pour le moment.</p>
  <?php else: ?>
    <div class="tableau">
      <table>
        <thead>
          <tr><th>Code</th><th>Date</th><th>Joueurs</th><th>Mots trouvés</th><th>Score</th><th>Statut</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($parties as $id => $p): ?>
            <tr class="<?= $selection === $id ? 'selection' : '' ?>">
              <td><strong><?= e($p['code']) ?></strong></td>
              <td><?= e($p['date']) ?></td>
              <td><?= e($p['joueurs']) ?></td>
              <td><?= e($p['mots']) ?></td>
              <td><strong><?= e($p['score']) ?></strong></td>
              <td><span class="badge <?= $p['terminee'] ? 'ok' : 'attente' ?>"><?= e($p['statut']) ?></span></td>
              <td>
                <?php if ($p['terminee']): ?>
                  <a class="btn btn-petit" href="jeu.php?id=<?= (int) $id ?>">Résultats</a>
                <?php else: ?>
                  <a class="btn btn-petit btn-jouer" href="jeu.php?id=<?= (int) $id ?>">Jouer</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>

</body>
</html>
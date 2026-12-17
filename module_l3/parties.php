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

function decoderPartie(string $jsonBrut): array
{
    $donnees = json_decode($jsonBrut, true);
    if (!is_array($donnees)) {
        $donnees = [];
    }
    $statut = strtolower((string) ($donnees['statut'] ?? 'en_attente'));
    $terminee = in_array($statut, ['terminee', 'terminée', 'finished'], true);

    return [$donnees, $statut, $terminee];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    if (!csrf_ok()) {
        $erreur = 'Formulaire expiré, merci de réessayer.';
    } elseif ($action === 'supprimer_partie') {
        $idSuppr = filter_input(INPUT_POST, 'id_partie', FILTER_VALIDATE_INT);
        if (!$idSuppr) {
            flash('Identifiant de partie invalide.');
        } else {
            $stmtP = $pdo->prepare('SELECT donnees_partie FROM partie WHERE id_partie = ?');
            $stmtP->execute([$idSuppr]);
            $rowP = $stmtP->fetch();

            if (!$rowP) {
                flash('Partie introuvable.');
            } else {
                $d = json_decode((string) $rowP['donnees_partie'], true);
                $hotePartie = is_array($d) ? (int) ($d['hote_id'] ?? 0) : 0;

                $stmtPart = $pdo->prepare('SELECT 1 FROM participer WHERE id_partie = ? AND id_utilisateur = ?');
                $stmtPart->execute([$idSuppr, $userId]);
                $estParticipant = (bool) $stmtPart->fetch();

                if (($hotePartie > 0 && $hotePartie === $userId) || ($hotePartie === 0 && $estParticipant) || $estParticipant) {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare('DELETE FROM participer WHERE id_partie = ?')->execute([$idSuppr]);
                        $pdo->prepare('DELETE FROM partie WHERE id_partie = ?')->execute([$idSuppr]);
                        $pdo->commit();
                        flash('Partie supprimée.');
                    } catch (Throwable $eSuppr) {
                        $pdo->rollBack();
                        flash('Erreur SQL suppression : ' . $eSuppr->getMessage());
                    }
                } else {
                    flash('Accès refusé : vous ne participez pas à cette partie.');
                }
            }
        }
        header('Location: parties.php');
        exit;
    } elseif ($action === 'creer') {
        try {
            $code = genererCodePartie($pdo);
            $donnees = json_encode([
                'statut' => 'en_attente',
                'hote_id' => $userId,
                'taille' => 4,
                'duree' => 180,
                'grille' => [],
                'mots_trouves' => [],
            ], JSON_UNESCAPED_UNICODE);

            $stmt = $pdo->prepare(
                'INSERT INTO partie (code_partie, date_partie, donnees_partie) VALUES (?, CURRENT_TIMESTAMP, ?) RETURNING id_partie'
            );
            $stmt->execute([$code, $donnees]);
            $idPartie = (int) $stmt->fetchColumn();

            $pdo->prepare(
                'INSERT INTO participer (id_partie, id_utilisateur, score, classement) VALUES (?, ?, 0, NULL)'
            )->execute([$idPartie, $userId]);

            flash("Partie créée (4×4 · 3 min) ! Code à partager : {$code}");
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
                [, , $terminee] = decoderPartie((string) $partie['donnees_partie']);

                $stmtCheck = $pdo->prepare('SELECT 1 FROM participer WHERE id_partie = ? AND id_utilisateur = ?');
                $stmtCheck->execute([$idPartie, $userId]);

                if ($stmtCheck->fetch()) {
                    flash("Vous êtes déjà inscrit dans la partie {$code}.");
                    header('Location: jeu.php?id=' . $idPartie);
                    exit;
                }
                if ($terminee) {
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

$parties = [];
foreach ($stmt->fetchAll() as $row) {
    [$donnees, , $terminee] = decoderPartie((string) $row['donnees_partie']);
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
  <link rel="stylesheet" href="style.css?v=5">
</head>
<body class="page-parties">

<?php afficher_header(false); ?>

<main class="carte large">
  <h1 class="titre-menu-carte">Menu</h1>
  <?php if ($erreur): ?><p class="message erreur"><?= e($erreur) ?></p><?php endif; ?>
  <?php if ($succes): ?><p class="message succes"><?= e($succes) ?></p><?php endif; ?>
  <?php if ($info): ?><p class="message dev"><?= e($info) ?></p><?php endif; ?>

  <div class="actions-parties">
    <div class="bloc-partie-unique">
      <form method="post" class="form-rejoindre-empile">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="rejoindre">
        <label>Code de la partie
          <input type="text" name="code_partie" required minlength="4" maxlength="20" placeholder="Ex : A7K9P2" autocomplete="off">
        </label>
        <button class="btn">Rejoindre</button>
      </form>

      <form method="post" class="form-creer-dessous">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="creer">
        <button class="btn btn-accent">+ Créer une partie</button>
      </form>
    </div>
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
          <tr><th>Code</th><th>Date</th><th>Joueurs</th><th>Mots trouvés</th><th>Score</th><th>Statut</th><th>Action</th><th></th></tr>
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
                <a class="btn btn-petit <?= $p['terminee'] ? '' : 'btn-jouer' ?>" href="jeu.php?id=<?= (int) $id ?>">
                  <?= $p['terminee'] ? 'Résultats' : 'Jouer' ?>
                </a>
              </td>
              <td class="td-suppr">
                <form method="post" action="parties.php" class="form-suppr-partie">
                  <?= csrf_champ() ?>
                  <input type="hidden" name="action" value="supprimer_partie">
                  <input type="hidden" name="id_partie" value="<?= (int) $id ?>">
                  <button type="submit" class="btn-croix-rouge" title="Supprimer la partie" aria-label="Supprimer la partie">✕</button>
                </form>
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
<?php
require 'config.php';
exiger_connexion();

$userId = (int) $_SESSION['user_id'];
$info = '';
$detailPartie = null;
$selection = null;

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
    $mots = $donnees['mots_trouves'][$userId] ?? $donnees['mots'] ?? null;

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

if (isset($_GET['nouvelle'])) {
    $info = 'La création de partie arrive bientôt !';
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
            : "Partie {$parties[$id]['code']} en attente…";
    } else {
        $info = 'Partie introuvable ou accès non autorisé.';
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
  <div>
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
    <a class="btn btn-accent" href="?nouvelle=1">+ Nouvelle partie</a>
  </div>

  <?php if ($info): ?><p class="message dev"><?= e($info) ?></p><?php endif; ?>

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
                  <a class="btn btn-petit" href="?partie=<?= (int) $id ?>">Voir</a>
                <?php else: ?>
                  <a class="btn btn-petit btn-jouer" href="?partie=<?= (int) $id ?>">Jouer</a>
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
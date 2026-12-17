<?php
require 'config.php';
exiger_connexion();
header('Content-Type: text/html; charset=UTF-8');

$userId = (int) $_SESSION['user_id'];
$pseudo = (string) $_SESSION['pseudo'];
$idPartie = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idPartie) {
    header('Location: parties.php');
    exit;
}

function normaliserMot(string $mot): string
{
    $mot = trim($mot);
    $map = [
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'à' => 'A', 'á' => 'A', 'â' => 'A', 'ä' => 'A',
        'Ç' => 'C', 'ç' => 'C',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'è' => 'E', 'é' => 'E', 'ê' => 'E', 'ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'ì' => 'I', 'í' => 'I', 'î' => 'I', 'ï' => 'I',
        'Ñ' => 'N', 'ñ' => 'N',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O',
        'ò' => 'O', 'ó' => 'O', 'ô' => 'O', 'ö' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'ù' => 'U', 'ú' => 'U', 'û' => 'U', 'ü' => 'U',
        'Ÿ' => 'Y', 'ÿ' => 'Y', 'Œ' => 'OE', 'œ' => 'OE', 'Æ' => 'AE', 'æ' => 'AE',
    ];
    $mot = strtoupper(strtr($mot, $map));
    return preg_replace('/[^A-Z]/', '', $mot) ?? '';
}

function assurerUtf8(string $texte): string
{
    if ($texte === '' || mb_check_encoding($texte, 'UTF-8')) {
        return $texte;
    }
    $converti = @mb_convert_encoding($texte, 'UTF-8', 'Windows-1252,ISO-8859-1,UTF-8');
    if (is_string($converti) && $converti !== '' && mb_check_encoding($converti, 'UTF-8')) {
        return $converti;
    }
    return mb_scrub($texte, 'UTF-8');
}

function normaliserEntreeDefinition(mixed $item): mixed
{
    if (is_string($item)) {
        return assurerUtf8($item);
    }
    if (is_array($item)) {
        $res = [];
        foreach ($item as $cle => $val) {
            $clePropre = is_string($cle) ? assurerUtf8($cle) : $cle;
            $res[$clePropre] = normaliserEntreeDefinition($val);
        }
        return $res;
    }
    return $item;
}

function grilleViaC(int $taille): ?array
{
    if (!is_executable(BOGGLE_BIN_GRID_BUILD) || BOGGLE_FICHIER_FREQ === '') {
        return null;
    }

    $cmd = sprintf(
        '%s %s %d %d 2>/dev/null',
        escapeshellcmd(BOGGLE_BIN_GRID_BUILD),
        escapeshellarg(BOGGLE_FICHIER_FREQ),
        $taille,
        $taille
    );
    exec($cmd, $lignes, $code);

    if ($code !== 0 || count($lignes) < $taille) {
        return null;
    }

    $grille = [];
    for ($r = 0; $r < $taille; $r++) {
        $cases = preg_split('/\s+/', trim($lignes[$r])) ?: [];
        if (count($cases) !== $taille) {
            return null;
        }
        $grille[] = array_map('strtoupper', $cases);
    }
    return $grille;
}

function genererGrilleSecours(int $taille): array
{
    $lettres = 'EEEEEEEEEEEEAAAAAAAIIIIIIIINNNNNNOOOOOORRRRRRSSSSSSTTTTTTUUUUUULLLLLDDDMMMGGBBCCPPFFHHVVJQKWXYZ';
    $max = strlen($lettres) - 1;
    $grille = [];
    for ($r = 0; $r < $taille; $r++) {
        $ligne = [];
        for ($c = 0; $c < $taille; $c++) {
            $ch = $lettres[random_int(0, $max)];
            $ligne[] = $ch === 'Q' ? 'QU' : $ch;
        }
        $grille[] = $ligne;
    }
    return $grille;
}

function casesGrilleArgs(array $grille): string
{
    $args = [];
    foreach ($grille as $ligne) {
        foreach ($ligne as $case) {
            $args[] = escapeshellarg((string) $case);
        }
    }
    return implode(' ', $args);
}

function motDansGrilleSecours(array $grille, string $mot): bool
{
    $n = count($grille);
    if ($n === 0 || strlen($mot) < 3) {
        return false;
    }
    $visite = array_fill(0, $n, array_fill(0, $n, false));
    $dfs = function (int $r, int $c, int $pos) use (&$dfs, $grille, $mot, $n, &$visite): bool {
        if ($pos === strlen($mot)) {
            return true;
        }
        if ($r < 0 || $r >= $n || $c < 0 || $c >= $n || $visite[$r][$c]) {
            return false;
        }
        $cellule = (string) $grille[$r][$c];
        $len = strlen($cellule);
        if (substr($mot, $pos, $len) !== $cellule) {
            return false;
        }
        if ($pos + $len === strlen($mot)) {
            return true;
        }
        $visite[$r][$c] = true;
        for ($dr = -1; $dr <= 1; $dr++) {
            for ($dc = -1; $dc <= 1; $dc++) {
                if (($dr !== 0 || $dc !== 0) && $dfs($r + $dr, $c + $dc, $pos + $len)) {
                    $visite[$r][$c] = false;
                    return true;
                }
            }
        }
        $visite[$r][$c] = false;
        return false;
    };

    for ($r = 0; $r < $n; $r++) {
        for ($c = 0; $c < $n; $c++) {
            if ($dfs($r, $c, 0)) {
                return true;
            }
        }
    }
    return false;
}

function verifierCheminViaC(array $grille, string $mot): ?array
{
    if (!is_executable(BOGGLE_BIN_GRID_PATH)) {
        return null;
    }
    $n = count($grille);
    $cmd = sprintf(
        '%s %s %d %d %s 2>/dev/null',
        escapeshellcmd(BOGGLE_BIN_GRID_PATH),
        escapeshellarg($mot),
        $n,
        $n,
        casesGrilleArgs($grille)
    );
    exec($cmd, $sortie, $code);
    if ($code !== 0) {
        return [];
    }
    $indices = preg_split('/\s+/', trim($sortie[0] ?? '')) ?: [];
    return array_map('intval', array_filter($indices, static fn($v) => $v !== ''));
}

function verifierDicoViaC(string $mot): ?bool
{
    if (!is_executable(BOGGLE_BIN_DICO_LOOKUP) || BOGGLE_FICHIER_LEX === '') {
        return null;
    }
    $cmd = sprintf(
        '%s %s %s 2>/dev/null',
        escapeshellcmd(BOGGLE_BIN_DICO_LOOKUP),
        escapeshellarg(BOGGLE_FICHIER_LEX),
        escapeshellarg($mot)
    );
    exec($cmd, $sortie, $code);
    if ($code === 254 || $code > 2) {
        return null;
    }
    return $code === 0;
}

function chercherDefinitionViaJava(string $motNormalise): array
{
    $motClean = strtoupper(trim($motNormalise));
    $entrees = [];

    if (
        defined('BOGGLE_JDICT_JAR') && BOGGLE_JDICT_JAR !== '' && is_file(BOGGLE_JDICT_JAR) &&
        defined('BOGGLE_JDICT_PREFIX') && BOGGLE_JDICT_PREFIX !== '' && is_file(BOGGLE_JDICT_PREFIX . '.index') &&
        is_file(BOGGLE_JDICT_PREFIX . '.dict')
    ) {
        $cmd = sprintf(
            'LANG=C.UTF-8 LC_ALL=C.UTF-8 java -Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8 -cp %s fr.univ_eiffel.jdict.DictionarySearcher %s %s 2>/dev/null',
            escapeshellarg(BOGGLE_JDICT_JAR),
            escapeshellarg(BOGGLE_JDICT_PREFIX),
            escapeshellarg($motClean)
        );

        exec($cmd, $output, $code);
        if ($code === 0 && !empty($output)) {
            foreach ($output as $ligne) {
                $ligneUtf8 = assurerUtf8((string) $ligne);
                $json = json_decode($ligneUtf8, true);
                if (is_array($json) && isset($json['title'], $json['definitions'])) {
                    $entrees[] = normaliserEntreeDefinition($json);
                }
            }
        }
    }

    if (empty($entrees) && $motClean !== '') {
        $motLower = mb_strtolower($motClean, 'UTF-8');
        $url = 'https://fr.wiktionary.org/w/api.php?action=query&prop=extracts&explaintext=1&exsectionformat=plain&format=json&titles=' . rawurlencode($motLower);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'BoggleSAE/1.0 (https://boggle-58f0.onrender.com)',
        ]);
        $json = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($json !== false && $httpCode === 200) {
            $data = json_decode(assurerUtf8((string) $json), true);
            $pages = $data['query']['pages'] ?? [];
            foreach ($pages as $page) {
                if (!empty($page['extract'])) {
                    $lignes = array_filter(
                        array_map('trim', explode("\n", assurerUtf8((string) $page['extract']))),
                        static fn($l) => $l !== '' && mb_strlen($l) > 15
                    );
                    $defs = array_slice(array_values($lignes), 0, 5);
                    if (!empty($defs)) {
                        $entrees[] = [
                            'title'       => $motLower,
                            'definitions' => $defs,
                        ];
                    }
                    break;
                }
            }
        }
    }

    return $entrees;
}

function nettoyerWikiTexte(string $texte): string
{
    $texte = assurerUtf8($texte);
    $texte = preg_replace('/\[\[(?:[^|\]]+\|)?([^\]]+)\]\]/u', '$1', $texte);
    $texte = preg_replace('/\{\{[^}]+\}\}/u', '', $texte);
    $texte = str_replace(["'''", "''"], '', $texte);
    return trim(preg_replace('/\s+/u', ' ', $texte));
}

function calculerScoreViaC(array $mots): int
{
    if (empty($mots)) {
        return 0;
    }
    if (is_executable(BOGGLE_BIN_SCORE)) {
        $args = implode(' ', array_map('escapeshellarg', $mots));
        $cmd = sprintf('%s %s 2>/dev/null', escapeshellcmd(BOGGLE_BIN_SCORE), $args);
        exec($cmd, $sortie, $code);
        if ($code === 0 && isset($sortie[0]) && is_numeric(trim($sortie[0]))) {
            return (int) trim($sortie[0]);
        }
    }
    $total = 0;
    foreach ($mots as $m) {
        $len = strlen((string) $m);
        if ($len >= 8) {
            $total += 11;
        } elseif ($len === 7) {
            $total += 5;
        } elseif ($len === 6) {
            $total += 3;
        } elseif ($len === 5) {
            $total += 2;
        } elseif ($len >= 3) {
            $total += 1;
        }
    }
    return $total;
}

function resoudreGrilleViaC(array $grille, int $min = 3): array
{
    if (!is_executable(BOGGLE_BIN_SOLVE) || BOGGLE_FICHIER_LEX === '') {
        return [];
    }
    $n = count($grille);
    $cmd = sprintf(
        '%s %s %d %d %d %s 2>/dev/null',
        escapeshellcmd(BOGGLE_BIN_SOLVE),
        escapeshellarg(BOGGLE_FICHIER_LEX),
        $min,
        $n,
        $n,
        casesGrilleArgs($grille)
    );
    exec($cmd, $sortie, $code);
    if ($code !== 0) {
        return [];
    }
    $mots = [];
    foreach ($sortie as $ligne) {
        foreach (preg_split('/\s+/', trim($ligne)) ?: [] as $item) {
            $propre = normaliserMot($item);
            if (strlen($propre) >= $min) {
                $mots[] = $propre;
            }
        }
    }
    return array_values(array_unique($mots));
}

function cloturerSiExpiree(PDO $pdo, int $idPartie, array &$donnees): void
{
    if (($donnees['statut'] ?? '') !== 'en_cours') {
        return;
    }
    $fin = (int) ($donnees['fin_ts'] ?? 0);
    if ($fin > 0 && time() >= $fin) {
        $donnees['statut'] = 'terminee';
        if (empty($donnees['solutions']) && !empty($donnees['grille'])) {
            $donnees['solutions'] = resoudreGrilleViaC($donnees['grille'], 3);
        }
        $pdo->prepare('UPDATE partie SET donnees_partie = ? WHERE id_partie = ?')
            ->execute([json_encode($donnees, JSON_UNESCAPED_UNICODE), $idPartie]);

        $stmtScores = $pdo->prepare(
            'SELECT id_utilisateur, score FROM participer WHERE id_partie = ? ORDER BY score DESC, id_utilisateur ASC'
        );
        $stmtScores->execute([$idPartie]);
        $rang = 1;
        $updRang = $pdo->prepare('UPDATE participer SET classement = ? WHERE id_partie = ? AND id_utilisateur = ?');
        foreach ($stmtScores->fetchAll() as $ligne) {
            $updRang->execute([$rang++, $idPartie, (int) $ligne['id_utilisateur']]);
        }
    }
}

$stmtAuth = $pdo->prepare('SELECT 1 FROM participer WHERE id_partie = ? AND id_utilisateur = ?');
$stmtAuth->execute([$idPartie, $userId]);
if (!$stmtAuth->fetch()) {
    flash('Accès refusé à cette partie.');
    header('Location: parties.php');
    exit;
}

$stmtPartie = $pdo->prepare('SELECT id_partie, code_partie, date_partie, donnees_partie FROM partie WHERE id_partie = ?');
$stmtPartie->execute([$idPartie]);
$partie = $stmtPartie->fetch();

if (!$partie) {
    header('Location: parties.php');
    exit;
}

$donnees = json_decode((string) $partie['donnees_partie'], true);
if (!is_array($donnees)) {
    $donnees = [];
}

cloturerSiExpiree($pdo, $idPartie, $donnees);

if (isset($_GET['ajax']) && $_GET['ajax'] === 'etat') {
    header('Content-Type: application/json; charset=UTF-8');
    $stmtJoueurs = $pdo->prepare(
        'SELECT u.id_utilisateur, u.pseudo, pa.score, pa.classement
         FROM participer pa
         INNER JOIN utilisateur u ON u.id_utilisateur = pa.id_utilisateur
         WHERE pa.id_partie = ?
         ORDER BY pa.score DESC, u.pseudo ASC'
    );
    $stmtJoueurs->execute([$idPartie]);
    $restant = max(0, (int) ($donnees['fin_ts'] ?? 0) - time());

    echo json_encode([
        'statut' => $donnees['statut'] ?? 'en_attente',
        'restant' => $restant,
        'fin_ts' => (int) ($donnees['fin_ts'] ?? 0),
        'joueurs' => $stmtJoueurs->fetchAll(),
        'chat' => array_slice($donnees['chat'] ?? [], -40),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$erreur = '';
$succes = flash();
$dernierChemin = $_SESSION['dernier_chemin_' . $idPartie] ?? [];
unset($_SESSION['dernier_chemin_' . $idPartie]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $estAjax = (post('ajax') === '1');

    if (!csrf_ok()) {
        if ($estAjax) {
            header('Content-Type: application/json; charset=UTF-8');
            http_response_code(403);
            echo json_encode(['ok' => false, 'erreur' => 'Session expirée.']);
            exit;
        }
        $erreur = 'Formulaire expiré, merci de réessayer.';
    } else {
        $action = post('action');

        if ($action === 'lancer') {
            $hoteId = (int) ($donnees['hote_id'] ?? $userId);
            if ($userId !== $hoteId) {
                $erreur = 'Seul le créateur de la partie peut la lancer.';
            } elseif (($donnees['statut'] ?? 'en_attente') !== 'en_attente') {
                $erreur = 'La partie a déjà démarré.';
            } else {
                $taille = 4;
                $duree = (int) ($donnees['duree'] ?? 180);
                if ($duree < 30 || $duree > 600) {
                    $duree = 180;
                }

                $donnees['taille'] = 4;
                $donnees['statut'] = 'en_cours';
                $donnees['grille'] = grilleViaC($taille) ?? genererGrilleSecours($taille);
                $donnees['debut_ts'] = time();
                $donnees['fin_ts'] = time() + $duree;
                if (!isset($donnees['mots_trouves']) || !is_array($donnees['mots_trouves'])) {
                    $donnees['mots_trouves'] = [];
                }

                $pdo->prepare('UPDATE partie SET donnees_partie = ? WHERE id_partie = ?')
                    ->execute([json_encode($donnees, JSON_UNESCAPED_UNICODE), $idPartie]);

                flash('La partie commence ! Bonne chance.');
                header('Location: jeu.php?id=' . $idPartie);
                exit;
            }
        } elseif ($action === 'mot') {
            if (($donnees['statut'] ?? '') !== 'en_cours') {
                $erreur = 'La partie n’est pas en cours.';
            } else {
                $mot = normaliserMot(post('mot'));
                $mesMots = $donnees['mots_trouves'][(string) $userId] ?? [];
                $grilleCourante = $donnees['grille'] ?? [];

                if (strlen($mot) < 3) {
                    $erreur = 'Le mot doit contenir au moins 3 lettres.';
                } elseif (in_array($mot, $mesMots, true)) {
                    $erreur = "Mot déjà validé : {$mot}.";
                } else {
                    $chemin = verifierCheminViaC($grilleCourante, $mot);
                    $dansGrille = ($chemin !== null) ? !empty($chemin) : motDansGrilleSecours($grilleCourante, $mot);

                    if (!$dansGrille) {
                        $erreur = "Le mot {$mot} n’est pas formable dans la grille.";
                    } else {
                        $dansDico = verifierDicoViaC($mot);
                        if ($dansDico === false) {
                            $erreur = "Le mot {$mot} n’existe pas dans le dictionnaire.";
                        } else {
                            $ancienScore = calculerScoreViaC($mesMots);
                            $mesMots[] = $mot;
                            $nouveauScore = calculerScoreViaC($mesMots);
                            $gain = max(0, $nouveauScore - $ancienScore);

                            $donnees['mots_trouves'][(string) $userId] = $mesMots;

                            try {
                                $pdo->prepare('UPDATE partie SET donnees_partie = ? WHERE id_partie = ?')
                                    ->execute([json_encode($donnees, JSON_UNESCAPED_UNICODE), $idPartie]);
                                $pdo->prepare('UPDATE participer SET score = ? WHERE id_partie = ? AND id_utilisateur = ?')
                                    ->execute([$nouveauScore, $idPartie, $userId]);

                                if (!empty($chemin)) {
                                    $_SESSION['dernier_chemin_' . $idPartie] = $chemin;
                                }
                                flash("+{$gain} pt(s) pour {$mot} !");
                                header('Location: jeu.php?id=' . $idPartie);
                                exit;
                            } catch (Throwable $exSql) {
                                $erreur = 'Erreur SQL : ' . $exSql->getMessage();
                            }
                        }
                    }
                }
            }
        } elseif ($action === 'terminer') {
            $hoteId = (int) ($donnees['hote_id'] ?? $userId);
            if ($userId === $hoteId && ($donnees['statut'] ?? '') === 'en_cours') {
                $donnees['fin_ts'] = time();
                cloturerSiExpiree($pdo, $idPartie, $donnees);
                flash('Partie terminée.');
                header('Location: jeu.php?id=' . $idPartie);
                exit;
            }
        } elseif ($action === 'chat') {
            $texte = trim(post('message'));
            if ($texte !== '' && mb_strlen($texte) <= 250) {
                if (!isset($donnees['chat']) || !is_array($donnees['chat'])) {
                    $donnees['chat'] = [];
                }
                $donnees['chat'][] = [
                    'auteur' => $pseudo,
                    'texte' => $texte,
                    'heure' => date('H:i'),
                ];
                if (count($donnees['chat']) > 50) {
                    $donnees['chat'] = array_slice($donnees['chat'], -50);
                }

                $pdo->prepare('UPDATE partie SET donnees_partie = ? WHERE id_partie = ?')
                    ->execute([json_encode($donnees, JSON_UNESCAPED_UNICODE), $idPartie]);

                if ($estAjax) {
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode(['ok' => true, 'chat' => array_slice($donnees['chat'], -40)], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: jeu.php?id=' . $idPartie);
                exit;
            } elseif ($estAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'erreur' => 'Message vide ou trop long (250 max).']);
                exit;
            }
        }
    }
}

$stmtJoueurs = $pdo->prepare(
    'SELECT u.id_utilisateur, u.pseudo, pa.score, pa.classement
     FROM participer pa
     INNER JOIN utilisateur u ON u.id_utilisateur = pa.id_utilisateur
     WHERE pa.id_partie = ?
     ORDER BY pa.score DESC, u.pseudo ASC'
);
$stmtJoueurs->execute([$idPartie]);
$joueurs = $stmtJoueurs->fetchAll();

$statut = (string) ($donnees['statut'] ?? 'en_attente');
$hoteId = (int) ($donnees['hote_id'] ?? $userId);
$estHote = ($userId === $hoteId);
$grille = is_array($donnees['grille'] ?? null) ? $donnees['grille'] : [];
$mesMots = $donnees['mots_trouves'][(string) $userId] ?? [];
$solutions = is_array($donnees['solutions'] ?? null) ? $donnees['solutions'] : [];
$chat = array_slice($donnees['chat'] ?? [], -40);
$tempsRestant = max(0, (int) ($donnees['fin_ts'] ?? 0) - time());

$motDef = strtoupper(trim((string) ($_GET['def'] ?? '')));
$definitionsMot = ($motDef !== '' && preg_match('/^[A-Z]{2,30}$/', $motDef))
    ? chercherDefinitionViaJava($motDef)
    : [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Boggle – Partie <?= e($partie['code_partie']) ?></title>
  <link rel="stylesheet" href="style.css?v=5">
</head>
<body class="page-parties">

<?php afficher_header(); ?>

<main id="jeu-app" class="carte large" data-id-partie="<?= (int) $idPartie ?>" data-statut="<?= e($statut) ?>" data-hote-id="<?= (int) $hoteId ?>">
  <div class="entete">
    <div>
      <h1>Partie <strong><?= e($partie['code_partie']) ?></strong></h1>
      <span class="info">4×4 · Durée <?= (int) ($donnees['duree'] ?? 180) ?> s</span>
    </div>
    <div class="nav-droite">
      <?php if ($statut === 'en_cours'): ?>
        <span class="badge chrono" id="chrono" data-restant="<?= (int) $tempsRestant ?>" data-fin-ts="<?= (int) ($donnees['fin_ts'] ?? 0) ?>">
          <?= gmdate('i:s', $tempsRestant) ?>
        </span>
      <?php elseif ($statut === 'terminee'): ?>
        <span class="badge ok">Terminée</span>
      <?php else: ?>
        <span class="badge attente">En attente</span>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($erreur): ?><p class="message erreur"><?= e($erreur) ?></p><?php endif; ?>
  <?php if ($succes): ?><p class="message succes"><?= e($succes) ?></p><?php endif; ?>

  <div class="layout-jeu">
    <section class="zone-principale">
      <?php if ($statut === 'en_attente'): ?>
        <div class="boite-action">
          <h2 class="titre">Salon d’attente</h2>
          <p class="info">Partagez le code <strong><?= e($partie['code_partie']) ?></strong> pour que d’autres joueurs rejoignent la partie.</p>
          <?php if ($estHote): ?>
            <form method="post">
              <?= csrf_champ() ?>
              <input type="hidden" name="action" value="lancer">
              <button class="btn btn-accent">Lancer la partie maintenant</button>
            </form>
          <?php else: ?>
            <p class="message dev">En attente que l’hôte lance la partie…</p>
          <?php endif; ?>
        </div>

      <?php elseif ($statut === 'en_cours'): ?>
        <div class="grille-boggle">
          <?php $idxCase = 0; ?>
          <?php foreach ($grille as $ligne): ?>
            <?php foreach ($ligne as $de): ?>
              <div class="de-boggle <?= in_array($idxCase, $dernierChemin, true) ? 'de-actif' : '' ?>"><?= e($de) ?></div>
              <?php $idxCase++; ?>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>

        <form method="post" class="form-mot">
          <?= csrf_champ() ?>
          <input type="hidden" name="action" value="mot">
          <input type="text" name="mot" required minlength="3" maxlength="25" placeholder="Saisir un mot..." autocomplete="off" autofocus>
          <button class="btn btn-accent">Valider</button>
        </form>

        <?php if ($estHote): ?>
          <form method="post" class="fin-hote">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="terminer">
            <button class="btn-secondaire sans-marge">Terminer la partie</button>
          </form>
        <?php endif; ?>

        <div class="boite-action">
          <h3 class="titre">Mes mots validés (<?= count($mesMots) ?>)</h3>
          <?php if (empty($mesMots)): ?>
            <p class="info">Aucun mot trouvé pour le moment.</p>
          <?php else: ?>
            <div class="liste-mots">
              <?php foreach ($mesMots as $m): ?>
                <span class="tag-mot"><?= e($m) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

      <?php else: ?>
        <div class="boite-action">
          <h2 class="titre">Partie terminée — Classement final</h2>
          <div class="tableau">
            <table>
              <thead>
                <tr><th>Rang</th><th>Joueur</th><th>Score</th></tr>
              </thead>
              <tbody>
                <?php foreach ($joueurs as $idx => $j): ?>
                  <tr>
                    <td><strong>#<?= e($j['classement'] ?? ($idx + 1)) ?></strong></td>
                    <td><?= e($j['pseudo']) ?></td>
                    <td><strong><?= (int) $j['score'] ?> pts</strong></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <?php if (!empty($mesMots)): ?>
          <div class="boite-action">
            <h3 class="titre">Mes mots trouvés (<?= count($mesMots) ?>) — cliquez pour voir la définition</h3>
            <div class="liste-mots">
              <?php foreach ($mesMots as $m): ?>
                <a class="tag-mot <?= $motDef === $m ? 'actif' : '' ?>" href="jeu.php?id=<?= (int) $idPartie ?>&def=<?= urlencode($m) ?>#definition"><?= e($m) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($solutions)): ?>
          <div class="boite-action">
            <h3 class="titre">Solutions possibles de la grille (<?= count($solutions) ?>) — cliquez sur un mot pour sa définition</h3>
            <div class="liste-mots">
              <?php foreach (array_slice($solutions, 0, 80) as $sol): ?>
                <a class="tag-mot <?= $motDef === $sol ? 'actif' : '' ?>" href="jeu.php?id=<?= (int) $idPartie ?>&def=<?= urlencode($sol) ?>#definition"><?= e($sol) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <aside class="zone-laterale">
      <div class="boite-action">
        <h2 class="titre">Joueurs & Scores</h2>
        <ul class="liste-joueurs" id="liste-joueurs">
          <?php foreach ($joueurs as $j): ?>
            <li>
              <span><?= e($j['pseudo']) ?><?= (int) $j['id_utilisateur'] === $hoteId ? ' (Hôte)' : '' ?></span>
              <strong><?= (int) $j['score'] ?> pts</strong>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="boite-action">
        <h2 class="titre">Chat de la partie</h2>
        <div class="chat-messages" id="chat-messages">
          <?php if (empty($chat)): ?>
            <p class="info">Aucun message pour l’instant.</p>
          <?php else: ?>
            <?php foreach ($chat as $msg): ?>
              <div class="chat-ligne">
                <small class="chat-heure"><?= e($msg['heure'] ?? '') ?></small>
                <strong><?= e($msg['auteur'] ?? '') ?> :</strong>
                <span><?= e($msg['texte'] ?? '') ?></span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <form method="post" class="chat-form" id="chat-form">
          <?= csrf_champ() ?>
          <input type="hidden" name="action" value="chat">
          <input type="text" name="message" id="chat-input" maxlength="250" placeholder="Écrire un message..." required autocomplete="off">
          <button class="btn btn-petit">Envoyer</button>
        </form>
      </div>
    </aside>
  </div>

  <?php if ($motDef !== ''): ?>
    <div id="definition" class="carte-def-centree">
      <div class="def-header">
        <h3>📖 Définition de « <?= e($motDef) ?> »</h3>
        <a class="btn-fermer-def" href="jeu.php?id=<?= (int) $idPartie ?>">✕ Fermer</a>
      </div>
      <?php if (empty($definitionsMot)): ?>
        <p class="info">Aucune définition trouvée dans le dictionnaire Wiktionary.</p>
      <?php else: ?>
        <?php foreach ($definitionsMot as $entree): ?>
          <div class="def-bloc">
            <div class="def-mot-titre"><?= e($entree['title']) ?></div>
            <?php foreach ($entree['definitions'] as $categorie => $listeDefs): ?>
              <div><span class="def-badge-cat"><?= e($categorie) ?></span></div>
              <ol class="def-liste">
                <?php foreach (array_slice($listeDefs, 0, 3) as $def): ?>
                  <li><?= e(nettoyerWikiTexte($def)) ?></li>
                <?php endforeach; ?>
              </ol>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</main>

<script src="jeu.js?v=1"></script>

</body>
</html>
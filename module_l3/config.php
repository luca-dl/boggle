<?php
define('BOGGLE_C_DIR', realpath(__DIR__ . '/../module_l1/bin') ?: '');
define('BOGGLE_BIN_GRID_BUILD', BOGGLE_C_DIR !== '' ? BOGGLE_C_DIR . '/grid_build' : '');
define('BOGGLE_BIN_GRID_PATH', BOGGLE_C_DIR !== '' ? BOGGLE_C_DIR . '/grid_path' : '');
define('BOGGLE_BIN_DICO_LOOKUP', BOGGLE_C_DIR !== '' ? BOGGLE_C_DIR . '/dictionnary_lookup' : '');
define('BOGGLE_BIN_SCORE', BOGGLE_C_DIR !== '' ? BOGGLE_C_DIR . '/score' : '');
define('BOGGLE_BIN_SOLVE', BOGGLE_C_DIR !== '' ? BOGGLE_C_DIR . '/solve' : '');

define('BOGGLE_FICHIER_FREQ', realpath(__DIR__ . '/../module_l1bis/frequences.txt') ?: '');
define('BOGGLE_FICHIER_LEX', realpath(__DIR__ . '/../module_l1bis/dico.lex') ?: '');

define('BOGGLE_JDICT_JAR', realpath(__DIR__ . '/../module_l1bis/target/jdict-all.jar') ?: '');
define('BOGGLE_JDICT_PREFIX', realpath(__DIR__ . '/../module_l1bis') ? realpath(__DIR__ . '/../module_l1bis') . '/definitions' : '');

date_default_timezone_set('Europe/Paris');

$https = ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || !empty($_SERVER['HTTPS']);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
if ($https) {
    header('Strict-Transport-Security: max-age=31536000');
}

session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'secure' => $https,
    'samesite' => 'Lax',
]);
session_start();

define('MODE_DEV', getenv('MODE_DEV') === '1');
define('BASE_URL', rtrim(getenv('APP_URL') ?: (($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/'));
define('DUREE_SESSION', 30 * 60);
define('MAX_TENTATIVES', 5);
define('FENETRE_TENTATIVES', 15 * 60);

function e(mixed $valeur): string{
    return htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function erreur_fatale($msg)
{
    http_response_code(503);
    exit('<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Boggle</title>'
       . '<link rel="stylesheet" href="style.css"></head><body><main class="carte">'
       . '<p class="message erreur">' . e($msg) . '</p></main></body></html>');
}

try {
    $url = getenv('DATABASE_URL');
    if ($url) {
        $p = parse_url($url);
        parse_str($p['query'] ?? '', $q);
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $p['host'],
            $p['port'] ?? 5432,
            ltrim($p['path'], '/'),
            $q['sslmode'] ?? 'require'
        );
        $pdo = new PDO($dsn, urldecode($p['user']), urldecode($p['pass'] ?? ''));
        $isPg = true;
    } else {
        $fichier = getenv('SQLITE_PATH') ?: dirname(__DIR__) . '/data/boggle.sqlite';
        if (!is_dir(dirname($fichier))) {
            mkdir(dirname($fichier), 0700, true);
        }
        $pdo = new PDO('sqlite:' . $fichier);
        $isPg = false;
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    if ($isPg) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives (
            id SERIAL PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            quand TIMESTAMP NOT NULL
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS utilisateur (
            id_utilisateur INTEGER PRIMARY KEY AUTOINCREMENT,
            pseudo VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(150) NOT NULL UNIQUE,
            mot_de_passe TEXT NOT NULL,
            avatar TEXT,
            coordonnees TEXT,
            profil_public INTEGER NOT NULL DEFAULT 1,
            token_reset VARCHAR(64),
            token_expire VARCHAR(19),
            date_inscription VARCHAR(19) NOT NULL
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS partie (
            id_partie INTEGER PRIMARY KEY AUTOINCREMENT,
            code_partie VARCHAR(20) NOT NULL UNIQUE,
            date_partie VARCHAR(19) NOT NULL,
            donnees_partie TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS participer (
            id_partie INTEGER NOT NULL,
            id_utilisateur INTEGER NOT NULL,
            score INTEGER NOT NULL DEFAULT 0,
            classement INTEGER,
            PRIMARY KEY (id_partie, id_utilisateur)
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip VARCHAR(45) NOT NULL,
            quand VARCHAR(19) NOT NULL
        )");
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    erreur_fatale('Base de données indisponible.');
}

function post($cle)
{
    $v = $_POST[$cle] ?? '';
    return is_string($v) ? $v : '';
}

function maintenant($decalage = 0)
{
    return date('Y-m-d H:i:s', time() + $decalage);
}

function flash($msg = null)
{
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return '';
    }
    $m = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    return $m;
}

function csrf_champ()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function csrf_ok()
{
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], post('csrf'));
}

function mdp_valide($m)
{
    return strlen($m) >= 8 && strlen($m) <= 72
        && preg_match('/[a-zA-Z]/', $m) && preg_match('/[0-9]/', $m);
}

function ip_client()
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return substr((string) $ip, 0, 45);
}

function exiger_connexion()
{
    if (empty($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
    if (time() - ($_SESSION['derniere_activite'] ?? 0) > DUREE_SESSION) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('Session expirée, reconnectez-vous.');
        header('Location: index.php');
        exit;
    }
    $_SESSION['derniere_activite'] = time();
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$pseudo = (string) ($_SESSION['pseudo'] ?? '');
$_SESSION['avatar'] = $_SESSION['avatar'] ?? '';
$_SESSION['initiales'] = mb_strtoupper(mb_substr($pseudo !== '' ? $pseudo : 'U', 0, 2));

if ($userId > 0 && $_SESSION['avatar'] === '' && isset($pdo)) {
    try {
        $stmtAvatar = $pdo->prepare('SELECT avatar FROM utilisateur WHERE id_utilisateur = ?');
        $stmtAvatar->execute([$userId]);
        $rowAvatar = $stmtAvatar->fetch();
        if (!empty($rowAvatar['avatar'])) {
            $_SESSION['avatar'] = (string) $rowAvatar['avatar'];
        }
    } catch (Throwable $e) {
        $_SESSION['avatar'] = '';
    }
}

function afficher_header(bool $afficherBoutonMenu = true): void
{
    $pseudo = (string) ($_SESSION['pseudo'] ?? '');
    $avatarUrl = (string) ($_SESSION['avatar'] ?? '');
    $initiales = (string) ($_SESSION['initiales'] ?? mb_strtoupper(mb_substr($pseudo !== '' ? $pseudo : 'U', 0, 2)));
    ?>
    <header class="barre">
      <div class="logo petit"><span>B</span><span>O</span><span>G</span><span>G</span><span>L</span><span>E</span></div>
      <div class="nav-droite">
        <?php if ($afficherBoutonMenu): ?>
          <a class="btn btn-petit" href="parties.php">Menu</a>
        <?php endif; ?>
        <a class="btn-profil-header" href="profil.php" title="Modifier mon profil">
          <?php if ($avatarUrl !== ''): ?>
            <img src="<?= e($avatarUrl) ?>" alt="Avatar de <?= e($pseudo) ?>" class="avatar-header">
          <?php else: ?>
            <span class="avatar-header avatar-initiales"><?= e($initiales) ?></span>
          <?php endif; ?>
          <span><?= e($pseudo) ?></span>
        </a>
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
    <?php
}

function envoyer_mail_reset(string $destinataire, string $lien): bool
{
    $sujet = 'Réinitialisation de votre mot de passe - Boggle';
    $corps = "Pour choisir un nouveau mot de passe, ouvrez ce lien :\n" . $lien;

    // Production / en ligne : relais officiel (clé lue dans RELAY_API_KEY)
    $cleRelais = getenv('RELAY_API_KEY');
    if (is_string($cleRelais) && $cleRelais !== '') {
        if (!function_exists('curl_init')) {
            error_log('Relais : extension cURL absente');
            return false;
        }

        $payload = json_encode([
            'type' => 'password_reset',
            'to'   => $destinataire,
            'link' => $lien,
        ], JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            error_log('Relais : encodage JSON impossible');
            return false;
        }

        $ch = curl_init('https://tfressin.fr/elearning/api/v1/send');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $cleRelais,
                'Content-Type: application/json',
            ],
        ]);

        $reponse = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errCurl = curl_error($ch);
        curl_close($ch);

        if ($reponse === false || $code !== 202) {
            $extrait = is_string($reponse) ? substr($reponse, 0, 160) : '';
            error_log("Relais : code {$code} | curl: {$errCurl} | rep: {$extrait}");
            return false;
        }

        return true;
    }

    // Développement local : PHPMailer via SMTP
    $smtpUser = getenv('SMTP_USER') ?: '';
    $smtpPass = getenv('SMTP_PASS') ?: '';
    $autoload = __DIR__ . '/vendor/autoload.php';

    if ($smtpUser === '' || $smtpPass === '' || !is_file($autoload)) {
        error_log('Configuration SMTP ou vendor/autoload.php manquant en local.');
        return false;
    }

    require_once $autoload;

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'partage.univ-eiffel.fr';
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($smtpUser, 'Boggle');
        $mail->addAddress($destinataire);
        $mail->Subject = $sujet;
        $mail->Body    = $corps;

        $mail->send();
        return true;
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('Erreur PHPMailer : ' . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}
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

function e($t)
{
    return htmlspecialchars((string) ($t ?? ''), ENT_QUOTES, 'UTF-8');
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
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    $ip = trim(explode(',', $xff)[0]) ?: ($_SERVER['REMOTE_ADDR'] ?? '');
    return substr($ip, 0, 45);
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
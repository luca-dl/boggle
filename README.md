# SAÉ Boggle — Application Web Multijoueur

Application web multijoueur de **Boggle** développée dans le cadre d'une Situation d'Apprentissage et d'Évaluation (SAÉ) en **B.U.T. Informatique** (Parcours A : Réalisation d'applications — IUT de Marne-la-Vallée, Université Gustave Eiffel).

Ce projet repose sur une architecture hybride multi-modules combinant :
* Un moteur algorithmique et des utilitaires en **C** (génération de grille, recherche de chemins, vérification de dictionnaire, calcul de scores, résolution complète de grille).
* Un module de recherche de définitions en **Java** (`JDict`, indexation et consultation rapide avec repli automatique sur l'API Wiktionary francophone).
* Une base de données relationnelle **PostgreSQL** (utilisant notamment le format `JSONB` pour les données de partie et les historiques).
* Une interface web dynamique en **PHP** conteneurisée avec **Docker** et déployée sur **Render**.

---

## Sommaire

1. [Architecture du dépôt](#architecture-du-dépôt)
2. [Fonctionnalités principales](#fonctionnalités-principales)
3. [Aspects techniques & sécurité](#aspects-techniques--sécurité)
4. [Prérequis système](#prérequis-système)
5. [Installation et lancement en local](#installation-et-lancement-en-local)
6. [Configuration de la base de données](#configuration-de-la-base-de-données)
7. [Déploiement (Docker & Render)](#déploiement-docker--render)
8. [Résolution des problèmes courants](#résolution-des-problèmes-courants)
9. [Contexte & auteurs](#contexte--auteurs)

---

## Architecture du dépôt

```text
sae_boggle/
├── Dockerfile                   # Configuration de l'image Docker (PHP/Apache, Java, C, locale UTF-8)
├── .gitignore                   # Ignore les fichiers temporaires, secrets et avatars uploadés
├── module_l1bis/                # Module Java : génération d'index et recherche de définitions (JDict)
│   ├── pom.xml / build          # Configuration de build Maven / JAR
│   └── src/main/java/
│       └── fr/univ_eiffel/jdict/
│           └── DictionarySearcher.java
├── module_l3/                   # Application web PHP & interface utilisateur
│   ├── config.php               # Connexion PDO PostgreSQL, sessions, CSRF, flash(), échappement e()
│   ├── index.php                # Page d'accueil, authentification et inscription
│   ├── deconnect.php            # Déconnexion sécurisée par POST + CSRF
│   ├── parties.php              # Menu principal : création, rejoindre par code, historique, suppression
│   ├── jeu.php                  # Salon d'attente, grille 4×4, soumission de mots, score, chat, définitions
│   ├── profil.php               # Gestion du profil, avatar (upload / suppression), demande de reset MDP
│   ├── reset_password.php       # Validation de jeton et mise à jour du mot de passe (si activé)
│   ├── jeu.js                   # Polling AJAX (?ajax=etat), mise à jour du chrono, des scores et du chat
│   ├── style.css                # Feuille de style externe (compatible CSP sans styles inline)
│   └── uploads/                 # Dossier de stockage des avatars (créé dynamiquement, ignoré par Git)
└── README.md
```

---

## Fonctionnalités principales

### 1. Authentification et gestion des comptes (`index.php`, `profil.php`)
* **Inscription & connexion** sécurisées avec hachage des mots de passe (`password_hash` / `password_verify`) et régénération d'identifiant de session (`session_regenerate_id`).
* **Modification des informations personnelles** : mise à jour du pseudo (validation par expression régulière), de l'adresse e-mail, des coordonnées/bio et de la visibilité publique du profil (`profil_public`).
* **Gestion de l'avatar** :
  * Téléversement d'images au format **JPG**, **PNG** ou **WebP** (taille maximale de 2 Mo, vérification du type MIME réel via `finfo`).
  * Affichage sécurisé via chemin relatif (`uploads/...`) avec initiale en remplacement si aucun avatar n'est défini.
  * Suppression complète de l'avatar (suppression du fichier sur le disque, remise à `NULL` en base et nettoyage de `$_SESSION['avatar']`).
* **Réinitialisation du mot de passe par e-mail** : bouton générant un jeton sécurisé (`bin2hex(random_bytes(32))`), stocké haché en SHA-256 avec une durée de validité d'une heure, et envoyé par e-mail.

### 2. Gestion des parties (`parties.php`)
* **Création de partie** : génération d'un code alphanumérique unique à 6 caractères (ex. `A7K9P2`), initialisation d'une grille 4×4 pour une durée par défaut de 180 secondes.
* **Rejoindre une partie** : inscription à une partie existante via son code (blocage si la partie est déjà terminée).
* **Tableau de bord des parties** : affichage du code, de la date, du nombre de joueurs, du nombre de mots trouvés, du score, du statut (`En attente` / `Terminée`) et accès direct au jeu ou aux résultats.
* **Suppression de partie** : bouton croix rouge (`✕`) situé à droite de chaque ligne permettant de supprimer la partie et ses participations associées (`DELETE FROM participer` puis `DELETE FROM partie`) avec retour utilisateur par message `flash()`.

### 3. Moteur de jeu multijoueur (`jeu.php`, `jeu.js`)
* **Salon d'attente** : partage du code de la partie ; seul l'hôte peut lancer la partie.
* **Grille 4×4 interactive** :
  * Génération via binaire C (`grid_build`) à partir d'un fichier de fréquences, avec mécanisme de secours en PHP.
  * Vérification de la validité du chemin dans la grille (`grid_path` en C avec repli DFS en PHP) et mise en surbrillance du dernier chemin validé.
  * Vérification lexicale via `dico_lookup` en C.
  * Calcul dynamique du score selon la longueur des mots (`score` en C avec repli PHP).
* **Chronomètre & clôture automatique** : à la fin du temps imparti (ou par action manuelle de l'hôte), la partie passe au statut `terminee`, le classement final est enregistré et toutes les solutions possibles de la grille sont calculées (`solve` en C).
* **Chat intégré** : messagerie instantanée entre les joueurs de la partie (historique glissant des derniers messages, mise à jour AJAX sans rechargement).
* **Dictionnaire des définitions** : en fin de partie, cliquer sur un mot trouvé ou une solution affiche sa définition via le moteur Java (`fr.univ_eiffel.jdict.DictionarySearcher`), avec un repli automatique sur l'API publique de Wiktionary en français si le mot n'est pas trouvé localement.

---

## Aspects techniques & sécurité

* **Protection XSS** : toutes les données dynamiques affichées dans le HTML passent par la fonction d'échappement `e()` définie dans `config.php`, reposant sur `htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Le flag `ENT_SUBSTITUTE` garantit qu'un octet mal formé ne provoque pas l'effacement complet de la chaîne.
* **Protection CSRF** : chaque formulaire `POST` (création, rejoindre, suppression, chat, profil, déconnexion) intègre un jeton CSRF vérifié côté serveur via `csrf_ok()`.
* **Content Security Policy (CSP)** : l'en-tête CSP n'autorisant que `default-src 'self'`, aucun attribut `style="..."` ni gestionnaire d'événement inline (`onsubmit="..."`) n'est utilisé pour les éléments critiques (notamment le bouton de suppression de partie, entièrement stylé dans `module_l3/style.css`).
* **Requêtes préparées PDO** : toutes les interactions avec PostgreSQL utilisent des requêtes préparées paramétrées pour prévenir les injections SQL.
* **Encodage UTF-8 de bout en bout** :
  * Les appels `exec()` vers la JVM forcent la locale système UTF-8 : `LANG=C.UTF-8 LC_ALL=C.UTF-8 java -Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8 ...`.
  * Les sorties JSON et textes récupérés depuis Java ou Wiktionary passent par `assurerUtf8()` et `normaliserEntreeDefinition()`.
  * L'en-tête HTTP `Content-Type: text/html; charset=UTF-8` est envoyé explicitement.
* **Gestion des transactions PostgreSQL** : les suppressions en base sont exécutées proprement sans laisser de transaction avortée (`SQLSTATE[25P02]`).

---

## Prérequis système

Pour exécuter le projet en local :
* **PHP 8.1 ou supérieur** avec les extensions :
  * `pdo_pgsql` (connexion PostgreSQL)
  * `mbstring` (manipulation UTF-8)
  * `fileinfo` (vérification MIME des avatars)
  * `curl` (appels API Wiktionary)
  * `json`
* **PostgreSQL 14+**
* **Java (JDK / JRE 17+)** pour exécuter le JAR `jdict`
* **Compilateur C (`gcc`) et `make`** (optionnel si les binaires C sont déjà compilés)
* **Git**

---

## Installation et lancement en local

1. **Cloner le dépôt** :
   ```bash
   git clone <URL_DU_DEPOT> sae_boggle
   cd sae_boggle
   ```

2. **Vérifier la configuration dans `module_l3/config.php`** :
   Assurez-vous que les identifiants de connexion PostgreSQL ainsi que les constantes suivantes pointent vers les bons emplacements sur votre machine :
   * `BOGGLE_BIN_GRID_BUILD`
   * `BOGGLE_BIN_GRID_PATH`
   * `BOGGLE_BIN_DICO_LOOKUP`
   * `BOGGLE_BIN_SCORE`
   * `BOGGLE_BIN_SOLVE`
   * `BOGGLE_FICHIER_FREQ`
   * `BOGGLE_FICHIER_LEX`
   * `BOGGLE_JDICT_JAR`
   * `BOGGLE_JDICT_PREFIX`

3. **Vérifier la syntaxe des fichiers PHP** :
   ```bash
   php -l module_l3/config.php module_l3/index.php module_l3/parties.php module_l3/jeu.php module_l3/profil.php
   ```

4. **Lancer le serveur de développement intégré PHP** :
   ```bash
   php -S localhost:8000 -t module_l3
   ```
   Puis ouvrir [http://localhost:8000](http://localhost:8000) dans un navigateur.

---

## Configuration de la base de données

Le projet s'appuie principalement sur trois tables PostgreSQL :

* **`utilisateur`** :
  * `id_utilisateur` (clé primaire)
  * `pseudo`, `email`, `mot_de_passe`
  * `avatar` (chemin relatif vers `uploads/...` ou `NULL`)
  * `coordonnees`, `profil_public`, `date_inscription`
* **`partie`** :
  * `id_partie` (clé primaire)
  * `code_partie` (unique)
  * `date_partie`
  * `donnees_partie` (`JSONB` / `TEXT` contenant `statut`, `hote_id`, `taille`, `duree`, `grille`, `mots_trouves`, `solutions`, `chat`, `debut_ts`, `fin_ts`)
* **`participer`** :
  * `id_partie` (clé étrangère vers `partie`)
  * `id_utilisateur` (clé étrangère vers `utilisateur`)
  * `score`, `classement`

> Une fonction PostgreSQL `afficher_partie(id)` peut également être utilisée dans `parties.php` pour consulter le détail brut d'une partie sélectionnée.

---

## Déploiement (Docker & Render)

L'application est conçue pour être déployée sur **Render** via le `Dockerfile` à la racine du dépôt.

* **Locale du conteneur** : les variables d'environnement suivantes garantissent que PHP, `exec()` et Java traitent correctement les caractères accentués :
  ```dockerfile
  ENV LANG=C.UTF-8
  ENV LC_ALL=C.UTF-8
  ```
* **Variables d'environnement Render** : configurer les paramètres de connexion à la base PostgreSQL managée (hôte, port, nom de base, utilisateur, mot de passe / `DATABASE_URL`) depuis le tableau de bord Render.
* **Stockage des avatars (`module_l3/uploads/`)** : le dossier est ignoré par Git (`.gitignore`) pour ne pas polluer l'historique du dépôt avec des fichiers binaires. PHP le crée automatiquement avec `mkdir(..., 0755, true)` lors du premier téléversement. Note : sur un conteneur éphémère gratuit, les fichiers écrits localement peuvent être réinitialisés lors d'un redéploiement.

---

## Résolution des problèmes courants

* **Les accents des définitions s'affichent sous forme de `?` sur Render** :
  * Vérifier que le conteneur utilise bien `LANG=C.UTF-8` et `LC_ALL=C.UTF-8`.
  * Vérifier que la commande `java` dans `chercherDefinitionViaJava()` inclut `-Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8`.
* **Erreur CSP `Applying inline style violates default-src 'self'`** :
  * Ne pas ajouter d'attribut `style="..."` directement dans les balises HTML ; utiliser des classes définies dans `module_l3/style.css`.
* **Erreur `SQLSTATE[25P02]: current transaction is aborted`** :
  * En PostgreSQL, une requête échouée à l'intérieur d'une transaction bloque toutes les commandes suivantes jusqu'au `ROLLBACK`. Utiliser un `rollBack()` dans le bloc `catch` ou exécuter les requêtes de suppression simples hors transaction.
* **L'avatar affiche le nom du fichier au lieu de l'image** :
  * Vérifier que la balise `<img src="<?= e($avatarUrl) ?>">` utilise un chemin relatif `uploads/nom_fichier.ext` (sans `/` initial) et que le fichier existe bien sur le disque.
* **Envoi d'e-mail de réinitialisation de mot de passe** :
  * Sur un conteneur Docker sans serveur SMTP configuré, la fonction native PHP `mail()` ne délivre pas les messages à l'extérieur ; configurer un relais SMTP (ex. via `PHPMailer`) si un envoi réel est requis en production.

---

## Contexte & auteurs

Projet réalisé dans le cadre de la **SAÉ Boggle** en **B.U.T. Informatique** (IUT de Marne-la-Vallée — Université Gustave Eiffel).
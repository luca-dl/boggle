# SAÉ Boggle — Application Web Multijoueur

Application web multijoueur de **Boggle** développée dans le cadre d'une Situation d'Apprentissage et d'Évaluation (SAÉ) en **B.U.T. Informatique** (Parcours A : Réalisation d'applications — IUT de Marne-la-Vallée, Université Gustave Eiffel).

Ce projet repose sur une architecture hybride multi-modules combinant :
- **Module C (`module_l1/`)** : moteur algorithmique et utilitaires en C (`apps/`, `include/`, `src/`, `Makefile`) pour la gestion de la grille, du dictionnaire, des scores et de la résolution.
- **Module Java (`module_l1bis/`)** : moteur d'indexation et de recherche dans le dictionnaire / définitions (`src/main/java/fr/univ_eiffel`), accompagné des données lexicales (`dico.lex`, `frequences.txt`, `definitions.index`, `definitions.dict.part_aa` à `part_ad`), avec repli automatique vers l'API Wiktionary francophone.
- **Module Base de données (`module_l2/`)** : conception et déploiement **PostgreSQL** (`mcd_mld/`, `boggle.sql`, `dump.sql`, `README.md`) exploitant le format `JSONB` pour les données de partie et les historiques.
- **Module Web PHP (`module_l3/`)** : interface web multijoueur dynamique conteneurisée avec **Docker** (`.htaccess`, `composer.json`, `config.php`, `deconnect.php`, `index.php`, `jeu.js`, `jeu.php`, `parties.php`, `profil.php`, `reinit.php`, `style.css`) et déployée sur **Render**.

---

## Sommaire

1. [Architecture du dépôt](#architecture-du-dépôt)
2. [Détail des modules](#détail-des-modules)
3. [Aspects techniques & sécurité](#aspects-techniques--sécurité)
4. [Prérequis système](#prérequis-système)
5. [Compilation & installation en local](#compilation--installation-en-local)
6. [Configuration de la base de données](#configuration-de-la-base-de-données)
7. [Déploiement (Docker & Render)](#déploiement-docker--render)
8. [Résolution des problèmes courants](#résolution-des-problèmes-courants)
9. [Contexte & auteurs](#contexte--auteurs)

---

## Architecture du dépôt

```text
sae_boggle/
├── module_l1/                   # Module C : moteur de jeu, dictionnaire et solveur
│   ├── apps/                    # Programmes / exécutables liés aux applications C
│   ├── include/                 # Fichiers d'en-tête (.h)
│   ├── src/                     # Code source C (.c)
│   └── Makefile                 # Compilation des binaires C
├── module_l1bis/                # Module Java : dictionnaire, indexation et définitions
│   ├── src/main/java/fr/univ_eiffel/  # Sources Java (dont DictionarySearcher)
│   ├── definitions.dict.part_aa # Partie 1 du fichier de définitions
│   ├── definitions.dict.part_ab # Partie 2 du fichier de définitions
│   ├── definitions.dict.part_ac # Partie 3 du fichier de définitions
│   ├── definitions.dict.part_ad # Partie 4 du fichier de définitions
│   ├── definitions.index        # Index des définitions
│   ├── dico.lex                 # Lexique des mots valides
│   └── frequences.txt           # Fréquences des lettres pour la génération de grille
├── module_l2/                   # Module Base de données : modélisation et scripts PostgreSQL
│   ├── mcd_mld/                 # Modélisation conceptuelle et logique (MCD / MLD)
│   ├── README.md                # Documentation spécifique au module base de données
│   ├── boggle.sql               # Script de création du schéma et des objets PostgreSQL
│   └── dump.sql                 # Dump / données de référence PostgreSQL
├── module_l3/                   # Module Web PHP : interface utilisateur & logique applicative
│   ├── .htaccess                # Règles Apache / réécriture / sécurité
│   ├── composer.json            # Dépendances PHP (Composer)
│   ├── config.php               # Connexion PDO PostgreSQL, sessions, CSRF, flash(), e()
│   ├── deconnect.php            # Déconnexion sécurisée
│   ├── index.php                # Page d'accueil, connexion et inscription
│   ├── jeu.js                   # Polling AJAX (?ajax=etat), chrono, scores et chat
│   ├── jeu.php                  # Salon d'attente, grille 4×4, mots, score, chat, définitions
│   ├── parties.php              # Création, rejoindre par code, historique, suppression
│   ├── profil.php               # Profil utilisateur, avatar (upload / suppression), reset MDP
│   ├── reinit.php               # Réinitialisation de mot de passe
│   └── style.css                # Feuille de style externe (compatible CSP)
├── .dockerignore                # Exclut les fichiers lourds/inutiles du build Docker
├── .gitignore                   # Ignore les fichiers temporaires, secrets, builds et avatars uploadés
├── Dockerfile                   # Configuration de l'image Docker (PHP/Apache, Java, C, locale UTF-8)
└── README.md
```

---

## Détail des modules

### 1. Module C — Moteur de jeu & algorithmique (`module_l1/`)
Organisé autour de `apps/`, `include/`, `src/` et `Makefile`, ce module fournit les traitements rapides en ligne de commande utilisés par l'application :
- Génération de grille de Boggle 4×4 à partir des fréquences de lettres.
- Vérification de la validité d'un chemin sur la grille (cases adjacentes sans réutilisation) et retour des coordonnées pour la mise en surbrillance.
- Recherche dans le dictionnaire lexical et calcul du score selon la longueur des mots.
- Résolution complète de la grille en fin de partie pour extraire les solutions possibles.

### 2. Module Java — Dictionnaire, index et définitions (`module_l1bis/`)
Ce module regroupe le code Java sous `src/main/java/fr/univ_eiffel/` ainsi que les ressources lexicales (`dico.lex`, `frequences.txt`, `definitions.index` et les segments `definitions.dict.part_aa` à `part_ad`) :
- Indexation et consultation rapide des définitions à partir de l'index et des fichiers de définitions découpés.
- Utilisation en fin de partie dans `module_l3/jeu.php` pour afficher la définition d'un mot sélectionné, avec repli automatique sur l'API publique **Wiktionary** francophone si nécessaire.

### 3. Module Base de données — PostgreSQL (`module_l2/`)
Ce module contient la modélisation (`mcd_mld/`), les scripts SQL (`boggle.sql`, `dump.sql`) et sa documentation dédiée (`module_l2/README.md`) :
- **`utilisateur`** : `id_utilisateur`, `pseudo`, `email`, `mot_de_passe`, `avatar`, `coordonnees`, `profil_public`, `date_inscription`.
- **`partie`** : `id_partie`, `code_partie` (unique), `date_partie`, `donnees_partie` (`JSONB` / `TEXT` contenant `statut`, `hote_id`, `taille`, `duree`, `grille`, `mots_trouves`, `solutions`, `chat`, `debut_ts`, `fin_ts`).
- **`participer`** : `id_partie`, `id_utilisateur`, `score`, `classement`.
- Fonctions et requêtes SQL associées (notamment `afficher_partie(id)` pour l'inspection d'une partie).

### 4. Module Web PHP — Interface multijoueur (`module_l3/`)
- **Authentification & profil (`index.php`, `profil.php`, `reinit.php`, `deconnect.php`)** :
  - Inscription et connexion sécurisées (`password_hash` / `password_verify`, `session_regenerate_id`).
  - Mise à jour du pseudo, de l'adresse e-mail, des coordonnées/bio et de la visibilité publique du profil (`profil_public`).
  - Gestion de l'avatar : téléversement **JPG / PNG / WebP** (2 Mo max, vérification MIME via `finfo`), affichage sécurisé par chemin relatif (`uploads/...`) avec initiale en remplacement, et suppression complète (fichier disque + `NULL` en base + session).
  - Réinitialisation de mot de passe via jeton sécurisé (`bin2hex(random_bytes(32))`) haché en SHA-256 (validité 1 heure).
- **Gestion des parties (`parties.php`)** :
  - Création d'une partie avec code unique à 6 caractères (grille 4×4, 180 s par défaut) et inscription à une partie par code.
  - Tableau récapitulatif (date, joueurs, mots trouvés, score, statut) et suppression d'une partie (`DELETE FROM participer` puis `DELETE FROM partie`).
- **Partie en direct (`jeu.php`, `jeu.js`)** :
  - Salon d'attente (lancement par l'hôte), grille 4×4 interactive, chronomètre, chat intégré mis à jour par polling AJAX (`?ajax=etat`), classement final et consultation des définitions.

---

## Aspects techniques & sécurité

- **Protection XSS** : toutes les sorties dynamiques passent par `e()` (`htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
- **Protection CSRF** : vérification d'un jeton CSRF côté serveur (`csrf_ok()`) sur les formulaires sensibles (`POST`).
- **Content Security Policy (CSP)** : l'en-tête CSP n'autorisant que `default-src 'self'`, les styles (notamment le bouton de suppression) sont placés dans `module_l3/style.css` plutôt qu'en attribut `style="..."` inline.
- **Requêtes préparées PDO** : requêtes paramétrées sur PostgreSQL pour prévenir les injections SQL.
- **Encodage UTF-8 de bout en bout** :
  - Appels `exec()` vers Java avec `LANG=C.UTF-8 LC_ALL=C.UTF-8 java -Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8 ...`.
  - Normalisation des chaînes via `assurerUtf8()` et `normaliserEntreeDefinition()`, et en-tête `Content-Type: text/html; charset=UTF-8`.
- **Transactions PostgreSQL** : gestion propre des suppressions et rollbacks afin d'éviter les transactions avortées (`SQLSTATE[25P02]`).

---

## Prérequis système

- **PHP 8.1+** avec les extensions `pdo_pgsql`, `mbstring`, `fileinfo`, `curl`, `json` (et **Composer** si nécessaire).
- **PostgreSQL 14+**.
- **Java (JDK / JRE 17+)** (et outil de build Java/Maven selon la configuration).
- **Compilateur C (`gcc`)** et **`make`**.
- **Git**.

---

## Compilation & installation en local

1. **Cloner le dépôt** :
   ```bash
   git clone <URL_DU_DEPOT> sae_boggle
   cd sae_boggle
   ```

2. **Compiler le module C (`module_l1/`)** :
   ```bash
   cd module_l1 && make && cd ..
   ```

3. **Vérifier / compiler le module Java (`module_l1bis/`)** :
   Compiler les sources sous `module_l1bis/src/main/java/fr/univ_eiffel` selon votre configuration de build/JAR et vérifier la présence des fichiers de dictionnaire/index (`dico.lex`, `frequences.txt`, `definitions.index`, `definitions.dict.part_*`).

4. **Configurer `module_l3/config.php`** :
   Renseigner les identifiants PostgreSQL et vérifier les chemins vers les binaires C, les fichiers de données de `module_l1bis/` et l'archive JAR Java.

5. **Vérifier la syntaxe PHP et lancer le serveur local** :
   ```bash
   php -l module_l3/config.php module_l3/deconnect.php module_l3/index.php module_l3/jeu.php module_l3/parties.php module_l3/profil.php module_l3/reinit.php
   php -S localhost:8000 -t module_l3
   ```
   Puis ouvrir [http://localhost:8000](http://localhost:8000).

---

## Configuration de la base de données

Consulter `module_l2/README.md` et `module_l2/mcd_mld/`, puis exécuter `module_l2/boggle.sql` (et `module_l2/dump.sql` si souhaité) sur votre base PostgreSQL.

---

## Déploiement (Docker & Render)

L'application est conteneurisée via le `Dockerfile` à la racine et déployée sur **Render** :
- **Locale UTF-8** :
  ```dockerfile
  ENV LANG=C.UTF-8
  ENV LC_ALL=C.UTF-8
  ```
- **Variables d'environnement Render** : configurer les variables de connexion PostgreSQL dans le tableau de bord Render.
- **Avatars (`module_l3/uploads/`)** : ignorés dans Git via `.gitignore` ; le dossier est créé dynamiquement par PHP (`mkdir(..., 0755, true)`) au premier envoi.

---

## Résolution des problèmes courants

- **Accents affichés en `?` dans les définitions sur Render** : vérifier `LANG=C.UTF-8` / `LC_ALL=C.UTF-8` dans le `Dockerfile` et les options `-Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8` lors de l'appel Java.
- **Erreur CSP `Applying inline style violates default-src 'self'`** : déplacer les styles inline vers `module_l3/style.css`.
- **Erreur `SQLSTATE[25P02]: current transaction is aborted`** : exécuter un `rollBack()` en cas d'erreur ou effectuer les suppressions simples hors transaction.
- **L'avatar affiche le nom du fichier au lieu de l'image** : vérifier que `<img src="<?= e($avatarUrl) ?>">` pointe vers un chemin relatif `uploads/nom_fichier.ext` (sans `/` initial) et que le fichier existe.
- **Envoi d'e-mail de réinitialisation de mot de passe** : sans serveur SMTP configuré sur le conteneur, `mail()` n'envoie pas de courriel externe ; configurer un relais SMTP si nécessaire.

---

## Contexte & auteurs

Projet réalisé dans le cadre de la **SAÉ Boggle** en **B.U.T. Informatique** (IUT de Marne-la-Vallée — Université Gustave Eiffel).
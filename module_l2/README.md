# Module L2 — Base de données PostgreSQL (BoggleConnect)

## 1. Présentation générale

Le **Module L2** porte sur la conception, l'implémentation et l'administration de la base de données du projet **BoggleConnect** sous **PostgreSQL** (hébergée sur **Neon**).

Il combine deux approches complémentaires pour répondre aux besoins d'une application multijoueur temps réel / par parties :
- **Une base relationnelle structurée (`utilisateur`, `participer` et métadonnées de `partie`)** pour garantir l'intégrité des données, l'unicité des comptes, la sécurité d'accès et la rapidité des requêtes de classement ou d'historique.
- **Un stockage semi-structuré en `JSONB` (`partie.donnees_partie`)** pour encapsuler la dynamique complète d'une partie de Boggle (grille, règles, mots trouvés, joueurs, statut, gagnant) sans multiplier des tables éphémères ou rigides.

---

## 2. Modélisation : du MCD au MLD

Les schémas conceptuel et logique sont réalisés sous **Looping** et conservés dans `mcd_mld/`.

### 2.1 Entités et relation (MCD)
- **`UTILISATEUR`** : représente un joueur inscrit sur la plateforme.
  - Identifiant : `id_utilisateur`
  - Attributs : `pseudo`, `email`, `mot_de_passe`, `avatar`, `coordonnees`, `profil_public`, `token_reset`, `token_expire`, `date_inscription`
- **`PARTIE`** : représente une session de jeu Boggle.
  - Identifiant : `id_partie`
  - Attributs : `code_partie`, `date_partie`, `donnees_partie`
- **`PARTICIPER`** : association porteuse de données entre `UTILISATEUR` et `PARTIE`.
  - Cardinalités : `0,n` côté `UTILISATEUR` (un joueur peut participer à 0 ou plusieurs parties), `1,n` côté `PARTIE` (une partie concerne 1 ou plusieurs joueurs).
  - Attributs de relation : `score`, `classement`

### 2.2 Passage au Modèle Logique de Données (MLD)
Lors de la transformation en MLD :
- `UTILISATEUR` devient la table **`utilisateur`** avec `id_utilisateur` comme clé primaire.
- `PARTIE` devient la table **`partie`** avec `id_partie` comme clé primaire.
- L'association `PARTICIPER` devient la table de jointure **`participer`** dont la clé primaire est composée de `(id_partie, id_utilisateur)`, chacune étant également clé étrangère vers sa table d'origine.

---

## 3. Architecture détaillée des tables (`boggle.sql`)

### 3.1 Table `utilisateur`
Gère les comptes, l'authentification, les préférences et la récupération de mot de passe :
- `id_utilisateur` (`SERIAL PRIMARY KEY` / identifiant unique auto-incrémenté) : clé primaire de l'utilisateur.
- `pseudo` (`VARCHAR(50) NOT NULL UNIQUE`) : nom affiché en jeu et dans les classements, unique sur toute la plateforme.
- `email` (`VARCHAR(150) NOT NULL UNIQUE`) : adresse de connexion et de notification, unique.
- `mot_de_passe` (`TEXT NOT NULL`) : empreinte cryptographique générée côté application (ex. `password_hash()` en PHP avec Argon2/Bcrypt) — jamais stockée en clair.
- `avatar` (`TEXT`) : chemin relatif ou URL vers l'image d'avatar (ex. `/uploads/avatars/...`), et non le flux binaire de l'image.
- `coordonnees` (`TEXT`) : informations complémentaires optionnelles de profil/localisation.
- `profil_public` (`BOOLEAN NOT NULL DEFAULT TRUE`) : contrôle la visibilité publique du profil joueur.
- `token_reset` (`VARCHAR(64)`) : jeton temporaire utilisé pour la réinitialisation du mot de passe.
- `token_expire` (`TIMESTAMP`) : date/heure limite de validité de `token_reset`.
- `date_inscription` (`TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`) : horodatage automatique de création du compte.

### 3.2 Table `partie`
Gère l'identité de la partie et l'ensemble de son état dynamique en `JSONB` :
- `id_partie` (`SERIAL PRIMARY KEY`) : identifiant unique de la partie.
- `code_partie` (`VARCHAR(20) NOT NULL UNIQUE`) : code court permettant de rejoindre ou d'identifier une partie.
- `date_partie` (`TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`) : horodatage de création/lancement de la partie.
- `donnees_partie` (`JSONB NOT NULL`) : document JSON structuré décrivant la partie (grille de lettres, statut en cours/terminée, règle de calcul des points, mots validés par joueur, gagnant, etc.).
  - Contrainte de type : `CHECK (jsonb_typeof(donnees_partie) = 'object')` garantit que la colonne contient bien un objet JSON et non un simple scalaire ou `null` JSON.

### 3.3 Table d'association `participer`
Relie les joueurs aux parties et enregistre leurs résultats individuels :
- `id_partie` (`INT NOT NULL`) : référence `partie(id_partie)` avec `ON DELETE CASCADE` (si une partie est supprimée, les participations associées sont nettoyées automatiquement).
- `id_utilisateur` (`INT NOT NULL`) : référence `utilisateur(id_utilisateur)` avec `ON DELETE CASCADE`.
- `score` (`INT NOT NULL DEFAULT 0`) : score obtenu par le joueur sur la partie.
- `classement` (`INT`) : rang final du joueur dans la partie (optionnel / `NULL` tant que non calculé ou en cours).
- Clé primaire composée : `PRIMARY KEY (id_partie, id_utilisateur)` empêche qu'un même joueur soit enregistré deux fois dans la même partie.

---

## 4. Indexation et optimisation des performances

Pour accélérer les recherches et exploiter efficacement la colonne `donnees_partie` :
- **Index `GIN` sur `donnees_partie` (`idx_partie_donnees_gin` / `USING GIN (donnees_partie)`)** : optimise les requêtes JSONB (ex. recherche de clés, chemins ou correspondances d'objets `@>`, `?`, `?&`, `?|`).
- **Index fonctionnel sur le statut dans le JSONB** (ex. sur `donnees_partie->>'statut'`) : accélère le filtrage des parties selon leur état (en attente, en cours, terminée) sans scanner toute la table.
- **Index sur les clés étrangères / jointures** (notamment `id_utilisateur` dans `participer`) : accélère la récupération de l'historique complet d'un joueur et le calcul de ses statistiques.

---

## 5. Fonction / procédure stockée : `afficher_partie`

Le script `boggle.sql` définit la fonction PL/pgSQL **`afficher_partie(p_id_partie INT)`** (souvent désignée dans le cadre du projet comme procédure/fonction stockée côté base).

### 5.1 Rôle et intérêt
Plutôt que de répéter dans l'application des expressions d'extraction JSON complexes ou d'exposer le `JSONB` brut sans mise en forme, `afficher_partie` centralise côté serveur PostgreSQL la lecture et l'extraction structurée des informations clés d'une partie à partir de son `id_partie` :
- Encapsule la logique d'accès aux champs de `donnees_partie` (grille, statut, règle de score, joueurs, gagnant, etc.) et aux métadonnées de `partie`.
- Réduit le couplage entre le code applicatif (PHP/SQL) et la structure interne du document `JSONB` : si le format JSON évolue, la mise à jour peut être centralisée en base.
- Garantit un format de retour cohérent et réutilisable depuis `psql`, un script de test ou la couche applicative.

### 5.2 Utilisation
```sql
SELECT * FROM afficher_partie(1);
```
*(Remplacer `1` par un `id_partie` existant dans la table `partie`.)*

---

## 6. Contenu du dossier `module_l2`

```text
module_l2/
├── boggle.sql          # Script SQL complet : DROP/CREATE tables, contraintes, index et fonction afficher_partie
├── dump_structure.sql  # Dump de structure PostgreSQL généré via pg_dump -s
├── README.md           # Documentation complète du module L2
└── mcd_mld/            # Schémas conceptuels et logiques (exports Looping : MCD, MLD, fichier projet)
```

---

## 7. Déploiement, tests et export de structure

### 7.1 Prérequis et variable d'environnement
Assure-toi que `NEON_URL` est définie dans ton environnement (avec `sslmode=require`) et que les outils client **PostgreSQL 18** sont installés afin d'éviter tout décalage de version avec le serveur Neon (PostgreSQL 18).

```bash
echo "$NEON_URL"
/usr/lib/postgresql/18/bin/pg_dump --version
```

### 7.2 Exécution du script de création
```bash
cd ~/sae_boggle/module_l2
psql "$NEON_URL" -f boggle.sql
```

### 7.3 Vérification des objets en base
```bash
psql "$NEON_URL" -c "\dt"
psql "$NEON_URL" -c "\df afficher_partie"
psql "$NEON_URL" -c "\di"
```

### 7.4 Génération du dump de structure (`dump_structure.sql`)
L'option `-s` (`--schema-only`) exporte uniquement le schéma (tables, contraintes, index, fonctions) sans les données :
```bash
/usr/lib/postgresql/18/bin/pg_dump "$NEON_URL" -s -f dump_structure.sql
ls -lh dump_structure.sql
```

### 7.5 Test de la fonction `afficher_partie`
```bash
psql "$NEON_URL" -c "SELECT * FROM afficher_partie(1);"
```

---

## 8. Sécurité et bonnes pratiques base de données

1. **Ne jamais exposer les secrets ni les données sensibles dans Git :**
   - Ne commite jamais `NEON_URL` (qui contient l'utilisateur, le mot de passe et l'hôte Neon).
   - Privilégie `dump_structure.sql` (`pg_dump -s`) plutôt que des dumps complets contenant des données utilisateurs ou des jetons.
2. **Principe du moindre privilège (rôle applicatif dédié) :**
   - Évite d'utiliser le compte propriétaire (`owner`) pour l'application web en production.
   - Crée un rôle dédié disposant uniquement des droits nécessaires (`CONNECT`, `USAGE`, `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `EXECUTE` sur `afficher_partie`).
3. **Connexion chiffrée obligatoire :**
   - Toujours conserver `?sslmode=require` (ou `verify-full`) dans les chaînes de connexion vers Neon.
4. **Intégrité et garde-fous côté SGBD :**
   - S'appuyer sur `PRIMARY KEY`, `FOREIGN KEY` (`ON DELETE CASCADE`), `UNIQUE`, `NOT NULL` et `CHECK` pour qu'aucune donnée invalide n'entre en base, même en cas de bug applicatif.
   - Ne jamais stocker de mot de passe en clair (le hachage est effectué côté application avant insertion/comparaison).

---

## 9. Diagrammes MCD et MLD

![MCD BoggleConnect](mcd_mld/mcd.png)
![MLD BoggleConnect](mcd_mld/mld.png)
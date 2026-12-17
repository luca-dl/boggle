# Rapport de développement — Module JDict (SAÉ Boggle)

**Auteur :** Luca Dantec Leal  
**Formation :** B.U.T. Informatique (Parcours A) — IUT de Marne-la-Vallée, Université Gustave Eiffel  
**Projet :** SAÉ Boggle — Rendu JDict

---

## 1. Présentation du projet et architecture

Le projet **SAÉ Boggle** consiste en une application multijoueur de Boggle combinant plusieurs modules complémentaires :
- Un moteur de jeu en **C** (génération de grille, recherche de chemins, validation lexicale, calcul des scores, résolution de grille).
- Un module **Java** (**JDict**) dédié à l'indexation et à la recherche de définitions de mots.
- Une base de données **PostgreSQL** pour le stockage des utilisateurs, des parties et des participations.
- Une interface web en **PHP** conteneurisée via **Docker** et déployée sur **Render**.

Le module Java se situe dans `module_l1bis/` et fournit la brique de recherche de définitions utilisée en fin de partie lorsque les joueurs consultent le sens des mots trouvés ou des solutions de la grille.

---

## 2. Conception et fonctionnement du module Java (`JDict`)

### Organisation du module
Le code source Java est structuré sous `module_l1bis/src/main/java/` (notamment autour de `DictionarySearcher` et des classes associées à l'indexation et à la consultation). L'objectif est de permettre une recherche rapide à partir d'un index et d'un fichier dictionnaire associés à un préfixe, tout en restant robuste face aux mots non présents dans l'index local (avec un repli possible vers l'API Wiktionary côté application).

### Compilation et exécution
Le module est compilé sous forme d'archive exécutable (JAR) incluant ses dépendances afin de pouvoir être invoqué facilement en ligne de commande ou depuis l'application web :
- Compilation via Maven (`mvn clean package`) pour produire le JAR.
- Exécution en ligne de commande avec les options d'encodage UTF-8 explicites (`-Dfile.encoding=UTF-8 -Dsun.stdout.encoding=UTF-8`) et les chemins vers l'index/dictionnaire et le mot recherché.

---

## 3. Intégration et choix techniques

### Communication entre PHP et Java
Lorsqu'un utilisateur demande la définition d'un mot dans l'interface web (`module_l3/jeu.php`), le backend PHP invoque la commande Java via `exec()` en passant le mot cible et les paramètres d'index/dictionnaire. La sortie produite est ensuite normalisée et affichée dans l'interface.

### Gestion de l'encodage UTF-8
Un point d'attention majeur a concerné la conservation des caractères accentués (é, è, ê, à, ç, etc.) entre la JVM, le système d'exploitation (notamment dans le conteneur sur Render) et le navigateur :
- Configuration de la locale système en `C.UTF-8` (`LANG=C.UTF-8`, `LC_ALL=C.UTF-8`).
- Passage des propriétés JVM `-Dfile.encoding=UTF-8` et `-Dsun.stdout.encoding=UTF-8`.
- Normalisation des chaînes côté PHP et en-tête HTTP `UTF-8`.

### Respect du quota de rendu
Les fichiers de dictionnaires et d'index générés (souvent volumineux) sont exclus de l'archive finale `JDictDevoir.zip` afin de respecter la limite de taille imposée pour le dépôt, tout en conservant le code source, la documentation et l'historique Git (`.git`).

---

## 4. Difficultés rencontrées et solutions

1. **Affichage altéré des accents en environnement déployé**
   - *Problème :* Certains caractères accentués apparaissaient déformés lors de l'exécution sur le serveur/conteneur.
   - *Solution :* Harmonisation de l'encodage sur l'ensemble de la chaîne (locale UTF-8, arguments JVM `UTF-8` et normalisation des sorties).

2. **Gestion des chemins et de l'environnement d'exécution**
   - *Problème :* Les chemins vers le JAR ou les fichiers de données peuvent varier selon le répertoire courant d'exécution.
   - *Solution :* Utilisation de chemins explicites/configurables et vérification des codes de retour lors de l'exécution.

3. **Taille de l'archive de rendu**
   - *Problème :* L'inclusion des dictionnaires générés alourdit fortement l'archive.
   - *Solution :* Exclusion explicite des fichiers de dictionnaires/index générés lors de la création du ZIP tout en documentant leur génération dans le `README`.

---

## 5. Tests effectués

Le module Java et son intégration ont été testés sur plusieurs cas :
- Recherche d'un mot courant présent dans le dictionnaire (vérification de la restitution de la définition).
- Recherche d'un mot contenant des accents ou une casse mixte.
- Recherche d'un mot absent ou invalide (vérification d'une gestion propre sans plantage).
- Vérification du bon fonctionnement de la chaîne complète depuis l'interface jusqu'à l'affichage de la définition.

---

## 6. Bilan et perspectives

Le module **JDict** remplit son rôle de moteur de recherche de définitions au sein de la SAÉ Boggle et s'intègre avec le reste de l'application. Parmi les améliorations envisageables :
- Enrichir les tests unitaires automatisés sur les cas limites de recherche et d'indexation.
- Optimiser davantage le temps de chargement/recherche sur de grands volumes d'entrées et affiner le formatage des définitions affichées.
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include "solver.h"
#include "dictionnary.h"
#include "utils.h"
/* Tout ce dont la récursion a besoin. */
typedef struct {
    FILE* f;
    Entete entete;
    const Grille* g;   
    int min;   
    int* used;
    char* prefixe;
    Arbre trouves;        
    int erreur;
    } Solveur;

/* Lit la cellule d'indice `indice` directement sur le disque. */
static int lire_cellule(Solveur* s, int indice, Cellule* c) {
    long pos = (long) s->entete.taille_entete + (long) indice * (long) s->entete.taille_cellule;
    if (fseek(s->f, pos, SEEK_SET) != 0 || fread(c, sizeof(Cellule), 1, s->f) != 1) {
        s->erreur = 1;
        return 0;
    }
    return 1;}

/* Parcourt les frères à partir de la cellule `debut` pour trouver `lettre`.   Renvoie son indice (et la cellule dans *c), ou NO_INDEX si absente. */
static int chercher_niveau(Solveur* s, int debut, char lettre, Cellule* c) {
    int n = debut;
    while (n != NO_INDEX) {
        if (!lire_cellule(s, n, c)) {
            return NO_INDEX;
        }
        if (c->lettre == lettre) {
            return n;
        }
        n = c->frere;
    }
    return NO_INDEX;}

/* Récursion du prof : `niveau` = première cellule du niveau courant   du dictionnaire, `l` = longueur du préfixe actuel. */
static void solver_rec(Solveur* s, int case_courante, int niveau, int l) {
    if (s->erreur || s->used[case_courante]) {
        return;
    }
    const char* contenu = s->g->cases[case_courante];
    int taille_case = (contenu[1] == '\0') ? 1 : 2;
    Cellule cell;
    int courant = niveau;
    for (int k = 0; k < taille_case; k++) {
        int idx = chercher_niveau(s, courant, contenu[k], &cell);
        if (idx == NO_INDEX) {
            s->prefixe[l] = '\0';
            return;
        }
        s->prefixe[l + k] = contenu[k];
        courant = cell.fils;
    }
    int longueur = l + taille_case;
    s->prefixe[longueur] = '\0';
    if (cell.fin_mot == 1 && longueur >= s->min && arbre_find(&s->trouves, s->prefixe) != 0) {
        printf("%s\n", s->prefixe);
        arbre_insert(&s->trouves, s->prefixe);
    }
    if (cell.fils != NO_INDEX) {
        s->used[case_courante] = 1;
        int voisins[8];
        int nb = grid_voisins(s->g, case_courante, voisins);
        for (int i = 0; i < nb; i++) {
            solver_rec(s, voisins[i], cell.fils, longueur);
        }
        s->used[case_courante] = 0;
    }
    for (int k = 0; k < taille_case; k++) {
        s->prefixe[l + k] = '\0';
    }
}
int solver_resoudre(const Grille* g, const char* chemin_lex, int min) {
    if (g == NULL || g->cases == NULL || chemin_lex == NULL || min < 1) {
        return ERR_ARGS;
    }
    Solveur s;
    memset(&s, 0, sizeof(s));
    s.g = g;
    s.min = min;
    
    s.f = fopen(chemin_lex, "rb");
    if (s.f == NULL) {
        return ERR_FI;
    }
    if (fread(&s.entete, sizeof(Entete), 1, s.f) != 1 || s.entete.taille_entete != (int) sizeof(Entete) || s.entete.taille_cellule != (int) sizeof(Cellule) || s.entete.nb_cellules < 0) {
        fclose(s.f);
        return ERR_FI;
    }
    int nb_cases = g->lignes * g->colonnes;
    s.used = calloc((size_t) nb_cases, sizeof(int));
    s.prefixe = calloc((size_t) (2 * nb_cases + 1), sizeof(char));
    if (s.used == NULL || s.prefixe == NULL) {
        free(s.used);
        free(s.prefixe);
        fclose(s.f);
        return ERR_MEM;
    }
    arbre_init(&s.trouves);
    int racine = (s.entete.nb_cellules > 0) ? 0 : NO_INDEX;
    if (racine != NO_INDEX) {
        for (int i = 0; i < nb_cases; i++) {
            solver_rec(&s, i, racine, 0);
        }
    }
    int code = s.erreur ? ERR_FI : 0;
    arbre_free(&s.trouves);
    free(s.used);
    free(s.prefixe);
    fclose(s.f);
    return code;
}
#include <stdio.h>
#include <string.h>
#include "grid.h"

static int nb_echecs = 0;

/* Affiche OK ou ECHEC pour une vérification. */
static void verifier(int condition, const char* nom) {
    if (condition) {
        printf("OK     %s\n", nom);
    } else {
        printf("ECHEC  %s\n", nom);
        nb_echecs++;
    }
}

/* Vrai si le mot est trouvé et que le chemin vaut exactement attendu[0..n-1]. */
static int chemin_egal(const Grille* g, const char* mot, const int attendu[], int n) {
    int chemin[16];
    int longueur = 0;
    if (!grid_find_path(g, mot, chemin, &longueur)) {
        return 0;
    }
    if (longueur != n) {
        return 0;
    }
    for (int i = 0; i < n; i++) {
        if (chemin[i] != attendu[i]) {
            return 0;
        }
    }
    return 1;
}

/* Vrai si le mot n'est pas trouvé dans la grille. */
static int absent(const Grille* g, const char* mot) {
    int chemin[16];
    int longueur = 0;
    return grid_find_path(g, mot, chemin, &longueur) == 0;
}

int main(void) {
    /* Grille 1 : OUI en 10 5 2, QUE en 8 9 */
    char* cases1[16] = {
        "G", "A", "I", "L",
        "P", "U", "T", "E",
        "QU", "E", "O", "C",
        "B", "D", "F", "H"
    };
    Grille g1;
    if (!grid_remplir(&g1, 4, 4, cases1)) {
        printf("ECHEC  grid_remplir grille 1\n");
        return 1;
    }

    int voisins[8];
    verifier(grid_voisins(&g1, 5, voisins) == 8, "voisins case 5 = 8");
    verifier(grid_voisins(&g1, 0, voisins) == 3, "voisins case 0 = 3");

    int oui[] = {10, 5, 2};
    verifier(chemin_egal(&g1, "OUI", oui, 3), "OUI -> 10 5 2");

    int que[] = {8, 9};
    verifier(chemin_egal(&g1, "QUE", que, 2), "QUE -> 8 9");

    verifier(absent(&g1, "XYZ"), "XYZ absent");
    grid_free(&g1);

    /* Grille 2 : A en 0, QU en 5, K en 8 */
    char* cases2[16] = {
        "A", "X", "X", "X",
        "X", "QU", "X", "X",
        "K", "X", "X", "X",
        "X", "X", "X", "X"
    };
    Grille g2;
    if (!grid_remplir(&g2, 4, 4, cases2)) {
        printf("ECHEC  grid_remplir grille 2\n");
        return 1;
    }

    int k[] = {8};
    verifier(chemin_egal(&g2, "K", k, 1), "K -> 8");

    int aquk[] = {0, 5, 8};
    verifier(chemin_egal(&g2, "AQUK", aquk, 3), "AQUK -> 0 5 8");

    verifier(absent(&g2, "AQUA"), "AQUA refuse (un seul A)");
    verifier(absent(&g2, "AA"), "AA refuse (case non reutilisable)");
    verifier(absent(&g2, "ZZ"), "ZZ absent");
    grid_free(&g2);

    if (nb_echecs == 0) {
        printf("Tous les tests passent.\n");
        return 0;
    }
    printf("%d test(s) en echec.\n", nb_echecs);
    return 1;
}
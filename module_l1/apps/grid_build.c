#include <stdio.h>
#include <stdlib.h>
#include <time.h>
#include "grid.h"
#include "utils.h"

/* grid_build frequences.txt L C */
int main(int argc, char* argv[]) {
    dec_auteur(argc, argv);

    if (argc != 4) {
        return ERR_ARGS;
    }

    int lignes = atoi(argv[2]);
    int colonnes = atoi(argv[3]);
    if (lignes <= 0 || colonnes <= 0) {
        return ERR_ARGS;
    }

    Frequence freq[MAX_LETTRES];
    int nb = 0;
    if (!grid_lire_frequences(argv[1], freq, MAX_LETTRES, &nb)) {
        return ERR_FI;
    }

    Grille g;
    if (!grid_init(&g, lignes, colonnes)) {
        return ERR_MEM;
    }

    srand((unsigned) time(NULL));

    if (!grid_generer(&g, freq, nb)) {
        grid_free(&g);
        return ERR_ARGS;
    }

    grid_afficher(&g);
    grid_free(&g);
    return 0;
}

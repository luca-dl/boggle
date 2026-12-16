#include <stdio.h>
#include <stdlib.h>
#include "grid.h"
#include "solver.h"
#include "utils.h"
/* solve dico.lex min L C cases... */
int main(int argc, char* argv[]) {
    dec_auteur(argc, argv);
    if (argc < 5) {
        return ERR_ARGS;
    }
    char* fin;
    long min = strtol(argv[2], &fin, 10);
    if (*fin != '\0' || min < 1) {
        return ERR_ARGS;
    }
    long lignes = strtol(argv[3], &fin, 10);
    if (*fin != '\0' || lignes < 1 || lignes > 4) {
        return ERR_ARGS;
    }
    long colonnes = strtol(argv[4], &fin, 10);
    if (*fin != '\0' || colonnes < 1 || colonnes > 4) {
        return ERR_ARGS;
    }
    if (argc != 5 + lignes * colonnes) {
        fprintf(stderr, "Erreur : %ld cases attendues.\n", lignes * colonnes);
        return ERR_ARGS;
    }
    Grille g;
    if (!grid_remplir(&g, (int) lignes, (int) colonnes, argv + 5)) {
        return ERR_ARGS;
    }
    int code = solver_resoudre(&g, argv[1], (int) min);
    grid_free(&g);
    return code;
}
#include <stdio.h>
#include <stdlib.h>
#include "grid.h"
#include "utils.h"

int main(int argc, char* argv[]) {
    /* Déclarations. */
    Grille g;
    char* fin_L;
    char* fin_C;
    long L;
    long C;
    long nb_cases;
    int longueur = 0;
    int* chemin = NULL;
    int trouve;

    /* Vérifie qu'il y a au moins MOT, L et C. */
    if (argc < 4) {
        fprintf(stderr, "Erreur : grid_path MOT L C cases...\n");
        return ERR_ARGS;
    }

    /* Convertit L et C en entiers et vérifie qu'ils ne contiennent que des chiffres. */
    L = strtol(argv[2], &fin_L, 10);
    C = strtol(argv[3], &fin_C, 10);
    if (*fin_L != '\0' || *fin_C != '\0') {
        fprintf(stderr, "Erreur : L et C doivent être des entiers.\n");
        return ERR_ARGS;
    }

    /* Refuse des dimensions hors de la plage 1 à 4. */
    if (L < 1 || L > 4 || C < 1 || C > 4) {
        fprintf(stderr, "Erreur : L et C doivent être entre 1 et 4.\n");
        return ERR_ARGS;
    }

    /* Vérifie que le nombre d'arguments correspond exactement à 4 + L * C. */
    nb_cases = L * C;
    if (argc != 4 + nb_cases) {
        fprintf(stderr, "Erreur : %ld cases attendues.\n", nb_cases);
        return ERR_ARGS;
    }

    /* Refuse un mot vide. */
    if (argv[1][0] == '\0') {
        fprintf(stderr, "Erreur : le mot est vide.\n");
        return ERR_ARGS;
    }

    /* Remplit la grille avec les cases passées en arguments, à partir de argv[4]. */
    grid_remplir(&g, (int)L, (int)C, argv + 4);

    /* Alloue le tableau qui recevra les indices du chemin. */
    chemin = malloc((size_t)nb_cases * sizeof(int));
    if (chemin == NULL) {
        grid_free(&g);
        fprintf(stderr, "Erreur : mémoire insuffisante.\n");
        return ERR_MEM;
    }

    /* Cherche le mot dans la grille. */
    trouve = grid_find_path(&g, argv[1], chemin, &longueur);

    /* Affiche les indices du chemin séparés par des espaces si le mot est trouvé. */
    if (trouve == 1) {
        for (int i = 0; i < longueur; i++) {
            printf("%d", chemin[i]);
            if (i < longueur - 1) {
                printf(" ");
            }
        }
        printf("\n");
    }

    /* Libère la mémoire avant de sortir. */
    free(chemin);
    grid_free(&g);

    /* Renvoie 0 si le mot est trouvé, 1 sinon. */
    return (trouve == 1) ? 0 : 1;
}

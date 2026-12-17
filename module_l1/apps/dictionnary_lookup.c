#include <stdio.h>
#include "utils.h"
#include "dictionnary.h"

/* dictionnary_lookup dico.lex MOT
   Code de sortie : 0 mot présent, 1 préfixe seulement, 2 absent,
   254 erreur de fichier ou de lecture. */
int main(int argc, char* argv[]) {
    dec_auteur(argc, argv);

    if (argc != 3) {
        return ERR_ARGS;
    }

    Dictionnaire d;
    if (!dico_ouvrir(&d, argv[1])) {
        return ERR_FI;
    }

    int r = dico_chercher(&d, argv[2]);
    dico_fermer(&d);

    if (r < 0) {
        return ERR_FI;
    }
    return r;
}  
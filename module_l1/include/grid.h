#ifndef GRID_H
#define GRID_H

#define MAX_LETTRES 64

typedef struct {
    int lignes;
    int colonnes;
    char (*cases)[3];
} Grille;

typedef struct {
    char lettre[3];
    int poids;
} Frequence;

int grid_remplir(Grille* g, int lignes, int colonnes, char* cases[]);

int grid_voisins(const Grille* g, int i, int voisins[8]);

int grid_init(Grille* g, int lignes, int colonnes);

void grid_free(Grille* g);

int grid_find_path(const Grille* g,const char* mot,int chemin[],int* longueur_chemin);

int grid_lire_frequences(const char* chemin, Frequence tab[], int max, int* nb);

int grid_generer(Grille* g, const Frequence tab[], int nb);

void grid_afficher(const Grille* g);

#endif

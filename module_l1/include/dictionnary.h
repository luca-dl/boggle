#ifndef DICTIONNARY_H
#define DICTIONNARY_H

#include <stdio.h>

#define NO_INDEX -1
#define LECTURE_ERREUR -2

/* Une cellule de l'arbre. fils et frere sont des indices dans le tableau
   (et non des pointeurs) : c'est ce qui permet de les lire sur disque. */
typedef struct {
    char lettre;
    int fils;
    int frere;
    int fin_mot;
} Cellule;

/* Arbre en mémoire : utilisé UNIQUEMENT par dictionnary_build */
typedef struct {
    Cellule* cellule;
    int nb_mots;
    int capacite;
    int nb_cellules;
} Arbre;

/* En-tête du .lex. taille_entete sert aussi d'offset : les cellules
   commencent juste après l'en-tête. */
typedef struct {
    int taille_entete;
    int nb_mots;
    int nb_cellules;
    int taille_cellule;
} Entete;

/* Dictionnaire ouvert pour la lecture : handle + en-tête, pas d'arbre */
typedef struct {
    FILE* f;
    Entete entete;
} Dictionnaire;

/* --- Construction (dictionnary_build) --- */
int arbre_init(Arbre* arbre);

void arbre_free(Arbre* arbre);

int arbre_insert(Arbre* arbre, const char* mot);

int lex_write(const Arbre* arbre, const char* chemin);

/* --- Lecture sur disque (dictionnary_lookup, solve) --- */
int dico_ouvrir(Dictionnaire* d, const char* chemin);

int dico_lire_cellule(const Dictionnaire* d, int indice, Cellule* c);

int dico_chercher(const Dictionnaire* d, const char* mot);

void dico_fermer(Dictionnaire* d);

int dico_sort(const char* chemin, Arbre* arbre);

int arbre_find(const Arbre* arbre, const char* mot);

#endif
#ifndef SOLVER_H
#define SOLVER_H
#include "grid.h"
/* Affiche tous les mots du dictionnaire (.lex) d'au moins `min` lettres   formables dans la grille, sans doublon.   Renvoie 0 si succès, sinon un code d'erreur de utils.h. */
int solver_resoudre(const Grille* g, const char* chemin_lex, int min);

#endif
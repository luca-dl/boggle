package fr.univ_eiffel.jdict.util;

import java.text.Normalizer;
import java.util.Locale;

public final class WordNormalizer {
    private WordNormalizer() {}

    public static String normalize(String word) {
        if (word == null) {
            return "";
        }
        String decomposed = Normalizer.normalize(word.trim(), Normalizer.Form.NFD);
        String withoutDiacritics = decomposed.replaceAll("\\p{M}+", "");
        return withoutDiacritics.toUpperCase(Locale.ROOT);
    }

    public static boolean isNormalizedQuery(String query) {
        if (query == null || query.isEmpty()) {
            return false;
        }
        return query.equals(normalize(query)) && query.chars().anyMatch(Character::isLetter);
    }
}

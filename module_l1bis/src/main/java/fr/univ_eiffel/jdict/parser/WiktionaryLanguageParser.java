package fr.univ_eiffel.jdict.parser;

import java.util.List;
import java.util.Map;

public interface WiktionaryLanguageParser {
    String getLanguageCode();
    Map<String, List<String>> extractDefinitions(String wikiText);

    static WiktionaryLanguageParser forLanguage(String lang) {
        if ("fr".equalsIgnoreCase(lang)) {
            return new FrenchWiktionaryParser();
        }
        if ("en".equalsIgnoreCase(lang)) {
            return new EnglishWiktionaryParser();
        }
        throw new IllegalArgumentException("Langue non supportee : " + lang);
    }
}

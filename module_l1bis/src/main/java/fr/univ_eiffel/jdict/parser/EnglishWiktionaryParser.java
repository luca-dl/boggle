package fr.univ_eiffel.jdict.parser;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public class EnglishWiktionaryParser implements WiktionaryLanguageParser {
    private static final Pattern HEADING = Pattern.compile("^(={2,6})\\s*(.+?)\\s*\\1\\s*$");
    private static final Set<String> VALID_POS = Set.of(
        "noun", "proper noun", "verb", "adjective", "adverb", "pronoun",
        "preposition", "conjunction", "interjection", "determiner", "article",
        "numeral", "particle", "phrase", "idiom", "proverb"
    );

    @Override
    public String getLanguageCode() {
        return "en";
    }

    @Override
    public Map<String, List<String>> extractDefinitions(String wikiText) {
        Map<String, List<String>> result = new LinkedHashMap<>();
        if (wikiText == null || wikiText.isEmpty()) {
            return result;
        }

        boolean inEnglish = false;
        String currentPos = null;

        for (String rawLine : wikiText.split("\\R")) {
            String line = rawLine.trim();
            Matcher m = HEADING.matcher(line);
            if (m.matches()) {
                int level = m.group(1).length();
                String title = m.group(2).trim();
                if (level == 2) {
                    inEnglish = "English".equalsIgnoreCase(title);
                    currentPos = null;
                } else if (inEnglish) {
                    String lower = title.toLowerCase();
                    currentPos = VALID_POS.contains(lower) ? lower : null;
                }
                continue;
            }

            if (inEnglish && currentPos != null && line.startsWith("#")) {
                if (line.length() > 1 && (line.charAt(1) == '*' || line.charAt(1) == ':' || line.charAt(1) == '#')) {
                    continue;
                }
                String def = line.substring(1).trim();
                if (!def.isEmpty()) {
                    result.computeIfAbsent(currentPos, k -> new ArrayList<>()).add(def);
                }
            }
        }
        return result;
    }
}

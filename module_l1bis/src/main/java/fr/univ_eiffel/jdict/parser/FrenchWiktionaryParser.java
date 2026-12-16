package fr.univ_eiffel.jdict.parser;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public class FrenchWiktionaryParser implements WiktionaryLanguageParser {
    private static final Pattern HEADING = Pattern.compile("^(={2,6})\\s*(.+?)\\s*\\1\\s*$");
    private static final Pattern POS_TEMPLATE = Pattern.compile("\\{\\{S\\|([^|}]+)(?:\\|fr)?[^}]*\\}\\}");
    private static final Set<String> EXCLUDED_SECTIONS = Set.of(
        "étymologie", "prononciation", "anagrammes", "voir aussi", "références",
        "synonymes", "antonymes", "traductions", "dérivés", "apparentés",
        "composés", "variantes", "notes", "abréviations", "homophones", "paronymes"
    );

    @Override
    public String getLanguageCode() {
        return "fr";
    }

    @Override
    public Map<String, List<String>> extractDefinitions(String wikiText) {
        Map<String, List<String>> result = new LinkedHashMap<>();
        if (wikiText == null || wikiText.isEmpty()) {
            return result;
        }

        boolean inFrench = false;
        String currentPos = null;

        for (String rawLine : wikiText.split("\\R")) {
            String line = rawLine.trim();
            Matcher m = HEADING.matcher(line);
            if (m.matches()) {
                int level = m.group(1).length();
                String title = m.group(2).trim();
                if (level == 2) {
                    inFrench = title.contains("{{langue|fr}}");
                    currentPos = null;
                } else if (inFrench) {
                    currentPos = parseFrenchPos(title);
                }
                continue;
            }

            if (inFrench && currentPos != null && line.startsWith("#")) {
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

    private String parseFrenchPos(String headingTitle) {
        Matcher pm = POS_TEMPLATE.matcher(headingTitle);
        String label = pm.find() ? pm.group(1).trim().toLowerCase() : headingTitle.replaceAll("[{}']", "").trim().toLowerCase();
        if (label.isEmpty() || EXCLUDED_SECTIONS.contains(label)) {
            return null;
        }
        if (label.startsWith("flexion ")) {
            label = label.substring("flexion ".length()).trim();
        }
        return label;
    }
}

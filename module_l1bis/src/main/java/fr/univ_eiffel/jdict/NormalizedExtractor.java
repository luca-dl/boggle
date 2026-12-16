package fr.univ_eiffel.jdict;

import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.storage.DictionaryFileInfo;
import fr.univ_eiffel.jdict.storage.DictionaryStorage;
import fr.univ_eiffel.jdict.util.WordNormalizer;

import java.util.Arrays;
import java.util.HashSet;
import java.util.Locale;
import java.util.Set;
import java.util.TreeSet;
import java.util.stream.Collectors;

public class NormalizedExtractor {
    private static final Set<String> DEFAULT_ALLOWED_TYPES = Set.of(
        "nom",
        "nom commun",
        "verbe",
        "adjectif",
        "adverbe",
        "pronom",
        "préposition",
        "conjonction",
        "interjection",
        "déterminant",
        "article"
    );

    public static void main(String[] args) throws Exception {
        if (args.length < 1) {
            System.err.println("Usage: java fr.univ_eiffel.jdict.NormalizedExtractor <definitionsPrefix> [\"type1,type2\"]");
            System.exit(1);
        }

        DictionaryFileInfo info = DictionaryFileInfo.resolve(args[0]);
        DictionaryStorage storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());

        Set<String> allowedTypes = new HashSet<>(DEFAULT_ALLOWED_TYPES);
        if (args.length >= 2 && !args[1].isBlank()) {
            allowedTypes = Arrays.stream(args[1].split(","))
                .map(s -> s.trim().toLowerCase(Locale.ROOT))
                .filter(s -> !s.isEmpty())
                .collect(Collectors.toSet());
        }

        TreeSet<String> uniqueNormalized = new TreeSet<>();
        for (WordEntry entry : storage.readAllEntriesInIndexOrder()) {
            String rawTitle = entry.getTitle();
            if (rawTitle == null || rawTitle.isEmpty()) {
                continue;
            }

            if (Character.isUpperCase(rawTitle.codePointAt(0))) {
                continue;
            }

            if (rawTitle.indexOf('-') >= 0 || rawTitle.indexOf('\'') >= 0 || rawTitle.indexOf('’') >= 0 || rawTitle.indexOf(' ') >= 0) {
                continue;
            }

            boolean match = false;
            for (String pos : entry.getDefinitions().keySet()) {
                String cleanPos = pos.trim().toLowerCase(Locale.ROOT);
                if (allowedTypes.contains(cleanPos)) {
                    match = true;
                    break;
                }
            }

            if (match) {
                String norm = WordNormalizer.normalize(rawTitle);
                if (norm.length() >= 3 && norm.matches("[A-Z]+")) {
                    uniqueNormalized.add(norm);
                }
            }
        }

        for (String w : uniqueNormalized) {
            System.out.println(w);
        }
    }
}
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
    public static void main(String[] args) throws Exception {
        if (args.length < 1) {
            System.err.println("Usage: java fr.univ_eiffel.jdict.NormalizedExtractor <definitionsPrefix> [\"type1,type2\"]");
            System.exit(1);
        }

        DictionaryFileInfo info = DictionaryFileInfo.resolve(args[0]);
        DictionaryStorage storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());

        Set<String> allowedTypes = new HashSet<>();
        if (args.length >= 2 && !args[1].isBlank()) {
            allowedTypes = Arrays.stream(args[1].split(","))
                .map(s -> s.trim().toLowerCase(Locale.ROOT))
                .filter(s -> !s.isEmpty())
                .collect(Collectors.toSet());
        }

        TreeSet<String> uniqueNormalized = new TreeSet<>();
        for (WordEntry entry : storage.readAllEntriesInIndexOrder()) {
            boolean match = allowedTypes.isEmpty();
            if (!match) {
                for (String pos : entry.getDefinitions().keySet()) {
                    if (allowedTypes.contains(pos.toLowerCase(Locale.ROOT))) {
                        match = true;
                        break;
                    }
                }
            }
            if (match) {
                String norm = WordNormalizer.normalize(entry.getTitle());
                if (norm.matches("[A-Z]+")) {
                    uniqueNormalized.add(norm);
                }
            }
        }

        for (String w : uniqueNormalized) {
            System.out.println(w);
        }
    }
}

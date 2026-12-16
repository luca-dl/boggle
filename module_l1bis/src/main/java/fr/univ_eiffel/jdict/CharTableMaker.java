package fr.univ_eiffel.jdict;

import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.storage.DictionaryFileInfo;
import fr.univ_eiffel.jdict.storage.DictionaryStorage;
import fr.univ_eiffel.jdict.util.WordNormalizer;

import java.util.List;
import java.util.Map;
import java.util.TreeMap;

public class CharTableMaker {
    public static void main(String[] args) throws Exception {
        if (args.length < 1) {
            System.err.println("Usage: java fr.univ_eiffel.jdict.CharTableMaker <definitionsPrefix>");
            System.exit(1);
        }

        DictionaryFileInfo info = DictionaryFileInfo.resolve(args[0]);
        DictionaryStorage storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());
        boolean useQuDigram = "fr".equalsIgnoreCase(storage.getLanguage()) || "en".equalsIgnoreCase(storage.getLanguage());

        Map<String, Long> counts = new TreeMap<>();
        long totalTokens = 0;

        for (WordEntry entry : storage.readAllEntriesInIndexOrder()) {
            totalTokens += countText(entry.getTitle(), useQuDigram, counts);
            for (List<String> defs : entry.getDefinitions().values()) {
                for (String def : defs) {
                    totalTokens += countText(def, useQuDigram, counts);
                }
            }
        }

        for (Map.Entry<String, Long> e : counts.entrySet()) {
            long weight = Math.max(1L, Math.round((e.getValue() * 1000.0) / Math.max(1L, totalTokens)));
            System.out.println(e.getKey() + " " + weight);
        }
    }

    private static long countText(String text, boolean useQuDigram, Map<String, Long> counts) {
        String norm = WordNormalizer.normalize(text);
        long added = 0;
        for (int i = 0; i < norm.length(); i++) {
            char c = norm.charAt(i);
            if (c < 'A' || c > 'Z') {
                continue;
            }
            if (useQuDigram && c == 'Q' && i + 1 < norm.length() && norm.charAt(i + 1) == 'U') {
                counts.merge("QU", 1L, Long::sum);
                i++;
            } else {
                counts.merge(String.valueOf(c), 1L, Long::sum);
            }
            added++;
        }
        return added;
    }
}

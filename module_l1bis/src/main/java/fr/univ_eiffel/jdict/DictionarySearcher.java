package fr.univ_eiffel.jdict;

import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.storage.DictionaryFileInfo;
import fr.univ_eiffel.jdict.storage.DictionaryStorage;

import java.util.List;
import java.util.Map;

public class DictionarySearcher {
    public static void main(String[] args) throws Exception {
        if (args.length < 2) {
            System.err.println("Usage: java fr.univ_eiffel.jdict.DictionarySearcher <definitionsPrefix> [yaml:]<mot>");
            System.exit(1);
        }

        DictionaryFileInfo info = DictionaryFileInfo.resolve(args[0]);
        DictionaryStorage storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());

        String rawQuery = args[1];
        boolean yamlFormat = false;
        if (rawQuery.startsWith("yaml:")) {
            yamlFormat = true;
            rawQuery = rawQuery.substring("yaml:".length());
        }

        List<WordEntry> results = storage.search(rawQuery);
        if (results.isEmpty()) {
            System.exit(2);
        }

        for (WordEntry entry : results) {
            if (yamlFormat) {
                System.out.print(formatYaml(entry));
            } else {
                System.out.println(entry.toJsonLine());
            }
        }
    }

    public static String formatYaml(WordEntry entry) {
        StringBuilder sb = new StringBuilder();
        sb.append("title: ").append(escapeYaml(entry.getTitle())).append('\n');
        sb.append("definitions:\n");
        for (Map.Entry<String, List<String>> pos : entry.getDefinitions().entrySet()) {
            sb.append("  ").append(escapeYaml(pos.getKey())).append(":\n");
            for (String def : pos.getValue()) {
                sb.append("    - ").append(escapeYaml(def)).append('\n');
            }
        }
        return sb.toString();
    }

    private static String escapeYaml(String val) {
        return "\"" + val.replace("\\", "\\\\").replace("\"", "\\\"") + "\"";
    }
}

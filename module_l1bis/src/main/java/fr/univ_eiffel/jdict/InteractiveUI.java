package fr.univ_eiffel.jdict;

import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.storage.DictionaryFileInfo;
import fr.univ_eiffel.jdict.storage.DictionaryStorage;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.nio.charset.StandardCharsets;
import java.util.List;

public class InteractiveUI {
    public static void main(String[] args) throws Exception {
        BufferedReader in = new BufferedReader(new InputStreamReader(System.in, StandardCharsets.UTF_8));
        DictionaryStorage storage = null;

        if (args.length >= 1) {
            DictionaryFileInfo info = DictionaryFileInfo.resolve(args[0]);
            storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());
        }

        System.out.println("JDict Interactif - Commandes : open <prefix>, search [yaml:]<mot>, quit");
        String line;
        while ((line = in.readLine()) != null) {
            String trimmed = line.trim();
            if (trimmed.isEmpty()) {
                continue;
            }
            if ("quit".equalsIgnoreCase(trimmed) || "exit".equalsIgnoreCase(trimmed)) {
                break;
            }
            if (trimmed.startsWith("open ")) {
                String prefix = trimmed.substring("open ".length()).trim();
                DictionaryFileInfo info = DictionaryFileInfo.resolve(prefix);
                storage = new DictionaryStorage(info.getDictPath(), info.getIndexPath());
                System.out.println("Dictionnaire charge (" + storage.getLanguage() + ").");
                continue;
            }

            if (storage == null) {
                System.err.println("Aucun dictionnaire ouvert. Utilisez : open <prefix>");
                continue;
            }

            String query = trimmed.startsWith("search ") ? trimmed.substring("search ".length()).trim() : trimmed;
            boolean yaml = false;
            if (query.startsWith("yaml:")) {
                yaml = true;
                query = query.substring("yaml:".length());
            }

            List<WordEntry> results = storage.search(query);
            if (results.isEmpty()) {
                System.out.println("Mot introuvable : " + query);
            } else {
                for (WordEntry entry : results) {
                    if (yaml) {
                        System.out.print(DictionarySearcher.formatYaml(entry));
                    } else {
                        System.out.println(entry.toJsonLine());
                    }
                }
            }
        }
    }
}

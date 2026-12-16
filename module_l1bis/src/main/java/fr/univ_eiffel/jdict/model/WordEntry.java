package fr.univ_eiffel.jdict.model;

import org.json.JSONArray;
import org.json.JSONObject;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

public class WordEntry {
    private final String title;
    private final Map<String, List<String>> definitions;

    public WordEntry(String title, Map<String, List<String>> definitions) {
        this.title = title;
        this.definitions = definitions;
    }

    public String getTitle() {
        return title;
    }

    public Map<String, List<String>> getDefinitions() {
        return definitions;
    }

    public String toJsonLine() {
        JSONObject root = new JSONObject();
        root.put("title", title);
        JSONObject defsObj = new JSONObject();
        for (Map.Entry<String, List<String>> entry : definitions.entrySet()) {
            defsObj.put(entry.getKey(), new JSONArray(entry.getValue()));
        }
        root.put("definitions", defsObj);
        return root.toString();
    }

    public static WordEntry fromJsonLine(String jsonLine) {
        JSONObject root = new JSONObject(jsonLine);
        String title = root.getString("title");
        JSONObject defsObj = root.getJSONObject("definitions");
        Map<String, List<String>> map = new LinkedHashMap<>();
        for (String key : defsObj.keySet()) {
            JSONArray arr = defsObj.getJSONArray(key);
            List<String> list = new ArrayList<>(arr.length());
            for (int i = 0; i < arr.length(); i++) {
                list.add(arr.getString(i));
            }
            map.put(key, list);
        }
        return new WordEntry(title, map);
    }
}

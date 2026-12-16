package fr.univ_eiffel.jdict.storage;

import fr.univ_eiffel.jdict.codec.CompressionCodec;
import fr.univ_eiffel.jdict.model.IndexRecord;
import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.util.WordNormalizer;
import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.ByteArrayOutputStream;
import java.io.DataInputStream;
import java.io.DataOutputStream;
import java.io.FileInputStream;
import java.io.IOException;
import java.io.RandomAccessFile;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;

public class DictionaryStorage {
    public static final byte[] INDEX_MAGIC = "DICTINDX".getBytes(StandardCharsets.US_ASCII);
    public static final int INDEX_HEADER_SIZE = 8;
    public static final int INDEX_ENTRY_SIZE = 8;

    private final Path dictPath;
    private final Path indexPath;
    private final CompressionCodec readCodec;
    private final String language;

    public DictionaryStorage(Path dictPath, Path indexPath) throws IOException {
        this.dictPath = dictPath;
        this.indexPath = indexPath;
        String headerLine = readFirstLine(dictPath);
        JSONObject meta = new JSONObject(headerLine);
        this.language = meta.optString("language", "fr");
        String comp = meta.optString("compression", "none");
        this.readCodec = CompressionCodec.byName(comp);
    }

    public String getLanguage() {
        return language;
    }

    private static String readFirstLine(Path path) throws IOException {
        try (RandomAccessFile raf = new RandomAccessFile(path.toFile(), "r");
             ByteArrayOutputStream baos = new ByteArrayOutputStream()) {
            int b;
            while ((b = raf.read()) != -1 && b != '\n') {
                baos.write(b);
            }
            return baos.toString(StandardCharsets.UTF_8);
        }
    }

    public static void writeIndex(Path indexPath, List<IndexRecord> records) throws IOException {
        try (DataOutputStream dos = new DataOutputStream(Files.newOutputStream(indexPath))) {
            dos.write(INDEX_MAGIC);
            for (IndexRecord rec : records) {
                dos.writeInt(rec.getStartOffset());
                dos.writeInt(rec.getEndOffset());
            }
        }
    }

    public WordEntry readEntryAt(RandomAccessFile dictRaf, int startOffset, int endOffset) throws IOException {
        int len = endOffset - startOffset + 1;
        if (len <= 0) {
            throw new IOException("Bornes d'index invalides : " + startOffset + ".." + endOffset);
        }
        byte[] rawBytes = new byte[len];
        dictRaf.seek(startOffset);
        dictRaf.readFully(rawBytes);

        if ("none".equals(readCodec.getName()) && rawBytes[len - 1] == '\n') {
            rawBytes = Arrays.copyOf(rawBytes, len - 1);
        }
        byte[] jsonBytes = readCodec.decompress(rawBytes);
        String jsonLine = new String(jsonBytes, StandardCharsets.UTF_8);
        return WordEntry.fromJsonLine(jsonLine);
    }

    public List<WordEntry> search(String query) throws IOException {
        List<WordEntry> results = new ArrayList<>();
        if (query == null || query.isBlank()) {
            return results;
        }

        boolean normalizedMode = WordNormalizer.isNormalizedQuery(query);
        String normTarget = WordNormalizer.normalize(query);

        try (RandomAccessFile idxRaf = new RandomAccessFile(indexPath.toFile(), "r");
             RandomAccessFile dictRaf = new RandomAccessFile(dictPath.toFile(), "r")) {

            byte[] magic = new byte[INDEX_HEADER_SIZE];
            idxRaf.readFully(magic);
            if (!Arrays.equals(magic, INDEX_MAGIC)) {
                throw new IOException("En-tete d'index invalide (attendu DICTINDX)");
            }

            long totalRecords = (idxRaf.length() - INDEX_HEADER_SIZE) / INDEX_ENTRY_SIZE;
            if (totalRecords <= 0) {
                return results;
            }

            long low = 0;
            long high = totalRecords - 1;
            long foundPos = -1;

            while (low <= high) {
                long mid = low + (high - low) / 2;
                int[] bounds = readIndexBounds(idxRaf, mid);
                WordEntry entry = readEntryAt(dictRaf, bounds[0], bounds[1]);

                int cmp;
                if (normalizedMode) {
                    cmp = WordNormalizer.normalize(entry.getTitle()).compareTo(normTarget);
                } else {
                    int cmpNorm = WordNormalizer.normalize(entry.getTitle()).compareTo(normTarget);
                    cmp = (cmpNorm != 0) ? cmpNorm : entry.getTitle().compareTo(query);
                }

                if (cmp == 0) {
                    foundPos = mid;
                    break;
                } else if (cmp < 0) {
                    low = mid + 1;
                } else {
                    high = mid - 1;
                }
            }

            if (foundPos == -1) {
                return results;
            }

            if (!normalizedMode) {
                int[] bounds = readIndexBounds(idxRaf, foundPos);
                results.add(readEntryAt(dictRaf, bounds[0], bounds[1]));
                return results;
            }

            long first = foundPos;
            while (first > 0) {
                int[] prevBounds = readIndexBounds(idxRaf, first - 1);
                WordEntry prev = readEntryAt(dictRaf, prevBounds[0], prevBounds[1]);
                if (WordNormalizer.normalize(prev.getTitle()).equals(normTarget)) {
                    first--;
                } else {
                    break;
                }
            }

            for (long pos = first; pos < totalRecords; pos++) {
                int[] bounds = readIndexBounds(idxRaf, pos);
                WordEntry entry = readEntryAt(dictRaf, bounds[0], bounds[1]);
                if (WordNormalizer.normalize(entry.getTitle()).equals(normTarget)) {
                    results.add(entry);
                } else {
                    break;
                }
            }
        }
        return results;
    }

    public List<WordEntry> readAllEntriesInIndexOrder() throws IOException {
        List<WordEntry> all = new ArrayList<>();
        try (DataInputStream dis = new DataInputStream(new BufferedInputStream(new FileInputStream(indexPath.toFile())));
             RandomAccessFile dictRaf = new RandomAccessFile(dictPath.toFile(), "r")) {
            byte[] magic = new byte[INDEX_HEADER_SIZE];
            dis.readFully(magic);
            if (!Arrays.equals(magic, INDEX_MAGIC)) {
                throw new IOException("En-tete d'index invalide");
            }
            long totalRecords = (Files.size(indexPath) - INDEX_HEADER_SIZE) / INDEX_ENTRY_SIZE;
            for (long i = 0; i < totalRecords; i++) {
                int start = dis.readInt();
                int end = dis.readInt();
                all.add(readEntryAt(dictRaf, start, end));
            }
        }
        return all;
    }

    private int[] readIndexBounds(RandomAccessFile idxRaf, long recordIndex) throws IOException {
        idxRaf.seek(INDEX_HEADER_SIZE + recordIndex * INDEX_ENTRY_SIZE);
        int start = idxRaf.readInt();
        int end = idxRaf.readInt();
        return new int[]{start, end};
    }
}

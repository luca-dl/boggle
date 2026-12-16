package fr.univ_eiffel.jdict.storage;

import fr.univ_eiffel.jdict.codec.CompressionCodec;
import java.nio.file.Path;

public class DictionaryFileInfo {
    private final Path dictPath;
    private final Path indexPath;
    private final boolean compressedFlag;

    private DictionaryFileInfo(Path dictPath, Path indexPath, boolean compressedFlag) {
        this.dictPath = dictPath;
        this.indexPath = indexPath;
        this.compressedFlag = compressedFlag;
    }

    public static DictionaryFileInfo resolve(String rawPrefix) {
        boolean compressed = false;
        String clean = rawPrefix;
        if (clean.startsWith("compressed:")) {
            compressed = true;
            clean = clean.substring("compressed:".length());
        }
        if (clean.endsWith(".dict")) {
            clean = clean.substring(0, clean.length() - ".dict".length());
        }
        return new DictionaryFileInfo(Path.of(clean + ".dict"), Path.of(clean + ".index"), compressed);
    }

    public Path getDictPath() {
        return dictPath;
    }

    public Path getIndexPath() {
        return indexPath;
    }

    public CompressionCodec getWriteCodec() {
        return CompressionCodec.byName(compressedFlag ? "zlib" : "none");
    }
}

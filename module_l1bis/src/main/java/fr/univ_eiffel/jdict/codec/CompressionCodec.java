package fr.univ_eiffel.jdict.codec;

import java.io.IOException;

public interface CompressionCodec {
    String getName();
    byte[] compress(byte[] raw) throws IOException;
    byte[] decompress(byte[] compressed) throws IOException;

    static CompressionCodec byName(String name) {
        if ("zlib".equalsIgnoreCase(name)) {
            return new ZlibCompressionCodec();
        }
        return new NoCompressionCodec();
    }
}

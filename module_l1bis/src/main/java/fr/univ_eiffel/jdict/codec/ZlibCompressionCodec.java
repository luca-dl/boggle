package fr.univ_eiffel.jdict.codec;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.util.zip.DataFormatException;
import java.util.zip.Deflater;
import java.util.zip.Inflater;

public class ZlibCompressionCodec implements CompressionCodec {
    @Override
    public String getName() {
        return "zlib";
    }

    @Override
    public byte[] compress(byte[] raw) throws IOException {
        Deflater deflater = new Deflater(Deflater.BEST_COMPRESSION);
        deflater.setInput(raw);
        deflater.finish();
        try (ByteArrayOutputStream baos = new ByteArrayOutputStream(raw.length)) {
            byte[] buffer = new byte[4096];
            while (!deflater.finished()) {
                int count = deflater.deflate(buffer);
                baos.write(buffer, 0, count);
            }
            return baos.toByteArray();
        } finally {
            deflater.end();
        }
    }

    @Override
    public byte[] decompress(byte[] compressed) throws IOException {
        Inflater inflater = new Inflater();
        inflater.setInput(compressed);
        try (ByteArrayOutputStream baos = new ByteArrayOutputStream(compressed.length * 2)) {
            byte[] buffer = new byte[4096];
            while (!inflater.finished()) {
                int count = inflater.inflate(buffer);
                if (count == 0 && inflater.needsInput()) {
                    break;
                }
                baos.write(buffer, 0, count);
            }
            return baos.toByteArray();
        } catch (DataFormatException e) {
            throw new IOException("Erreur de decompression zlib", e);
        } finally {
            inflater.end();
        }
    }
}

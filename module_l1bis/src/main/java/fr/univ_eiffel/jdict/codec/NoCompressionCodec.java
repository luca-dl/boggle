package fr.univ_eiffel.jdict.codec;

public class NoCompressionCodec implements CompressionCodec {
    @Override
    public String getName() {
        return "none";
    }

    @Override
    public byte[] compress(byte[] raw) {
        return raw;
    }

    @Override
    public byte[] decompress(byte[] compressed) {
        return compressed;
    }
}

package fr.univ_eiffel.jdict.model;

import fr.univ_eiffel.jdict.util.WordNormalizer;

public class IndexRecord implements Comparable<IndexRecord> {
    private final String title;
    private final String normalized;
    private final int startOffset;
    private final int endOffset;

    public IndexRecord(String title, int startOffset, int endOffset) {
        this.title = title;
        this.normalized = WordNormalizer.normalize(title);
        this.startOffset = startOffset;
        this.endOffset = endOffset;
    }

    public String getTitle() {
        return title;
    }

    public String getNormalized() {
        return normalized;
    }

    public int getStartOffset() {
        return startOffset;
    }

    public int getEndOffset() {
        return endOffset;
    }

    @Override
    public int compareTo(IndexRecord other) {
        int cmpNorm = this.normalized.compareTo(other.normalized);
        if (cmpNorm != 0) {
            return cmpNorm;
        }
        return this.title.compareTo(other.title);
    }
}

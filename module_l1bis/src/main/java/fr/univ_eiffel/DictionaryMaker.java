package fr.univ_eiffel;

import fr.univ_eiffel.jdict.codec.CompressionCodec;
import fr.univ_eiffel.jdict.model.IndexRecord;
import fr.univ_eiffel.jdict.model.WordEntry;
import fr.univ_eiffel.jdict.parser.WiktionaryLanguageParser;
import fr.univ_eiffel.jdict.storage.DictionaryFileInfo;
import fr.univ_eiffel.jdict.storage.DictionaryStorage;
import org.apache.commons.compress.compressors.bzip2.BZip2CompressorInputStream;
import org.json.JSONObject;

import javax.xml.stream.XMLEventReader;
import javax.xml.stream.XMLInputFactory;
import javax.xml.stream.events.XMLEvent;
import java.io.BufferedInputStream;
import java.io.BufferedOutputStream;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.nio.charset.StandardCharsets;
import java.time.Instant;
import java.time.ZoneOffset;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.Map;

public class DictionaryMaker {
    public static void main(String[] args) throws Exception {
        if (args.length < 2) {
            System.err.println("Usage: cat dump.xml.bz2 | java fr.univ_eiffel.DictionaryMaker <lang> <outputPrefix>");
            System.exit(1);
        }

        String lang = args[0];
        DictionaryFileInfo fileInfo = DictionaryFileInfo.resolve(args[1]);
        WiktionaryLanguageParser parser = WiktionaryLanguageParser.forLanguage(lang);
        CompressionCodec codec = fileInfo.getWriteCodec();

        List<IndexRecord> records = new ArrayList<>();
        int offset = 0;

        try (InputStream rawIn = new BufferedInputStream(System.in);
             BZip2CompressorInputStream bzIn = new BZip2CompressorInputStream(rawIn, true);
             BufferedOutputStream dictOut = new BufferedOutputStream(new FileOutputStream(fileInfo.getDictPath().toFile()))) {

            JSONObject header = new JSONObject();
            header.put("description", "definition file");
            header.put("created_on", DateTimeFormatter.ofPattern("yyyyMMdd'T'HHmmss'Z'").withZone(ZoneOffset.UTC).format(Instant.now()));
            header.put("language", parser.getLanguageCode());
            if (!"none".equals(codec.getName())) {
                header.put("compression", codec.getName());
            }
            byte[] headerBytes = (header.toString() + "\n").getBytes(StandardCharsets.UTF_8);
            dictOut.write(headerBytes);
            offset += headerBytes.length;

            XMLInputFactory factory = XMLInputFactory.newInstance();
            factory.setProperty(XMLInputFactory.IS_SUPPORTING_EXTERNAL_ENTITIES, Boolean.FALSE);
            factory.setProperty(XMLInputFactory.SUPPORT_DTD, Boolean.FALSE);
            XMLEventReader reader = factory.createXMLEventReader(bzIn, "UTF-8");

            boolean inPage = false;
            String currentTag = null;
            StringBuilder titleBuf = new StringBuilder();
            StringBuilder nsBuf = new StringBuilder();
            StringBuilder textBuf = new StringBuilder();

            while (reader.hasNext()) {
                XMLEvent event = reader.nextEvent();
                if (event.isStartElement()) {
                    String localName = event.asStartElement().getName().getLocalPart();
                    if ("page".equals(localName)) {
                        inPage = true;
                        titleBuf.setLength(0);
                        nsBuf.setLength(0);
                        textBuf.setLength(0);
                    } else if (inPage) {
                        currentTag = localName;
                    }
                } else if (event.isCharacters() && inPage && currentTag != null) {
                    String data = event.asCharacters().getData();
                    switch (currentTag) {
                        case "title" -> titleBuf.append(data);
                        case "ns" -> nsBuf.append(data);
                        case "text" -> textBuf.append(data);
                    }
                } else if (event.isEndElement()) {
                    String localName = event.asEndElement().getName().getLocalPart();
                    if (localName.equals(currentTag)) {
                        currentTag = null;
                    }
                    if ("page".equals(localName) && inPage) {
                        inPage = false;
                        if ("0".equals(nsBuf.toString().trim())) {
                            String title = titleBuf.toString().trim();
                            Map<String, List<String>> defs = parser.extractDefinitions(textBuf.toString());
                            if (!title.isEmpty() && !defs.isEmpty()) {
                                WordEntry entry = new WordEntry(title, defs);
                                byte[] rawLine = entry.toJsonLine().getBytes(StandardCharsets.UTF_8);
                                byte[] stored = codec.compress(rawLine);

                                int startOffset = offset;
                                dictOut.write(stored);
                                int endOffset = offset + stored.length - 1;
                                offset += stored.length;

                                if ("none".equals(codec.getName())) {
                                    dictOut.write('\n');
                                    offset += 1;
                                }
                                records.add(new IndexRecord(title, startOffset, endOffset));
                            }
                        }
                    }
                }
            }
        }

        Collections.sort(records);
        DictionaryStorage.writeIndex(fileInfo.getIndexPath(), records);
    }
}

<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use DOMElement;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use Throwable;

final class BibleImporter
{
    private const BOOKS = [
        'Gen', 'Exod', 'Lev', 'Num', 'Deut', 'Josh', 'Judg', 'Ruth',
        '1Sam', '2Sam', '1Kgs', '2Kgs', '1Chr', '2Chr', 'Ezra', 'Neh',
        'Esth', 'Job', 'Ps', 'Prov', 'Eccl', 'Song', 'Isa', 'Jer', 'Lam',
        'Ezek', 'Dan', 'Hos', 'Joel', 'Amos', 'Obad', 'Jonah', 'Mic', 'Nah',
        'Hab', 'Zeph', 'Hag', 'Zech', 'Mal', 'Matt', 'Mark', 'Luke', 'John',
        'Acts', 'Rom', '1Cor', '2Cor', 'Gal', 'Eph', 'Phil', 'Col',
        '1Thess', '2Thess', '1Tim', '2Tim', 'Titus', 'Phlm', 'Heb', 'Jas',
        '1Pet', '2Pet', '1John', '2John', '3John', 'Jude', 'Rev',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    /** @return array{books: int, chapters: int, verses: int} */
    public function import(string $edition, string $xml, array $metadata): array
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $edition) || strlen($edition) > 64) {
            throw new RuntimeException('Invalid Bible edition identifier.');
        }
        $document = OsisChapter::document($xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('o', 'http://www.bibletechnologies.net/2003/OSIS/namespace');
        $work = $xpath->evaluate('string(/o:osis/o:osisText/@osisIDWork)');
        if ($work !== $metadata['work']) {
            throw new RuntimeException('OSIS work does not match the selected edition.');
        }
        $credit = trim($xpath->evaluate('string(/o:osis/o:osisText/o:header/o:work[@osisWork="'
            . $work . '"]/o:rights)'));
        if ($credit === '') {
            throw new RuntimeException('OSIS attribution is missing.');
        }
        $existing = [];
        foreach ($this->db->table('bible_books_v')->get()->getResultArray() as $row) {
            $existing[(int) $row['global_book_id']] = $row;
        }
        $books = [];
        $chapters = [];
        $verses = [];
        foreach ($xpath->query('/o:osis/o:osisText/o:div//o:div[@type="book"]') as $node) {
            $osisId = $node->getAttribute('osisID');
            $position = array_search($osisId, self::BOOKS, true);
            $id = $position === false ? 0 : $position + 1;
            if (! isset($existing[$id]) || isset($books[$id])) {
                throw new RuntimeException('Unknown or duplicate OSIS book: ' . $osisId);
            }
            $book = $existing[$id];
            $title = trim($xpath->evaluate('string(o:title[@type="main"])', $node));
            if ($title === '') {
                throw new RuntimeException('OSIS book title is missing: ' . $osisId);
            }
            $count = 0;
            foreach ($node->childNodes as $chapter) {
                if (! $chapter instanceof DOMElement || $chapter->localName === 'title') {
                    continue;
                }
                $count++;
                if ($chapter->localName !== 'chapter' || $chapter->getAttribute('osisID') !== $osisId . '.' . $count) {
                    throw new RuntimeException('Unexpected OSIS chapter order: ' . $osisId);
                }
                $chapterDocument = new DOMDocument();
                $chapterDocument->appendChild($chapterDocument->importNode($chapter, true));
                $chapterXml = $chapterDocument->saveXML();
                if ($chapterXml === false) {
                    throw new RuntimeException('Unable to serialize OSIS chapter.');
                }
                $texts = (new OsisChapter($chapterXml))->verses();
                if ($texts === [] || ! array_filter(array_keys($texts))) {
                    throw new RuntimeException('Empty OSIS chapter: ' . $osisId . '.' . $count);
                }
                $key = ['edition_id' => $edition, 'bible_book_id' => $id, 'chapter' => $count];
                $chapters[] = $key + ['osis_xml' => $chapterXml];
                foreach ($texts as $number => $text) {
                    $verses[] = $key + ['verse' => $number, 'text' => $text];
                }
            }
            $books[$id] = [
                'edition_id' => $edition, 'bible_book_id' => $id, 'global_book_id' => $id,
                'osis_id' => $osisId, 'identifier' => $book['identifier'],
                'name' => $book['name'], 'abbreviation' => $book['abbreviation'],
                'complete_name' => $title, 'chapters' => $count,
                'is_new_testament' => $book['is_new_testament'],
            ];
        }
        $counts = [
            'books' => count($books), 'chapters' => count($chapters),
            'verses' => count(array_filter($verses, static fn (array $row): bool => $row['verse'] > 0)),
        ];
        foreach ($counts as $key => $count) {
            if ($count < 1 || $count !== $metadata[$key]) {
                throw new RuntimeException('OSIS ' . $key . ' count mismatch: ' . $count . ' instead of ' . $metadata[$key]);
            }
        }
        if (! $this->db->transException(true)->transBegin()) {
            throw new RuntimeException('Unable to start Bible import transaction.');
        }
        try {
            $this->db->table('bible_editions')->where('edition_id', $edition)->delete();
            $this->db->table('bible_editions')->insert([
                'edition_id' => $edition, 'name' => $metadata['name'], 'revision' => $metadata['revision'],
                'source_url' => $metadata['source_url'], 'licence' => $metadata['licence'],
                'licence_url' => $metadata['licence_url'], 'credit' => $credit,
                'source_sha256' => hash('sha256', $xml),
            ]);
            $this->db->table('bible_edition_books')->insertBatch(array_values($books));
            $this->db->table('bible_edition_chapters')->insertBatch($chapters, null, 20);
            $this->db->table('bible_edition_verses')->insertBatch($verses);
            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Bible import transaction failed.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
        return $counts;
    }
}

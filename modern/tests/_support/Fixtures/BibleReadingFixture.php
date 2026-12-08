<?php

namespace Tests\Support\Fixtures;

use CodeIgniter\Database\BaseConnection;
use LogicException;

final class BibleReadingFixture
{
    public static function load(BaseConnection $db, bool $withCitations = false): void
    {
        if ($db->database !== 'econcordance_read_tests' || $db->DBPrefix !== '') {
            throw new LogicException('Bible fixtures require the dedicated econcordance_read_tests database without a prefix.');
        }

        foreach (['bible_verses', 'bible_books', 'bible_books_global', 'bible_books_categories'] as $table) {
            $db->table($table)->emptyTable();
        }

        $db->table('bible_books_categories')->insert(['category_id' => 1, 'name' => 'Test']);

        foreach ([
            [1, 'Genèse', 'genese', 3, 0],
            [19, 'Psaumes', 'psaumes', 150, 0],
            [40, 'Matthieu', 'matthieu', $withCitations ? 18 : 1, 1],
            ...($withCitations ? [[43, 'Jean', 'jean', 1, 1]] : []),
            [65, 'Jude', 'jude', 1, 1],
        ] as [$id, $name, $identifier, $chapters, $testament]) {
            $db->table('bible_books_global')->insert([
                'global_book_id' => $id,
                'name' => $name,
                'is_new_testament' => $testament,
                'category_id' => 1,
            ]);
            $db->table('bible_books')->insert([
                'bible_book_id' => $id,
                'name' => $name,
                'abbreviation' => $identifier,
                'complete_name' => $name,
                'identifier' => $identifier,
                'chapters' => $chapters,
                'bible_id' => 1,
                'global_book_id' => $id,
            ]);
        }

        foreach ([
            [1, 1, 2, 'Texte fictif deux.'],
            [1, 1, 1, 'Texte fictif un : <script>alert("test")</script> & [note].'],
            [1, 1, 0, '<b>En-tête fictif</b>'],
            [1, 2, 1, "Texte fictif avec accent : été.\nSuite fictive."],
            [19, 1, 1, 'Texte fictif pour un psaume.'],
            [40, 1, 1, 'Texte fictif pour Matthieu.'],
            ...($withCitations ? array_map(static fn ($n) => [40, 18, $n, 'Matthieu fictif ' . $n], range(20, 23)) : []),
            ...($withCitations ? array_map(static fn ($n) => [43, 1, $n, 'Jean fictif ' . $n], range(1, 10)) : []),
            [65, 1, 1, 'Texte fictif pour Jude.'],
        ] as $index => [$book, $chapter, $verse, $text]) {
            $db->table('bible_verses')->insert([
                'bible_verse_id' => $index + 1,
                'bible_book_id' => $book,
                'chapter' => $chapter,
                'verse' => $verse,
                'text' => $text,
                'text_strict' => $text,
            ]);
        }

        self::loadEdition($db, 'darby');
        self::loadEdition($db, 'darby-revisee');
    }

    public static function loadEdition(BaseConnection $db, string $edition): void
    {
        if ($db->database !== 'econcordance_read_tests' || $db->DBPrefix !== '') {
            throw new LogicException('Bible edition fixtures require the dedicated test database.');
        }
        $db->table('bible_editions')->where('edition_id', $edition)->delete();
        $db->table('bible_editions')->insert([
            'edition_id' => $edition, 'name' => $edition === 'darby' ? 'Darby' : 'Darby révisée',
            'revision' => 'Édition fictive', 'source_url' => 'https://example.com/bible.xml',
            'licence' => 'Licence fictive', 'licence_url' => 'https://example.com/licence',
            'credit' => 'Éditeur fictif', 'source_sha256' => str_repeat('0', 64),
        ]);
        $osis = [1 => 'Gen', 19 => 'Ps', 40 => 'Matt', 43 => 'John', 65 => 'Jude'];
        foreach ($db->table('bible_books_v')->orderBy('global_book_id')->get()->getResultArray() as $book) {
            $id = (int) $book['bible_book_id'];
            $db->table('bible_edition_books')->insert([
                'edition_id' => $edition, 'bible_book_id' => $id, 'global_book_id' => $book['global_book_id'],
                'osis_id' => $osis[$id], 'identifier' => $book['identifier'], 'name' => $book['name'],
                'abbreviation' => $book['abbreviation'], 'complete_name' => $book['complete_name'],
                'chapters' => $book['chapters'], 'is_new_testament' => $book['is_new_testament'],
            ]);
            for ($chapter = 1; $chapter <= (int) $book['chapters']; $chapter++) {
                $rows = $db->table('bible_verses')->where('bible_book_id', $id)->where('chapter', $chapter)
                    ->orderBy('verse')->get()->getResultArray();
                if ($rows === []) {
                    continue;
                }
                $xml = '<chapter xmlns="http://www.bibletechnologies.net/2003/OSIS/namespace" osisID="'
                    . $osis[$id] . '.' . $chapter . '">';
                foreach ($rows as &$row) {
                    if ($edition !== 'darby') {
                        $row['text'] = 'Révision fictive : ' . $row['text'];
                    }
                    $text = htmlspecialchars($row['text'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    if ((int) $row['verse'] === 0) {
                        $xml .= '<title>' . $text . '</title>';
                    } else {
                        $ref = $osis[$id] . '.' . $chapter . '.' . $row['verse'];
                        $xml .= '<p><verse sID="' . $ref . '" osisID="' . $ref . '" n="' . $row['verse'] . '"/>'
                            . $text . '<verse eID="' . $ref . '"/></p>';
                    }
                }
                unset($row);
                $xml .= '</chapter>';
                $key = ['edition_id' => $edition, 'bible_book_id' => $id, 'chapter' => $chapter];
                $db->table('bible_edition_chapters')->insert($key + ['osis_xml' => $xml]);
                foreach ($rows as $row) {
                    $data = $key + ['verse' => $row['verse'], 'text' => $row['text']];
                    if ($edition === 'darby') {
                        $data['bible_verse_id'] = $row['bible_verse_id'];
                    }
                    $db->table('bible_edition_verses')->insert($data);
                }
            }
        }
    }
}

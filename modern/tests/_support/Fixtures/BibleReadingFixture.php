<?php

namespace Tests\Support\Fixtures;

use CodeIgniter\Database\BaseConnection;
use LogicException;

final class BibleReadingFixture
{
    public static function load(BaseConnection $db): void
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
            [40, 'Matthieu', 'matthieu', 1, 1],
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
    }
}

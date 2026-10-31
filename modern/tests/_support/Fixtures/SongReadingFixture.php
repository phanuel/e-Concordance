<?php

namespace Tests\Support\Fixtures;

use CodeIgniter\Database\BaseConnection;
use LogicException;

final class SongReadingFixture
{
    public static function load(BaseConnection $db): void
    {
        if ($db->database !== 'econcordance_read_tests' || $db->DBPrefix !== '') {
            throw new LogicException('Song fixtures require the dedicated econcordance_read_tests database without a prefix.');
        }

        foreach (['song_verses', 'songs', 'hymn_books', 'languages', 'persons', 'song_meters', 'song_melodies'] as $table) {
            $db->table($table)->emptyTable();
        }

        $db->table('languages')->insertBatch([
            ['language_id' => 1, 'name' => 'Français', 'name_fr' => 'Français', 'abbreviation' => 'FR'],
            ['language_id' => 2, 'name' => 'English', 'name_fr' => 'Anglais', 'abbreviation' => 'EN'],
        ]);
        $db->table('hymn_books')->insertBatch([
            ['hymn_book_id' => 1, 'name' => 'Recueil fictif', 'identifier' => 'hymnes-et-cantiques', 'language_id' => 1],
            ['hymn_book_id' => 2, 'name' => 'Enfants fictif', 'identifier' => 'cantiques-pour-les-enfants', 'language_id' => 1],
            ['hymn_book_id' => 3, 'name' => 'Vide', 'identifier' => 'vide', 'language_id' => 1],
        ]);
        $db->table('persons')->insertBatch([
            ['person_id' => 1, 'first_name' => 'Auteur', 'last_name' => '<Test>', 'birth_year' => 1800, 'death_year' => null],
            ['person_id' => 2, 'first_name' => 'Second', 'last_name' => 'Auteur', 'birth_year' => null, 'death_year' => 1900],
        ]);
        $db->table('song_meters')->insert(['song_meter_id' => 1, 'meter' => '8.8.8.8', 'digits' => 4]);
        $db->table('song_melodies')->insert([
            'song_melody_id' => 1, 'name1' => 'Mélodie fictive', 'name2' => 'Autre mélodie',
            'author_person_id' => 2, 'remarks' => 'Note musicale.',
        ]);
        foreach ([[1, 1, 1], [2, 1, 3], [3, 2, 1]] as [$id, $book, $number]) {
            $db->table('songs')->insert([
                'song_id' => $id, 'hymn_book_id' => $book, 'song_number' => $number,
                'song_melody_id' => 1, 'song_meter_id' => 1, 'song_theme_id' => 0,
                'author_person_id' => 1, 'author_person2_id' => 2,
                'remarks' => "Remarque fictive.\nSuite.", 'pdf_file' => 'test-' . $id . '.pdf',
            ]);
        }
        foreach ([
            [1, 2, "Deuxième strophe fictive.\nSuite."],
            [1, 0, 'Refrain fictif.'],
            [1, 1, 'Première ligne fictive <script>test</script>.'],
            [2, 1, 'Cantique trois fictif.'],
            [3, 1, 'Texte enfants fictif.'],
        ] as $index => [$song, $verse, $text]) {
            $db->table('song_verses')->insert([
                'song_verse_id' => $index + 1, 'song_id' => $song, 'verse' => $verse,
                'text' => $text, 'language_id' => 1,
            ]);
        }
        $db->table('song_verses')->insert([
            'song_verse_id' => 6, 'song_id' => 1, 'verse' => 1,
            'text' => 'English excluded.', 'language_id' => 2,
        ]);
    }
}

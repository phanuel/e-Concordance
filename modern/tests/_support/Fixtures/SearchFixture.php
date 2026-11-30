<?php

namespace Tests\Support\Fixtures;

use CodeIgniter\Database\BaseConnection;

final class SearchFixture
{
    public static function load(BaseConnection $db): void
    {
        BibleReadingFixture::load($db);
        $db->table('bible_verses')->where('bible_verse_id', 4)->delete();
        SongReadingFixture::load($db);
        foreach (['verbs_flections', 'verbs_infinitive'] as $table) {
            $db->table($table)->emptyTable();
        }
        $db->table('verbs_infinitive')->insert([
            'verb_infinitive_id' => 1, 'verb' => 'chanter', 'stem' => 'chant',
            'model_verb_id' => 1, 'language_id' => 1,
        ]);
        $db->table('verbs_flections')->insertBatch([
            ['verb_flection_id' => 1, 'verb_infinitive_id' => 1, 'verb_tense_id' => 1, 'person' => 1, 'ending' => 'e'],
            ['verb_flection_id' => 2, 'verb_infinitive_id' => 1, 'verb_tense_id' => 1, 'person' => 2, 'ending' => 'é'],
            ['verb_flection_id' => 3, 'verb_infinitive_id' => 1, 'verb_tense_id' => 1, 'person' => 3, 'ending' => 'ons'],
        ]);
        foreach ([
            'École fictive', 'école fictive', 'Ecole fictive', 'ecole fictive',
            "sentinelle fictive\nnuit fictive", 'nuits fictives sentinelles',
            'nuit fictive, sentinelle fictive', 'chante fictif', 'chanté fictif',
            'Chante fictif', 'chanter fictif', 'enchante fictif', 'chanteurs fictifs',
            '100%_fictif [test]+ a.b', '100XXfictif testtt axb',
        ] as $index => $text) {
            $db->table('bible_verses')->insert([
                'bible_verse_id' => 100 + $index, 'bible_book_id' => 1, 'chapter' => 1,
                'verse' => 10 + $index, 'text' => $text, 'text_strict' => $text,
            ]);
            $db->table('song_verses')->insert([
                'song_verse_id' => 100 + $index, 'song_id' => 1,
                'verse' => 10 + $index, 'text' => $text, 'language_id' => 1,
            ]);
        }
        for ($index = 1; $index <= 26; $index++) {
            $text = 'paginationfictive numéro ' . $index;
            $db->table('bible_verses')->insert([
                'bible_verse_id' => 200 + $index, 'bible_book_id' => 1, 'chapter' => 2,
                'verse' => $index, 'text' => $text, 'text_strict' => $text,
            ]);
            $db->table('song_verses')->insert([
                'song_verse_id' => 200 + $index, 'song_id' => 2,
                'verse' => $index, 'text' => $text, 'language_id' => 1,
            ]);
        }
        $db->table('bible_verses')->insert([
            'bible_verse_id' => 300, 'bible_book_id' => 1, 'chapter' => 2, 'verse' => 50,
            'text' => '[marqueur] Texte affiché <script>fictif</script>.',
            'text_strict' => 'Texte affiché fictif.',
        ]);
        $db->table('song_verses')->insert([
            'song_verse_id' => 300, 'song_id' => 3, 'verse' => 10,
            'text' => 'paginationfictive autre recueil', 'language_id' => 1,
        ]);
        BibleReadingFixture::loadEdition($db, 'darby');
        BibleReadingFixture::loadEdition($db, 'darby-revisee');
    }
}

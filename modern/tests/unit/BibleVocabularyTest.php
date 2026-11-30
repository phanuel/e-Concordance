<?php

namespace Tests\Unit;

use App\Libraries\BibleVocabulary;
use CodeIgniter\Test\CIUnitTestCase;

final class BibleVocabularyTest extends CIUnitTestCase
{
    public function testVocabularyUsesFrequentSpellingAndRanksByFrequency(): void
    {
        $words = BibleVocabulary::words([
            'Jésus aime. Jésus aime Jésus. JÉSUS dit : Amour.',
            'amour amour. Éternel éternel éternel.',
        ]);
        $this->assertSame(['Jésus', 'amour', 'éternel', 'aime', 'dit'], $words);
    }

    public function testTokenizationExcludesNumbersPunctuationAndSingleLetters(): void
    {
        $this->assertSame(['amour', 'bien', 'aimé', 'au', 'cœur', 'lumière'], BibleVocabulary::words([
            "l’amour d'amour, bien-aimé ; 123 — a ! au cœur lumière bien.",
        ]));
    }
}

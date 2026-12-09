<?php

use App\Libraries\OsisChapter;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class OsisChapterTest extends CIUnitTestCase
{
    private function chapter(string $content, string $osisID = 'Gen.1'): OsisChapter
    {
        return new OsisChapter('<chapter xmlns="http://www.bibletechnologies.net/2003/OSIS/namespace" osisID="'
            . $osisID . '">' . $content . '</chapter>');
    }

    /** @return array<int, string> The text that annotation offsets count, per verse. */
    private static function annotatedText(string $html): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NOERROR);
        $texts = [];
        foreach ((new DOMXPath($document))->query('//*[@data-verse]') as $span) {
            $verse = (int) $span->getAttribute('data-verse');
            $texts[$verse] = ($texts[$verse] ?? '') . $span->textContent;
        }
        return $texts;
    }

    /** @return array<string, array{string, list<int>, string}> */
    public static function psalmTitles(): array
    {
        return [
            'title followed by the verse text' => ['
                <lg>
                  <l>
                    <verse sID="Ps.1.1" osisID="Ps.1.1" n="1"/>
                    <hi type="italic">Psaume de David.</hi> L’Éternel est mon berger.
                    <verse eID="Ps.1.1"/>
                  </l>
                </lg>', [1], 'berger'],
            'title over whole verses' => ['
                <lg>
                  <l>
                    <verse sID="Ps.1.1" osisID="Ps.1.1" n="1"/>
                    *<note n="a">voir 2 Samuel 22.</note><hi type="italic">Au chef de musique ;</hi>
                    <verse eID="Ps.1.1"/>
                    <verse sID="Ps.1.2" osisID="Ps.1.2" n="2"/>
                    <hi type="italic">lorsque Nathan vint.</hi>
                    <verse eID="Ps.1.2"/>
                    <verse sID="Ps.1.3" osisID="Ps.1.3" n="3"/>
                    <hi type="italic">Il dit :</hi> Use de grâce.
                    <verse eID="Ps.1.3"/>
                  </l>
                </lg>', [1, 2], 'Il dit'],
        ];
    }

    #[DataProvider('psalmTitles')]
    public function testPsalmTitleGetsItsOwnLineWithoutMovingAnnotationOffsets(string $content, array $titleVerses, string $body): void
    {
        $psalm = $this->chapter($content, 'Ps.1');
        $html = $psalm->render('');
        $this->assertSame(1, preg_match('~^\s*<p class="psalm-title">(.*?)</p>\s*<div class="poetry">~s', $html, $title));
        foreach ([1, 2, 3] as $verse) {
            $this->assertSame(in_array($verse, $titleVerses, true), str_contains($title[1], 'id="verse' . $verse . '"'));
        }
        $this->assertStringNotContainsString($body, $title[1]);
        $this->assertStringContainsString($body, $html);

        $other = $this->chapter(str_replace('"Ps.', '"Prov.', $content), 'Prov.1');
        $this->assertStringNotContainsString('psalm-title', $other->render(''));
        $this->assertSame(self::annotatedText($other->render('')), self::annotatedText($html));
        $this->assertSame($other->verses(), $psalm->verses());
    }

    public function testPsalmWithoutLeadingTitleIsUnchanged(): void
    {
        $content = '<lg><l><verse sID="Ps.1.1" osisID="Ps.1.1" n="1"/>Bienheureux <hi type="italic">l’homme</hi>'
            . '<verse eID="Ps.1.1"/></l></lg>';
        $this->assertSame($this->chapter(str_replace('"Ps.', '"Prov.', $content), 'Prov.1')->render(''),
            $this->chapter($content, 'Ps.1')->render(''));
    }

    public function testParagraphsVerseMilestonesFormattingAndNotesArePreserved(): void
    {
        $chapter = $this->chapter('<title type="chapter">Chapitre 1</title><p>'
            . '<verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>Texte <hi type="italic">fictif</hi>'
            . '<note n="a">notefictive <reference osisRef="Gen.1.2">renvoi</reference></note>.'
            . '<verse eID="Gen.1.1"/> '
            . '<verse sID="Gen.1.2" osisID="Gen.1.2" n="2"/>Suite fictive.<verse eID="Gen.1.2"/></p>');
        $this->assertSame([1 => 'Texte fictif.', 2 => 'Suite fictive.'], $chapter->verses());
        $html = $chapter->render('bible/read/genese/1', [2], 'darby-revisee');
        $this->assertSame(1, substr_count($html, '<p'));
        $this->assertStringNotContainsString('Chapitre 1', $html);
        $this->assertStringContainsString('<em><span data-verse="1">fictif</span></em>', $html);
        $this->assertStringContainsString('id="verse2" class="verse selected verse-number"', $html);
        $this->assertStringContainsString(esc(\App\Models\BibleRepository::url('bible/read/genese/1/2', 'darby-revisee'), 'attr'), $html);
        $this->assertStringContainsString('href="#note1"', $html);
        $this->assertStringContainsString('id="note1"', $html);
        $this->assertStringContainsString('href="#note-ref1"', $html);
        $this->assertStringContainsString('notefictive', $html);
    }

    public function testPoeticLinesAndContinuationDoNotJoinSearchWords(): void
    {
        $chapter = $this->chapter('<lg><l><verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>Première</l>'
            . '<l>ligne<m/>suite<verse eID="Gen.1.1"/></l></lg>');
        $this->assertSame([1 => 'Première ligne suite'], $chapter->verses());
        $html = $chapter->render('');
        $this->assertSame(2, substr_count($html, 'class="poetry-line"'));
        $this->assertStringContainsString('<br>', $html);
        $this->assertSame(1, substr_count($html, 'id="verse1"'));
    }

    public function testSourceTextCannotInjectHtml(): void
    {
        $chapter = $this->chapter('<p><verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>'
            . '&lt;script&gt;fictif&lt;/script&gt;<verse eID="Gen.1.1"/></p>');
        $this->assertStringContainsString('&lt;script&gt;', $chapter->render(''));
        $this->assertStringNotContainsString('<script>', $chapter->render(''));
    }

    public function testUnmatchedMilestoneIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->chapter('<p><verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>Texte'
            . '<verse eID="Gen.1.2"/></p>')->verses();
    }

    public function testUnsupportedMarkupIsRejectedRatherThanSilentlyDiscarded(): void
    {
        $this->expectException(RuntimeException::class);
        $this->chapter('<script>fictif</script>')->verses();
    }

    public function testExternalEntitiesAreRejected(): void
    {
        $this->expectException(RuntimeException::class);
        OsisChapter::document('<!DOCTYPE chapter [<!ENTITY test SYSTEM "file:///etc/passwd">]><chapter>&test;</chapter>');
    }
}

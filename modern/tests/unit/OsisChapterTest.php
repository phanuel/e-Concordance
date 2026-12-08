<?php

use App\Libraries\OsisChapter;
use CodeIgniter\Test\CIUnitTestCase;

final class OsisChapterTest extends CIUnitTestCase
{
    private function chapter(string $content): OsisChapter
    {
        return new OsisChapter('<chapter xmlns="http://www.bibletechnologies.net/2003/OSIS/namespace" osisID="Gen.1">'
            . $content . '</chapter>');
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
        $this->assertSame(2, substr_count($html, '<p'));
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

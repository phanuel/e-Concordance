<?php

namespace Tests\Unit;

use App\Libraries\SearchText;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class SearchTextTest extends CIUnitTestCase
{
    public function testQuotedExpressionsPreservePunctuationAndInternalSpacing(): void
    {
        $this->assertSame(
            ['amour', 'vie éternelle', 'a.b, deux  mots!', 'prochain'],
            SearchText::terms('amour, "vie éternelle" "a.b, deux  mots!" prochain!'),
        );
        $this->assertSame(['amour', 'prochain'], SearchText::terms('amour , ! prochain'));
        $this->assertSame(['école'], SearchText::terms("e\u{0301}cole"));
    }

    public static function invalidExpressions(): array
    {
        return [['amour "vie'], ['amour ""'], ['"   "']];
    }

    #[DataProvider('invalidExpressions')]
    public function testInvalidQuotedExpressionsAreRejected(string $text): void
    {
        $this->expectException(InvalidArgumentException::class);
        SearchText::terms($text);
    }
}

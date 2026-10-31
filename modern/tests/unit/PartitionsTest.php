<?php

use App\Libraries\Partitions;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PartitionsTest extends CIUnitTestCase
{
    /** @return list<array{string, bool}> */
    public static function filenames(): array
    {
        return [
            ['cantique-001.pdf', true], ['Cantique_1.PDF', true], ['1.version.pdf', true],
            ['', false], ['../secret.pdf', false], ['sub/song.pdf', false],
            ['song..pdf', false], ['song.php', false], ['.song.pdf', false],
            ['song.pdf?x=1', false], ["song\0.pdf", false], ['song\\name.pdf', false],
            ['song name.pdf', false], ['song%2f.pdf', false],
        ];
    }

    #[DataProvider('filenames')]
    public function testFilenameValidation(string $filename, bool $expected): void
    {
        $this->assertSame($expected, Partitions::validFilename($filename));
    }

    public function testOnlyReadableFilesWithinThePartitionDirectoryAreAvailable(): void
    {
        $directory = sys_get_temp_dir() . '/econcordance-pdf-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory));
        try {
            $this->assertNotFalse(file_put_contents($directory . '/song.pdf', "%PDF-1.4\n"));
            $this->assertTrue(mkdir($directory . '/folder.pdf'));
            $this->assertTrue(symlink($directory . '/song.pdf', $directory . '/alias.pdf'));
            $this->assertTrue(symlink(__FILE__, $directory . '/outside.pdf'));
            $partitions = new Partitions($directory);
            $this->assertTrue($partitions->available('song.pdf'));
            $this->assertTrue($partitions->available('alias.pdf'));
            $this->assertFalse($partitions->available('outside.pdf'));
            $this->assertFalse($partitions->available('missing.pdf'));
            $this->assertFalse($partitions->available('folder.pdf'));
            $this->assertFalse($partitions->available('../song.pdf'));
            $this->assertFalse((new Partitions($directory . '/missing'))->available('song.pdf'));
        } finally {
            foreach (['song.pdf', 'alias.pdf', 'outside.pdf'] as $file) {
                if (is_link($directory . '/' . $file) || is_file($directory . '/' . $file)) {
                    unlink($directory . '/' . $file);
                }
            }
            if (is_dir($directory . '/folder.pdf')) {
                rmdir($directory . '/folder.pdf');
            }
            rmdir($directory);
        }
    }
}

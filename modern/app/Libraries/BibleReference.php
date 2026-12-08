<?php

namespace App\Libraries;

use InvalidArgumentException;
use Normalizer;
use RuntimeException;

final class BibleReference
{
    private const ALIASES = [
        'Gen' => 'Gn Ge', 'Exod' => 'Ex', 'Lev' => 'Lv', 'Num' => 'Nb', 'Deut' => 'Dt',
        'Josh' => 'Jos', 'Judg' => 'Jg', 'Ruth' => 'Rt', '1Sam' => '1S', '2Sam' => '2S',
        '1Kgs' => '1R', '2Kgs' => '2R', '1Chr' => '1Ch', '2Chr' => '2Ch', 'Ezra' => 'Esd',
        'Neh' => 'Ne', 'Esth' => 'Est', 'Job' => 'Jb', 'Ps' => 'Ps Psaume', 'Prov' => 'Pr', 'Eccl' => 'Ec Qo',
        'Song' => 'Ct', 'Isa' => 'Es Is', 'Jer' => 'Jr', 'Lam' => 'Lm', 'Ezek' => 'Ez',
        'Dan' => 'Dn', 'Hos' => 'Os', 'Joel' => 'Jl', 'Obad' => 'Ab', 'Mic' => 'Mi',
        'Nah' => 'Na', 'Hab' => 'Ha', 'Zeph' => 'So', 'Hag' => 'Ag', 'Zech' => 'Za',
        'Mal' => 'Ml', 'Matt' => 'Mt Mat', 'Mark' => 'Mc', 'Luke' => 'Lc', 'John' => 'Jn',
        'Acts' => 'Ac', 'Rom' => 'Rm', '1Cor' => '1Co', '2Cor' => '2Co', 'Gal' => 'Ga',
        'Eph' => 'Ep', 'Phil' => 'Ph', '1Thess' => '1Th', '2Thess' => '2Th',
        '1Tim' => '1Tm', '2Tim' => '2Tm', 'Titus' => 'Tt', 'Phlm' => 'Phm',
        'Heb' => 'He', 'Jas' => 'Jc', '1Pet' => '1P', '2Pet' => '2P',
        '1John' => '1Jn', '2John' => '2Jn', '3John' => '3Jn', 'Jude' => 'Jd', 'Rev' => 'Ap',
    ];

    /**
     * @param list<array<string, mixed>> $books
     * @return array{book: array<string, mixed>, chapter: int, verse: int|null}|null
     */
    public static function parse(string $text, array $books): ?array
    {
        if (! preg_match("/^((?:[1-3]\\s*)?[\\p{L}\\p{M}][\\p{L}\\p{M} .’'\\-]*?)\\s*([0-9]+)(?:\\s*[:.,]\\s*([0-9]+))?\\s*$/u",
            trim($text), $matches)) {
            return null;
        }
        $name = self::normalize($matches[1]);
        foreach ($books as $book) {
            if (! in_array($name, array_map(self::normalize(...), self::aliases($book)), true)) {
                continue;
            }
            $chapter = (int) $matches[2];
            $verse = isset($matches[3]) ? (int) $matches[3] : null;
            if (strlen($matches[2]) > 3 || $chapter < 1 || $chapter > (int) $book['chapters']
                || ($verse !== null && (strlen($matches[3]) > 3 || $verse < 1 || $verse > 255))) {
                throw new InvalidArgumentException('Cette référence biblique n’existe pas dans l’édition choisie.');
            }
            return compact('book', 'chapter', 'verse');
        }
        return null;
    }

    private static function aliases(array $book): array
    {
        return array_filter([$book['name'], $book['identifier'], $book['abbreviation'], $book['osis_id'],
            ...explode(' ', self::ALIASES[$book['osis_id']] ?? '')]);
    }

    /** Compile book spellings once for a batch of notes in the same edition. */
    public function __construct(array $books)
    {
        $patterns = [];
        foreach ($books as $book) {
            foreach (self::aliases($book) as $alias) {
                $this->books[self::normalize($alias)] = $book;
                $tokens = preg_split('/[.\h-]+|(?<=\d)(?=\p{L})/u', $alias, -1, PREG_SPLIT_NO_EMPTY);
                foreach ([$tokens, array_map(self::normalize(...), $tokens)] as $spellings) {
                    $pattern = '';
                    foreach ($spellings as $i => $token) {
                        $pattern .= ($i === 0 ? '' : (ctype_digit($spellings[$i - 1]) ? '[.\h-]*' : '[\h-]+'))
                            . preg_quote($token, '~');
                    }
                    $patterns[$pattern] = true;
                }
            }
        }
        $names = implode('|', array_keys($patterns));
        $range = '\d++(?:\h*[-–—]\h*\d++)?+';
        // A numbered book after a separator starts a new citation, not one more verse.
        $nextBook = '(?![1-3][.\h-]*(?:' . $names . ')\.?\h*\d)';
        $this->pattern = '~(?<![\p{L}\p{M}\p{N}_])(' . $names . ')\.?\h*(\d++)\h*[:.,]\h*('
            . $range . '(?:\h*[,;]\h*' . $nextBook . $range . '(?!\h*:\h*\d))*+)(?![\p{L}\p{M}\p{N}_]|\h*:\h*\d)~iu';
    }

    private array $books = [];
    private string $pattern;

    /** Offsets count Unicode code points in the unmodified note, not bytes or DOM verse offsets. */
    public function citations(string $body): iterable
    {
        if ($this->books === [] || ! preg_match('/\d/', $body)) {
            return;
        }
        $count = preg_match_all($this->pattern, $body, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if ($count === false) {
            throw new RuntimeException('Unable to recognize Bible citations: ' . preg_last_error_msg());
        }
        $byte = $offset = 0;
        foreach ($matches as [$match, $alias, $chapter, $verses]) {
            [$label, $start] = $match;
            $book = $this->books[self::normalize($alias[0])];
            $numbers = self::verseNumbers(str_replace([';', '–', '—'], [',', '-', '-'], preg_replace('/\h+/u', '', $verses[0])));
            if ($numbers === [] || strlen($chapter[0]) > 3 || (int) $chapter[0] < 1 || (int) $chapter[0] > $book['chapters']) {
                continue;
            }
            $offset += mb_strlen(substr($body, $byte, $start - $byte));
            $end = $offset + mb_strlen($label);
            yield ['book' => $book, 'chapter' => (int) $chapter[0], 'verses' => $numbers,
                'start_offset' => $offset, 'end_offset' => $end];
            $offset = $end;
            $byte = $start + strlen($label);
        }
    }

    /** @return list<int> Sorted, distinct verses; an invalid specification never partially selects a passage. */
    public static function verseNumbers(string $spec): array
    {
        $numbers = [];
        foreach (explode(',', $spec) as $interval) {
            if (! preg_match('/\A(\d{1,3})(?:-(\d{1,3}))?\z/', $interval, $m)) {
                return [];
            }
            $first = (int) $m[1];
            $last = (int) ($m[2] ?? $m[1]);
            if ($first < 1 || $last < $first || $last > 255) {
                return [];
            }
            for ($n = $first; $n <= $last; $n++) {
                $numbers[$n] = $n;
            }
        }
        sort($numbers, SORT_NUMERIC);
        return $numbers;
    }

    /** @param non-empty-list<int> $numbers Sorted, distinct verses. */
    public static function verseSpec(array $numbers): string
    {
        $intervals = [];
        $first = $last = $numbers[0];
        foreach (array_slice($numbers, 1) as $n) {
            if ($n !== $last + 1) {
                $intervals[] = $first === $last ? $first : "$first-$last";
                $first = $n;
            }
            $last = $n;
        }
        $intervals[] = $first === $last ? $first : "$first-$last";
        return implode(',', $intervals);
    }

    private static function normalize(string $name): string
    {
        $normalized = Normalizer::normalize(mb_strtolower($name), Normalizer::FORM_D);
        $result = $normalized === false ? null : preg_replace('/[\p{M}\s.\-]/u', '', $normalized);
        if ($result === null) {
            throw new RuntimeException('Unable to normalize Bible book name.');
        }
        return $result;
    }
}

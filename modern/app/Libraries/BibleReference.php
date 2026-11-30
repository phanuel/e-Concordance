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
        'Neh' => 'Ne', 'Esth' => 'Est', 'Job' => 'Jb', 'Prov' => 'Pr', 'Eccl' => 'Ec Qo',
        'Song' => 'Ct', 'Isa' => 'Es Is', 'Jer' => 'Jr', 'Lam' => 'Lm', 'Ezek' => 'Ez',
        'Dan' => 'Dn', 'Hos' => 'Os', 'Joel' => 'Jl', 'Obad' => 'Ab', 'Mic' => 'Mi',
        'Nah' => 'Na', 'Hab' => 'Ha', 'Zeph' => 'So', 'Hag' => 'Ag', 'Zech' => 'Za',
        'Mal' => 'Ml', 'Matt' => 'Mt', 'Mark' => 'Mc', 'Luke' => 'Lc', 'John' => 'Jn',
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
            $aliases = [
                $book['name'], $book['identifier'], $book['abbreviation'], $book['osis_id'],
                ...explode(' ', self::ALIASES[$book['osis_id']] ?? ''),
            ];
            if (! in_array($name, array_map(self::normalize(...), $aliases), true)) {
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

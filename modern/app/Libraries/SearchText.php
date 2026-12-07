<?php

namespace App\Libraries;

use InvalidArgumentException;
use Normalizer;
use RuntimeException;

final class SearchText
{
    private const ACCENTS = ['aáàâäãå', 'eéèêë', 'iíìîï', 'oóòôöõ', 'uúùûü', 'cç', 'nñ', 'yýÿ'];

    /** @return list<string> */
    public static function terms(string $text): array
    {
        $text = Normalizer::normalize($text);
        if ($text === false) {
            throw new InvalidArgumentException('Texte UTF-8 invalide.');
        }
        if (substr_count($text, '"') % 2 !== 0) {
            throw new InvalidArgumentException('Fermez les guillemets de l’expression exacte.');
        }
        preg_match_all('/"([^"]*)"|([^\s"]+)/u', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $terms = [];
        foreach ($matches as $match) {
            $term = $match[1] !== null ? trim($match[1])
                : str_replace(['.', ',', '!', '?', ':', ';', '(', ')'], '', $match[2]);
            if ($term === '') {
                if ($match[1] === null) continue;
                throw new InvalidArgumentException('Une expression recherchée ne peut pas être vide.');
            }
            $terms[] = $term;
        }
        if ($terms === [] || count($terms) > 32) {
            throw new InvalidArgumentException('La recherche par mots doit contenir entre 1 et 32 termes ou expressions.');
        }
        return $terms;
    }

    public static function pattern(string $text, bool $accentsSensitive): string
    {
        if ($accentsSensitive) {
            return preg_quote($text, '~');
        }
        $map = [];
        foreach (self::ACCENTS as $group) {
            foreach ([$group, mb_strtoupper($group)] as $characters) {
                foreach (mb_str_split($characters) as $character) {
                    $map[$character] = '[' . $characters . ']';
                }
            }
        }
        $pattern = '';
        foreach (mb_str_split($text) as $character) {
            $pattern .= $map[$character] ?? preg_quote($character, '~');
        }
        return $pattern;
    }

    public static function fold(string $text): string
    {
        $normalized = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);
        if ($normalized === false) {
            throw new RuntimeException('Invalid UTF-8 in lexical index.');
        }
        $folded = preg_replace('/\p{M}/u', '', $normalized);
        if ($folded === null) throw new RuntimeException('Unable to normalize lexical token.');
        return $folded;
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        $normalized = Normalizer::normalize($text);
        if ($normalized === false || preg_match_all('/[\p{L}\p{N}_]+/u', $text . ' ' . $normalized, $matches) === false) {
            throw new RuntimeException('Invalid UTF-8 in lexical index.');
        }
        return array_values(array_unique(array_map(self::fold(...), $matches[0])));
    }
}

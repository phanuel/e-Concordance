<?php

namespace App\Libraries;

use Normalizer;
use RuntimeException;

final class BibleVocabulary
{
    /** @param iterable<string> $texts
     *  @return list<string>
     */
    public static function words(iterable $texts): array
    {
        $counts = [];
        foreach ($texts as $text) {
            $text = Normalizer::normalize($text);
            if ($text === false || preg_match_all('/\p{L}[\p{L}\p{M}]*/u', $text, $matches) === false) {
                throw new RuntimeException('Invalid UTF-8 in Bible vocabulary.');
            }
            foreach ($matches[0] as $word) {
                if (mb_strlen($word) < 2 || mb_strlen($word) > 80) {
                    continue;
                }
                $key = mb_strtolower($word);
                $counts[$key][$word] = ($counts[$key][$word] ?? 0) + 1;
            }
        }
        $entries = [];
        foreach ($counts as $key => $spellings) {
            arsort($spellings, SORT_NUMERIC);
            $entries[] = ['key' => $key, 'word' => array_key_first($spellings), 'count' => array_sum($spellings)];
        }
        usort($entries, static fn (array $a, array $b): int => ($b['count'] <=> $a['count'])
            ?: strcmp($a['key'], $b['key']));
        return array_column($entries, 'word');
    }
}

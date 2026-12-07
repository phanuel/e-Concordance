<?php

namespace App\Libraries;

use RuntimeException;
use JsonException;

final class BibleWordIndex
{
    public function __construct(private string $root = WRITEPATH . 'lexical')
    {
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     * @return array{verses: int, tokens: int, bytes: int}
     */
    public function build(string $edition, string $source, iterable $rows, ?int $expectedVerses = null): array
    {
        $directory = $this->directory($edition);
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create lexical index directory.');
        }
        $lock = fopen($directory . '/build.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('Lexical index is already being built or cannot be locked.');
        }
        try {
            $shards = [];
            $verses = 0;
            foreach ($rows as $row) {
                $book = (int) $row['bible_book_id'];
                $chapter = (int) $row['chapter'];
                $verse = (int) $row['verse'];
                if ($book < 1 || $book > 66 || $chapter < 1 || $chapter > 255 || $verse < 0 || $verse > 255) {
                    throw new RuntimeException('Unsupported reference in lexical index.');
                }
                $code = ($book * 256 + $chapter) * 256 + $verse;
                if ($verse > 0) $verses++;
                foreach (SearchText::tokens($row['text']) as $token) {
                    $shards[substr(hash('sha256', $token), 0, 2)][$token][] = $code;
                }
            }
            if ($verses === 0 || ($expectedVerses !== null && $verses !== $expectedVerses)) {
                throw new RuntimeException('Bible edition is empty or incomplete.');
            }
            $generation = bin2hex(random_bytes(16));
            $tokens = 0;
            $bytes = 0;
            for ($shard = 0; $shard < 256; $shard++) {
                $key = sprintf('%02x', $shard);
                $postings = $shards[$key] ?? [];
                $tokens += count($postings);
                $bytes += $this->publish($directory . '/' . $key . '.json', compact('generation', 'postings'));
            }
            $this->publish($directory . '/manifest.json', ['schema' => 1, 'source' => $source, 'generation' => $generation]);
            return compact('verses', 'tokens', 'bytes');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param list<string> $terms
     *  @return list<int>|null Null means the optional index cannot accelerate this request.
     */
    public function candidates(string $edition, string $source, array $terms): ?array
    {
        $directory = $this->directory($edition);
        $manifest = $this->read($directory . '/manifest.json');
        if ($manifest === null || ($manifest['schema'] ?? null) !== 1 || ($manifest['source'] ?? null) !== $source
            || ! is_string($manifest['generation'] ?? null)) {
            return null;
        }
        $tokens = [];
        foreach ($terms as $term) {
            $tokens = array_merge($tokens, SearchText::tokens($term));
        }
        $tokens = array_unique($tokens);
        if ($tokens === []) return null;
        $shards = [];
        $lists = [];
        foreach ($tokens as $token) {
            $key = substr(hash('sha256', $token), 0, 2);
            if (! array_key_exists($key, $shards)) $shards[$key] = $this->read($directory . '/' . $key . '.json');
            $shard = $shards[$key];
            if ($shard === null || ($shard['generation'] ?? null) !== $manifest['generation'] || ! is_array($shard['postings'] ?? null)) {
                log_message('warning', 'Lexical index incomplete for edition {edition}; using SQL search.', ['edition' => $edition]);
                return null;
            }
            $list = $shard['postings'][$token] ?? [];
            if (! is_array($list) || ! array_is_list($list)
                || array_filter($list, static fn ($value): bool => ! is_int($value) || $value < 65536 || $value > 4390911)) {
                log_message('warning', 'Invalid lexical posting list for edition {edition}; using SQL search.', ['edition' => $edition]);
                return null;
            }
            $lists[] = $list;
        }
        usort($lists, static fn (array $a, array $b): int => count($a) <=> count($b));
        $candidates = array_shift($lists);
        foreach ($lists as $list) $candidates = array_intersect($candidates, $list);
        sort($candidates, SORT_NUMERIC);
        return count($candidates) > 2000 ? null : array_values($candidates);
    }

    private function directory(string $edition): string
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $edition)) {
            throw new RuntimeException('Invalid lexical edition.');
        }
        return $this->root . '/' . $edition;
    }

    private function read(string $path): ?array
    {
        if (! is_file($path)) return null;
        if (! is_readable($path)) {
            log_message('warning', 'Lexical index file is unreadable: {path}.', ['path' => $path]);
            return null;
        }
        $contents = file_get_contents($path);
        if ($contents === false) throw new RuntimeException('Unable to read lexical index.');
        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            log_message('warning', 'Invalid lexical index JSON in {path}: {reason}.', ['path' => $path, 'reason' => $exception->getMessage()]);
            return null;
        }
        if (! is_array($data)) {
            log_message('warning', 'Invalid lexical index structure in {path}.', ['path' => $path]);
            return null;
        }
        return $data;
    }

    private function publish(string $path, array $data): int
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $temporary = tempnam(dirname($path), '.index-');
        if ($temporary === false) throw new RuntimeException('Unable to create lexical index file.');
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || ! chmod($temporary, 0640) || ! rename($temporary, $path)) {
                throw new RuntimeException('Unable to publish lexical index.');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
        return strlen($json);
    }
}

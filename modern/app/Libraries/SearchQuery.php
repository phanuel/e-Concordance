<?php

namespace App\Libraries;

use InvalidArgumentException;

final class SearchQuery
{
    public function __construct(
        public readonly string $text,
        public readonly string $mode,
        public readonly bool $caseSensitive,
        public readonly bool $accentsSensitive,
        public readonly int $page,
        public readonly string $bibleBook = '',
        public readonly string $sort = 'bible',
    ) {
        if (! mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > 500) {
            throw new InvalidArgumentException('La recherche doit contenir au maximum 500 caractères UTF-8 valides.');
        }
        if (! in_array($mode, ['and', 'literal', 'verb', 'semantic'], true)) {
            throw new InvalidArgumentException('Mode de recherche inconnu.');
        }
        if (! in_array($sort, ['bible', 'relevance'], true)) {
            throw new InvalidArgumentException('Tri de recherche inconnu.');
        }
        if ($page < 1 || $page > 1000000) {
            throw new InvalidArgumentException('Le numéro de page doit être compris entre 1 et 1000000.');
        }
        if ($bibleBook !== '' && (strlen($bibleBook) > 80 || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $bibleBook))) {
            throw new InvalidArgumentException('Filtre de livre biblique invalide.');
        }
        if ($mode === 'literal' && $caseSensitive && ! $accentsSensitive) {
            throw new InvalidArgumentException("Ce mode de recherche ne supporte pas la casse sensible avec l'accentuation insensible.");
        }
    }

    /** @param array<string, mixed> $params */
    public static function fromArray(array $params): self
    {
        foreach (['query', 'mode', 'cs', 'as', 'page', 'more', 'book', 'sort'] as $key) {
            if (isset($params[$key]) && ! is_string($params[$key])) {
                throw new InvalidArgumentException('Les paramètres de recherche doivent être des valeurs simples.');
            }
        }
        foreach (['cs', 'as', 'more'] as $key) {
            if (isset($params[$key]) && ! in_array($params[$key], ['', 'on'], true)) {
                throw new InvalidArgumentException('Option de recherche invalide.');
            }
        }
        $page = $params['page'] ?? '1';
        $page = $page === '' ? '1' : $page;
        if (! ctype_digit($page) || strlen($page) > 7) {
            throw new InvalidArgumentException('Numéro de page invalide.');
        }

        return new self($params['query'] ?? '', $params['mode'] ?? 'and',
            ($params['cs'] ?? '') === 'on', ($params['as'] ?? '') === 'on', (int) $page, $params['book'] ?? '', $params['sort'] ?? 'bible');
    }

    /** @return array<string, string|int> */
    public function parameters(int $page): array
    {
        return [
            'query' => $this->text, 'mode' => $this->mode,
            'cs' => $this->caseSensitive ? 'on' : '',
            'as' => $this->accentsSensitive ? 'on' : '', 'page' => $page,
        ] + ($this->bibleBook === '' ? [] : ['book' => $this->bibleBook])
            + ($this->sort === 'bible' ? [] : ['sort' => $this->sort]);
    }
}

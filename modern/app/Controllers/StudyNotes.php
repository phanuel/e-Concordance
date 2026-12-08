<?php

namespace App\Controllers;

use App\Models\BibleRepository;
use App\Models\StudyNoteRepository;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Exceptions\PageNotFoundException;
use InvalidArgumentException;
use JsonException;

final class StudyNotes extends BaseController
{
    protected $helpers = ['study'];

    /** @var array<string, array<string, mixed>|null> */
    private array $bookValidationCache = [];

    /** @var array<string, list<int>> */
    private array $verseValidationCache = [];

    public function index(): ResponseInterface
    {
        $query = $this->request->getGet('q');
        $query = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $page = $this->request->getGet('page');
        $page = is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1;
        $listing = (new StudyNoteRepository())->listing($this->userId(), $query, $page);
        $listing['notes'] = $this->withBookNames($listing['notes']);
        return $this->page('study-notes/index', [
            ...$listing, 'searchQuery' => $query,
        ], 'Mon carnet d’étude');
    }

    public function trash(): ResponseInterface
    {
        return $this->page('study-notes/trash', [
            'notes' => $this->withBookNames((new StudyNoteRepository())->trashed($this->userId())),
        ], 'Corbeille du carnet');
    }

    public function newNote(): ResponseInterface
    {
        $kind = $this->request->getGet('kind') === 'topic' ? 'topic' : 'passage';
        return $this->page('study-notes/edit', [
            'note' => [
                'note_uuid' => '', 'kind' => $kind, 'title' => '', 'body' => '', 'passages' => [],
            ],
            'errors' => [], 'query' => $this->request->getGet(),
        ], $kind === 'topic' ? 'Nouveau sujet' : 'Nouvelle note');
    }

    public function show(string $uuid): ResponseInterface
    {
        $note = (new StudyNoteRepository())->find($this->userId(), $this->uuid($uuid));
        if ($note === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        $note['passages'] = $this->withBookNames([['passages' => $note['passages']]])[0]['passages'];
        return $this->page('study-notes/edit', ['note' => $note, 'errors' => []], study_label($note));
    }

    public function create(): ResponseInterface
    {
        $kindInput = $this->request->getPost('kind');
        $kind = is_string($kindInput) ? $kindInput : '';
        $errors = [];
        $title = $this->stringPost('title', $errors);
        $body = $this->stringPost('body', $errors);
        try {
            $selectedPassage = $this->postPassage();
        } catch (InvalidArgumentException $exception) {
            return $this->page('study-notes/edit', [
                'note' => ['note_uuid' => '', 'kind' => $kind, 'title' => $title, 'body' => $body, 'passages' => []],
                'errors' => [$exception->getMessage()], 'query' => [],
            ], 'Nouvelle note', 422);
        }
        $passages = $selectedPassage === null ? [] : [$selectedPassage];
        $color = $this->request->getPost('color') ?? ($kind === 'highlight' ? StudyNoteRepository::DEFAULT_COLOR : null);
        $errors = array_merge($errors, $this->validateNote($kind, $title, $body, $passages, $color));
        if ($errors !== []) {
            return $this->page('study-notes/edit', [
                'note' => ['note_uuid' => '', 'kind' => $kind, 'title' => $title, 'body' => $body, 'passages' => $passages],
                'errors' => $errors, 'query' => [],
            ], 'Nouvelle note', 422);
        }

        $uuid = $this->newUuid();
        (new StudyNoteRepository())->save($this->userId(), $uuid, $kind, $title, $body, $passages, $color);
        return $this->request->isAJAX() ? $this->show($uuid) : redirect()->to(site_url('notes/' . $uuid));
    }

    public function save(string $uuid): ResponseInterface
    {
        $uuid = $this->uuid($uuid);
        $repository = new StudyNoteRepository();
        $existing = $repository->find($this->userId(), $uuid);
        if ($existing === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        $kindInput = $this->request->getPost('kind');
        $kind = is_string($kindInput) ? $kindInput : '';
        $errors = [];
        $title = $this->stringPost('title', $errors);
        $body = $this->stringPost('body', $errors);
        $rawPassages = $this->request->getPost('passages');
        $passages = [];
        $passageError = ! is_string($rawPassages);
        if (is_string($rawPassages)) {
            try {
                $decoded = json_decode($rawPassages, true, 16, JSON_THROW_ON_ERROR);
                if (is_array($decoded) && array_is_list($decoded)) {
                    $passages = $decoded;
                } else {
                    $passageError = true;
                }
            } catch (JsonException) {
                $passageError = true;
            }
        }
        try {
            $passages = array_map(fn ($passage) => is_array($passage) ? $this->normalizePassage($passage) : [], $passages);
        } catch (InvalidArgumentException $exception) {
            $passageError = true;
            $passages = [];
        }
        $color = $this->request->getPost('color') ?? $existing['highlight_color'];
        $errors = array_merge($errors, $this->validateNote($kind, $title, $body, $passages, $color));
        if (($kind === 'highlight') !== ($existing['kind'] === 'highlight')) {
            $errors[] = 'Un surlignage est indépendant des notes.';
        }
        if ($passageError) {
            $errors[] = 'Les passages du formulaire sont invalides. Rien n’a été modifié.';
        }
        if ($errors !== []) {
            return $this->page('study-notes/edit', [
                'note' => array_merge($existing, ['kind' => $kind, 'title' => $title, 'body' => $body, 'passages' => $passages]),
                'errors' => $errors,
            ], $title, 422);
        }
        $repository->save($this->userId(), $uuid, $kind, $title, $body, $passages, $color);
        return $this->request->isAJAX() ? $this->show($uuid) : redirect()->to(site_url('notes/' . $uuid));
    }

    public function attach(string $uuid): ResponseInterface
    {
        $uuid = $this->uuid($uuid);
        $repository = new StudyNoteRepository();
        $note = $repository->find($this->userId(), $uuid);
        if ($note === null || $note['kind'] !== 'topic') {
            throw PageNotFoundException::forPageNotFound();
        }
        try {
            $passage = $this->postPassage();
        } catch (InvalidArgumentException) {
            $passage = null;
        }
        if ($passage === null) {
            return redirect()->to(site_url('notes/' . $uuid))
                ->with('error', 'Sélectionnez un passage dans le texte avant de le relier au sujet.');
        }
        if (count($note['passages']) >= 100 || ! $this->validPassage($passage)) {
            return redirect()->to(site_url('notes/' . $uuid))
                ->with('error', 'Ce passage ne peut pas être ajouté au sujet.');
        }
        foreach ($note['passages'] as $existingPassage) {
            if ($this->samePassage($existingPassage, $passage)) {
                return redirect()->to(site_url('notes/' . $uuid))
                    ->with('message', 'Ce passage est déjà relié au sujet.');
            }
        }
        $passages = $note['passages'];
        $passages[] = $passage;
        $repository->save($this->userId(), $uuid, 'topic', $note['title'], $note['body'], $passages);
        return redirect()->to(BibleRepository::url(
            'bible/read/' . $passage['book_identifier'] . '/' . $passage['chapter'] . '/' . $passage['start_verse'],
            $passage['edition_id'],
        ))->with('message', 'Passage relié au sujet.');
    }

    public function delete(string $uuid): ResponseInterface
    {
        $deleted = (new StudyNoteRepository())->delete($this->userId(), $this->uuid($uuid));
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode($deleted ? 200 : 404)
                ->setHeader('Cache-Control', 'private, no-store')->setJSON(['deleted' => $deleted, 'csrf' => csrf_hash()]);
        }
        return redirect()->to(site_url('notes'))->with(
            $deleted ? 'message' : 'error',
            $deleted ? 'Élément déplacé dans la corbeille.' : 'Cet élément n’a pas pu être déplacé.',
        );
    }

    public function restore(string $uuid): ResponseInterface
    {
        $restored = (new StudyNoteRepository())->restore($this->userId(), $this->uuid($uuid));
        return redirect()->to(site_url('notes/trash'))->with(
            $restored ? 'message' : 'error',
            $restored ? 'Élément restauré dans le carnet.' : 'Cet élément n’a pas pu être restauré.',
        );
    }

    public function export(): ResponseInterface
    {
        $notes = (new StudyNoteRepository())->all($this->userId());
        $payload = ['format' => 'e-concordance-study-notes', 'version' => 1, 'notes' => []];
        foreach ($notes as $note) {
            $payload['notes'][] = [
                'uuid' => $note['note_uuid'], 'kind' => $note['kind'], 'title' => $note['title'],
                ...($note['kind'] === 'highlight' ? ['color' => $note['highlight_color']] : []),
                'body' => $note['body'], 'passages' => array_map($this->exportPassage(...), $note['passages']),
            ];
        }
        return $this->response->setHeader('Content-Type', 'application/json; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="e-concordance-carnet.json"')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function exportMarkdown(): ResponseInterface
    {
        $notes = $this->withBookNames((new StudyNoteRepository())->all($this->userId()));
        $lines = ['# Mon carnet d’étude', ''];
        foreach ($notes as $note) {
            $lines[] = '## ' . study_label($note);
            $lines[] = '';
            $lines[] = match ($note['kind']) {
                'topic' => 'Sujet biblique', 'highlight' => 'Surlignage · ' . StudyNoteRepository::HIGHLIGHT_COLORS[$note['highlight_color']],
                default => 'Note de passage',
            };
            $lines[] = '';
            foreach ($note['passages'] as $passage) {
                $endChapter = (int) ($passage['end_chapter'] ?? $passage['chapter']);
                $reference = $passage['book_name'] . ' ' . $passage['chapter'] . ':'
                        . $passage['start_verse'] . '–'
                        . ($endChapter === (int) $passage['chapter'] ? '' : $endChapter . ':')
                        . $passage['end_verse'];
                $lines[] = '- ' . $reference . ' (' . $passage['edition_id'] . ')';
                if ($passage['excerpt'] !== '') {
                    $lines[] = '  > ' . str_replace("\n", "\n  > ", $passage['excerpt']);
                }
            }
            if ($note['passages'] !== []) {
                $lines[] = '';
            }
            if ($note['body'] !== '') {
                $lines[] = $note['body'];
                $lines[] = '';
            }
        }
        return $this->response->setHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="e-concordance-carnet.md"')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(implode("\n", $lines));
    }

    public function import(): ResponseInterface
    {
        session()->remove('study_import_preview');
        $file = $this->request->getFile('file');
        $errors = [];
        if ($file === null || ! $file->isValid() || $file->getSize() > 5 * 1024 * 1024) {
            $errors[] = 'Choisissez un fichier JSON valide de 5 Mo maximum.';
        } else {
            try {
                $contents = file_get_contents($file->getTempName());
                if (! is_string($contents)) {
                    throw new InvalidArgumentException('Le fichier n’a pas pu être lu.');
                }
                $payload = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
                if (! is_array($payload) || ($payload['format'] ?? null) !== 'e-concordance-study-notes'
                    || ($payload['version'] ?? null) !== 1 || ! is_array($payload['notes'] ?? null)
                    || ! array_is_list($payload['notes']) || count($payload['notes']) > 1000) {
                    throw new InvalidArgumentException('Le format ou la version du fichier n’est pas reconnu.');
                }
                $validated = [];
                $seen = [];
                $passageCount = 0;
                foreach ($payload['notes'] as $entry) {
                    if (! is_array($entry) || ! is_string($entry['uuid'] ?? null)
                        || ! is_string($entry['kind'] ?? null) || (array_key_exists('title', $entry) && ! is_string($entry['title']))
                        || ! is_string($entry['body'] ?? null) || ! is_array($entry['passages'] ?? null)
                        || ! array_is_list($entry['passages']) || count($entry['passages']) > 100) {
                        throw new InvalidArgumentException('Une entrée du carnet est invalide.');
                    }
                    $passageCount += count($entry['passages']);
                    if ($passageCount > 10000) {
                        throw new InvalidArgumentException('Le fichier contient trop de passages à traiter.');
                    }
                    if (! $this->isUuid($entry['uuid'])) {
                        throw new InvalidArgumentException('Une note contient un identifiant invalide.');
                    }
                    $uuid = strtolower($entry['uuid']);
                    if (isset($seen[$uuid])) {
                        throw new InvalidArgumentException('Le fichier contient une note en double.');
                    }
                    $seen[$uuid] = true;
                    $passages = array_map(function ($item): array {
                        if (! is_array($item)) {
                            throw new InvalidArgumentException('Un passage du fichier est invalide.');
                        }
                        return $this->normalizePassage($item);
                    }, $entry['passages']);
                    $entry['title'] = trim($entry['title'] ?? '');
                    $color = array_key_exists('color', $entry) ? $entry['color']
                        : ($entry['kind'] === 'highlight' ? StudyNoteRepository::DEFAULT_COLOR : null);
                    $entryErrors = $this->validateNote($entry['kind'], $entry['title'], $entry['body'], $passages, $color);
                    if ($entryErrors !== []) {
                        throw new InvalidArgumentException(implode(' ', $entryErrors));
                    }
                    $validated[] = [
                        'uuid' => $uuid, 'kind' => $entry['kind'], 'title' => $entry['title'],
                        'body' => $entry['body'], 'passages' => $passages,
                        'color' => $color,
                    ];
                }
                $repository = new StudyNoteRepository();
                $current = $repository->findByUuids($this->userId(), array_column($validated, 'uuid'));
                $preview = [];
                foreach ($validated as $entry) {
                    $existing = $current[$entry['uuid']] ?? null;
                    $preview[] = [
                        ...$entry,
                        'status' => $existing === null ? 'new'
                            : ($existing['deleted_at'] !== null ? 'trashed'
                                : ($this->sameNote($existing, $entry) ? 'identical' : 'conflict')),
                        'unavailable_references' => count(array_filter(
                            $entry['passages'],
                            fn (array $passage): bool => ! $this->passageAvailable($passage),
                        )),
                    ];
                }
                session()->set('study_import_preview', ['expires' => time() + 900, 'notes' => $preview]);
                return $this->page('study-notes/import-preview', [
                    'preview' => $preview,
                    'counts' => [
                        'new' => count(array_filter($preview, static fn (array $item): bool => $item['status'] === 'new')),
                        'identical' => count(array_filter($preview, static fn (array $item): bool => $item['status'] === 'identical')),
                        'conflict' => count(array_filter($preview, static fn (array $item): bool => in_array($item['status'], ['conflict', 'trashed'], true))),
                        'unavailable' => array_sum(array_column($preview, 'unavailable_references')),
                    ],
                    'errors' => [],
                ], 'Vérifier l’import du carnet');
            } catch (JsonException | InvalidArgumentException $exception) {
                $errors[] = 'Import impossible : ' . $exception->getMessage();
            }
        }
        if ($errors !== []) {
            $listing = (new StudyNoteRepository())->listing($this->userId(), '', 1);
            return $this->page('study-notes/index', [
                ...$listing, 'notes' => $this->withBookNames($listing['notes']),
                'searchQuery' => '', 'errors' => $errors,
            ], 'Mon carnet d’étude', 422);
        }
        return redirect()->to(site_url('notes'))->with('error', 'Import impossible.');
    }

    public function confirmImport(): ResponseInterface
    {
        $preview = session()->get('study_import_preview');
        if (! is_array($preview) || ! is_int($preview['expires'] ?? null)
            || $preview['expires'] < time() || ! is_array($preview['notes'] ?? null)) {
            session()->remove('study_import_preview');
            return redirect()->to(site_url('notes'))->with('error', 'L’aperçu a expiré. Sélectionnez de nouveau le fichier.');
        }
        $overwrite = $this->request->getPost('conflicts') === 'replace';
        $repository = new StudyNoteRepository();
        $uuids = array_column($preview['notes'], 'uuid');
        $current = $repository->findByUuids($this->userId(), $uuids);
        $added = 0;
        $replaced = 0;
        $skipped = 0;
        $db = db_connect();
        $db->transBegin();
        try {
            foreach ($preview['notes'] as $entry) {
                $existing = $current[$entry['uuid']] ?? null;
                if ($existing !== null && (!$overwrite || ($existing['deleted_at'] === null && $this->sameNote($existing, $entry)))) {
                    $skipped++;
                    continue;
                }
                $repository->save($this->userId(), $entry['uuid'], $entry['kind'], $entry['title'], $entry['body'], $entry['passages'], $entry['color'] ?? null);
                if ($existing === null) {
                    $added++;
                } else {
                    $replaced++;
                }
            }
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Unable to persist the imported study notes.');
            }
            $db->transCommit();
        } catch (\Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        session()->remove('study_import_preview');
        return redirect()->to(site_url('notes'))->with(
            'message',
            $added . ' ajoutée(s), ' . $replaced . ' remplacée(s), ' . $skipped . ' ignorée(s).',
        );
    }

    private function postPassage(): ?array
    {
        $values = [];
        $present = false;
        foreach ([
            'edition_id' => 'edition', 'book_identifier' => 'book', 'chapter' => 'chapter',
            'end_chapter' => 'end_chapter', 'start_verse' => 'start_verse', 'end_verse' => 'end_verse',
            'start_offset' => 'start_offset',
            'end_offset' => 'end_offset', 'excerpt' => 'excerpt',
        ] as $key => $field) {
            $value = $this->request->getPost($field);
            if ($value !== null) {
                $present = true;
                if (! is_string($value)) {
                    throw new InvalidArgumentException('Les coordonnées du passage sont invalides.');
                }
            }
            $values[$key] = $value;
        }
        if (! $present) {
            return null;
        }
        if (in_array(null, $values, true)) {
            throw new InvalidArgumentException('Les coordonnées du passage sont incomplètes.');
        }
        return $this->normalizePassage($values);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function normalizePassage(array $input): array
    {
        $edition = $input['edition_id'] ?? $input['edition'] ?? null;
        $book = $input['book_identifier'] ?? $input['book'] ?? null;
        $excerpt = $input['excerpt'] ?? null;
        if (! is_string($edition) || ! is_string($book) || ! is_string($excerpt)) {
            throw new InvalidArgumentException('Les coordonnées du passage sont incomplètes.');
        }
        $result = ['edition_id' => $edition, 'book_identifier' => $book, 'excerpt' => $excerpt];
        foreach (['chapter', 'end_chapter', 'start_verse', 'end_verse', 'start_offset', 'end_offset'] as $key) {
            $value = $input[$key] ?? null;
            if ($key === 'end_chapter' && $value === null) {
                $value = $input['chapter'] ?? null;
            }
            if (! (is_int($value) || (is_string($value) && ctype_digit($value)))) {
                throw new InvalidArgumentException('Les coordonnées du passage sont invalides.');
            }
            $result[$key] = (int) $value;
        }
        return $result;
    }

    /** @param list<array<string, mixed>> $passages @return list<string> */
    private function validateNote(string $kind, string $title, string $body, array $passages, mixed $color): array
    {
        $errors = [];
        if (! in_array($kind, ['passage', 'topic', 'highlight'], true)) {
            $errors[] = 'Choisissez une note de passage, un sujet ou un surlignage.';
        }
        if (mb_strlen($title) > 200) {
            $errors[] = 'Le titre est limité à 200 caractères.';
        }
        if ($kind === 'highlight' && ($title !== '' || $body !== '')) {
            $errors[] = 'Un surlignage ne contient ni titre ni note.';
        } elseif ($kind !== 'highlight' && $title === '' && trim($body) === '') {
            $errors[] = 'Écrivez votre note ou donnez-lui un titre. Pour marquer le passage sans écrire, choisissez « Surligner ».';
        }
        if ($kind === 'highlight' ? ! is_string($color) || ! isset(StudyNoteRepository::HIGHLIGHT_COLORS[$color]) : $color !== null) {
            $errors[] = 'La couleur du surlignage est invalide.';
        }
        if (mb_strlen($body) > 50000) {
            $errors[] = 'Le texte de la note dépasse 50 000 caractères.';
        }
        if (count($passages) > 100 || ($kind !== 'topic' && count($passages) !== 1)) {
            $errors[] = 'Une note de passage ou un surlignage doit comporter exactement un passage ; un sujet peut en comporter jusqu’à 100.';
        }
        foreach ($passages as $passage) {
            if (! $this->validPassage($passage)) {
                $errors[] = 'Un passage lié ne correspond pas à un chapitre ou à des versets disponibles.';
                break;
            }
        }
        return $errors;
    }

    private function validPassage(array $passage): bool
    {
        $edition = $passage['edition_id'] ?? '';
        if (! is_string($edition) || ! preg_match('/\A[a-z0-9-]{1,64}\z/', $edition)
            || ! is_string($passage['book_identifier'] ?? null)
            || ! preg_match('/\A[a-z0-9-]{1,100}\z/', $passage['book_identifier'])
            || ! is_string($passage['excerpt'] ?? null) || mb_strlen($passage['excerpt']) > 20000
            || ($passage['chapter'] ?? 0) < 1 || ($passage['chapter'] ?? 0) > 200
            || ($passage['end_chapter'] ?? 0) < ($passage['chapter'] ?? 0)
            || ($passage['end_chapter'] ?? 0) > 200
            || ($passage['start_verse'] ?? 0) < 1 || ($passage['end_verse'] ?? 0) < 1
            || (($passage['chapter'] ?? 0) === ($passage['end_chapter'] ?? 0)
                && ($passage['end_verse'] ?? 0) < ($passage['start_verse'] ?? 0))
            || ($passage['start_verse'] ?? 0) > 255 || ($passage['end_verse'] ?? 0) > 255
            || ($passage['start_offset'] ?? -1) < 0 || ($passage['end_offset'] ?? -1) < 0
            || (($passage['chapter'] ?? 0) === ($passage['end_chapter'] ?? 0)
                && ($passage['start_verse'] ?? 0) === ($passage['end_verse'] ?? 0)
                && ($passage['end_offset'] ?? 0) <= ($passage['start_offset'] ?? 0))
            || ($passage['start_offset'] ?? 0) > 100000 || ($passage['end_offset'] ?? 0) > 100000) {
            return false;
        }
        if (! isset(config(\Config\BibleEditions::class)->sources[$edition])) {
            return true;
        }
        $repository = new BibleRepository(null, $edition);
        $bookKey = $edition . ':' . $passage['book_identifier'];
        if (! array_key_exists($bookKey, $this->bookValidationCache)) {
            $this->bookValidationCache[$bookKey] = $repository->book($passage['book_identifier']);
        }
        $book = $this->bookValidationCache[$bookKey];
        if ($book === null) {
            return true;
        }
        if ($passage['end_chapter'] > (int) $book['chapters']) {
            return false;
        }
        foreach ([
            [$passage['chapter'], $passage['start_verse']],
            [$passage['end_chapter'], $passage['end_verse']],
        ] as [$chapter, $verse]) {
            $verseKey = $bookKey . ':' . $chapter;
            if (! isset($this->verseValidationCache[$verseKey])) {
                $verses = array_column($repository->chapter((int) $book['bible_book_id'], (int) $chapter), 'verse');
                $this->verseValidationCache[$verseKey] = array_map('intval', $verses);
            }
            if (! in_array($verse, $this->verseValidationCache[$verseKey], true)) {
                return false;
            }
        }
        return true;
    }

    private function stringPost(string $key, array &$errors): string
    {
        $value = $this->request->getPost($key) ?? '';
        if (! is_string($value)) {
            $errors[] = $key === 'title' ? 'Le titre fourni est invalide.' : 'Le texte fourni est invalide.';
            return '';
        }
        return trim($value);
    }

    private function uuid(string $value): string
    {
        if (! $this->isUuid($value)) {
            throw PageNotFoundException::forPageNotFound();
        }
        return strtolower($value);
    }

    private function isUuid(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $value) === 1;
    }

    private function samePassage(array $first, array $second): bool
    {
        foreach ([
            'edition_id', 'book_identifier', 'chapter', 'end_chapter', 'start_verse', 'end_verse',
            'start_offset', 'end_offset',
        ] as $key) {
            if ((string) ($first[$key] ?? '') !== (string) ($second[$key] ?? '')) {
                return false;
            }
        }
        return true;
    }

    private function sameNote(array $existing, array $incoming): bool
    {
        return $existing['kind'] === $incoming['kind']
            && ($existing['kind'] !== 'highlight' || $existing['highlight_color'] === ($incoming['color'] ?? StudyNoteRepository::DEFAULT_COLOR))
            && $existing['title'] === $incoming['title']
            && $existing['body'] === $incoming['body']
            && array_map($this->canonicalPassage(...), $existing['passages'])
                === array_map($this->canonicalPassage(...), $incoming['passages']);
    }

    private function canonicalPassage(array $passage): array
    {
        return [
            'edition_id' => $passage['edition_id'], 'book_identifier' => $passage['book_identifier'],
            'chapter' => (int) $passage['chapter'], 'end_chapter' => (int) ($passage['end_chapter'] ?? $passage['chapter']),
            'start_verse' => (int) $passage['start_verse'],
            'end_verse' => (int) $passage['end_verse'], 'start_offset' => (int) $passage['start_offset'],
            'end_offset' => (int) $passage['end_offset'], 'excerpt' => $passage['excerpt'],
        ];
    }

    private function passageAvailable(array $passage): bool
    {
        $edition = $passage['edition_id'];
        if (! isset(config(\Config\BibleEditions::class)->sources[$edition])) {
            return false;
        }
        $repository = new BibleRepository(null, $edition);
        $bookKey = $edition . ':' . $passage['book_identifier'];
        if (! array_key_exists($bookKey, $this->bookValidationCache)) {
            $this->bookValidationCache[$bookKey] = $repository->book($passage['book_identifier']);
        }
        $book = $this->bookValidationCache[$bookKey];
        if ($book === null) {
            return false;
        }
        foreach ([
            [(int) $passage['chapter'], (int) $passage['start_verse']],
            [(int) ($passage['end_chapter'] ?? $passage['chapter']), (int) $passage['end_verse']],
        ] as [$chapter, $verse]) {
            if ($chapter > (int) $book['chapters']) {
                return false;
            }
            $verseKey = $bookKey . ':' . $chapter;
            if (! isset($this->verseValidationCache[$verseKey])) {
                $verses = array_column($repository->chapter((int) $book['bible_book_id'], $chapter), 'verse');
                $this->verseValidationCache[$verseKey] = array_map('intval', $verses);
            }
            if (! in_array($verse, $this->verseValidationCache[$verseKey], true)) {
                return false;
            }
        }
        return true;
    }

    private function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function userId(): int
    {
        return (int) session()->get('study_user_id');
    }

    /** @param list<array<string, mixed>> $notes @return list<array<string, mixed>> */
    private function withBookNames(array $notes): array
    {
        $booksByEdition = [];
        foreach ($notes as &$note) {
            foreach ($note['passages'] as &$passage) {
                $edition = $passage['edition_id'];
                $identifier = $passage['book_identifier'];
                if (! isset($booksByEdition[$edition])) {
                    $booksByEdition[$edition] = [];
                    foreach ((new BibleRepository(null, $edition))->books() as $book) {
                        $booksByEdition[$edition][$book['identifier']] = $book['name'];
                    }
                }
                $passage['book_name'] = $booksByEdition[$edition][$identifier] ?? $identifier;
                $passage['reader_url'] = isset($booksByEdition[$edition][$identifier])
                    ? BibleRepository::url('bible/read/' . $identifier . '/' . $passage['chapter'] . '/' . $passage['start_verse'], $edition)
                    : null;
            }
            unset($passage);
        }
        unset($note);
        return $notes;
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data, string $title, int $status = 200): ResponseInterface
    {
        $response = $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'private, no-store');
        if ($view === 'study-notes/edit' && $this->request->isAJAX()) {
            $payload = ['csrf' => csrf_hash(), 'errors' => $data['errors']];
            if ($status === 200) {
                $note = $data['note'];
                $payload['note'] = [
                    'uuid' => $note['note_uuid'], 'kind' => $note['kind'], 'title' => $note['title'], 'body' => $note['body'],
                    'label' => study_label($note),
                    'citations' => $note['citations'] ?? [],
                    ...($note['kind'] === 'highlight' ? ['color' => $note['highlight_color']] : []),
                    'passages' => array_map(fn (array $p): array => $this->canonicalPassage($p) + [
                        'book_name' => $p['book_name'], 'reader_url' => $p['reader_url'],
                    ], $note['passages']),
                ];
            }
            return $response->setJSON($payload);
        }
        return $response->setBody(view($view, $data + ['title' => $title]));
    }

    private function exportPassage(array $passage): array
    {
        return [
            'edition' => $passage['edition_id'], 'book' => $passage['book_identifier'],
            'chapter' => (int) $passage['chapter'], 'end_chapter' => (int) ($passage['end_chapter'] ?? $passage['chapter']),
            'start_verse' => (int) $passage['start_verse'],
            'end_verse' => (int) $passage['end_verse'], 'start_offset' => (int) $passage['start_offset'],
            'end_offset' => (int) $passage['end_offset'], 'excerpt' => $passage['excerpt'],
        ];
    }
}

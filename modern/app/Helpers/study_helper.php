<?php

/** A readable label for navigation, never a replacement for the stored title. */
function study_label(array $entry): string
{
    if ($entry['title'] !== '') {
        return $entry['title'];
    }
    $text = $entry['kind'] === 'highlight' ? ($entry['passages'][0]['excerpt'] ?? $entry['preview'] ?? '')
        : ($entry['body'] ?? $entry['preview'] ?? '');
    $line = trim(preg_replace('/\s+/u', ' ', $text));
    if ($line !== '') {
        return mb_strlen($line) > 60 ? mb_substr($line, 0, 60) . '…' : $line;
    }
    return match ($entry['kind']) {
        'highlight' => 'Passage surligné', 'topic' => 'Sujet sans titre', default => 'Note sans titre',
    };
}

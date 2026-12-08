<?php

namespace App\Commands;

use App\Libraries\Partitions;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\App;
use Config\Database;
use Config\Email;
use Config\BibleEditions;

final class Preflight extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'concordance:preflight';
    protected $description = 'Checks deployment prerequisites without writing data or sending email.';

    public function run(array $params): int
    {
        $failed = false;
        $check = static function (bool $ok, string $message) use (&$failed): void {
            CLI::write(($ok ? 'OK: ' : 'MISSING: ') . $message);
            $failed = $failed || ! $ok;
        };
        $check(ENVIRONMENT === 'production', 'Production environment');
        $app = config(App::class);
        $check(str_starts_with($app->baseURL, 'https://'), 'HTTPS base URL');
        foreach (['intl', 'mbstring', 'mysqli', 'dom'] as $extension) {
            $check(extension_loaded($extension), 'PHP extension ' . $extension);
        }
        foreach (['cache', 'logs', 'session'] as $directory) {
            $check(is_writable(WRITEPATH . $directory), 'Writable directory ' . $directory);
        }
        $email = config(Email::class);
        $check($email->protocol === 'smtp' && $email->SMTPHost !== ''
            && filter_var($email->fromEmail, FILTER_VALIDATE_EMAIL) !== false
            && filter_var($email->recipients, FILTER_VALIDATE_EMAIL) !== false,
            'SMTP host, sender and recipient configured (delivery not tested)');

        $database = config(Database::class);
        $settings = $database->{$database->defaultGroup};
        if ($settings['database'] === '' || $settings['username'] === '') {
            $check(false, 'Database name and user configured');
        } else {
            try {
                $db = Database::connect();
                foreach (['bible_books_v', 'song_verses_v', 'songs_v', 'verbs_flections_v'] as $view) {
                    $row = $db->query(
                        'SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                        [$view],
                    )->getRowArray();
                    $check(($row['TABLE_TYPE'] ?? null) === 'VIEW', 'Database view ' . $view);
                    if (($row['TABLE_TYPE'] ?? null) === 'VIEW' && $view !== 'song_verses_v') {
                        $count = (int) $db->table($view)->countAllResults();
                        $check($count > 0, 'Data available in ' . $view);
                    }
                }
                $songSchema = $db->fieldExists('lyrics_status', 'songs') && $db->tableExists('song_resources');
                $check($songSchema, 'Song edition schema migrated');
                $studySchema = $db->tableExists('study_users') && $db->tableExists('study_account_tokens')
                    && $db->tableExists('study_notes') && $db->tableExists('study_note_passages')
                    && $db->tableExists('study_note_citations')
                    && $db->fieldExists('email_verified_at', 'study_users')
                    && $db->fieldExists('deleted_at', 'study_notes')
                    && $db->fieldExists('revision', 'study_notes')
                    && $db->fieldExists('highlight_color', 'study_notes')
                    && $db->fieldExists('end_chapter', 'study_note_passages');
                $check($studySchema, 'Study notebook, account recovery and note lifecycle schema migrated');
                if ($songSchema) {
                    $missingLyrics = $db->query(
                        "SELECT COUNT(*) AS count FROM songs s
                         WHERE s.lyrics_status != 'reference'
                         AND NOT EXISTS (SELECT 1 FROM song_verses v WHERE v.song_id = s.song_id AND v.verse = 1)",
                    )->getRowArray()['count'];
                    $check((int) $missingLyrics === 0, 'Readable songs have a first stanza; references need no lyrics');
                    $protectedLyrics = $db->query(
                        "SELECT COUNT(*) AS count FROM song_verses v JOIN songs s ON s.song_id = v.song_id
                         WHERE s.lyrics_status = 'reference'",
                    )->getRowArray()['count'];
                    $check((int) $protectedLyrics === 0, 'No lyrics stored for reference-only songs');
                }
                if (! $db->tableExists('bible_editions')) {
                    $check(false, 'Bible edition schema migrated');
                } else {
                    foreach (config(BibleEditions::class)->sources as $edition => $source) {
                        $check($db->table('bible_editions')->where('edition_id', $edition)->countAllResults() === 1,
                            'Bible edition imported: ' . $edition);
                        foreach (['books', 'chapters', 'verses'] as $kind) {
                            $builder = $db->table('bible_edition_' . $kind)->where('edition_id', $edition);
                            if ($kind === 'verses') {
                                $builder->where('verse >', 0);
                            }
                            $check($builder->countAllResults() === $source[$kind],
                                $edition . ' ' . $kind . ' count matches source');
                        }
                    }
                }
                $missing = 0;
                $partitions = new Partitions();
                foreach ($db->table('songs')->select('pdf_file')->where('pdf_file IS NOT NULL', null, false)
                    ->get()->getResultArray() as $row) {
                    $filename = $row['pdf_file'];
                    if ($filename === '') {
                        continue;
                    }
                    if (! $partitions->available($filename)) {
                        $missing++;
                    }
                }
                $check($missing === 0, 'Referenced PDF files available; missing: ' . $missing);
            } catch (DatabaseException $exception) {
                log_message('error', 'Preflight database checks failed; check database access and schema.');
                $check(false, 'Database access or schema invalid; consult local server logs');
            }
        }
        CLI::write('Manual checks still required: web root, access control, SMTP reception, PDF links, HTTP and visual acceptance.');

        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}

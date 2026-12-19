<?php

namespace Tualo\Office\VoteManagerCandidates\Routes;

use Exception;
use InvalidArgumentException;
use mysqli;
use RuntimeException;
use stdClass;
use Tualo\Office\Basic\Route;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\PugTexts\Pug\Text;
use Tualo\Office\VoteManagerApplication\Routes\Applications;
use Tualo\Office\VoteManagerCandidates\Profile;
use Tualo\Office\VoteManagerCandidates\Scopes\CandidateReadScope;
use Tualo\Office\VoteManagerCandidates\Scopes\CandidateWriteScope;

class Candidates extends Applications
{
    protected const PATH = '/votemanager-candidates';
    protected const RELEASE_COLUMN = 'use_in_candidates_form';
    protected const FIELD_TABLE = 'vm_candidates_fields';
    private const FINALIZED = 100;
    private const MESSAGE_LIMIT = 10000;
    private const TEXT_PATH = 'vm/candidates/backoffice/';

    public static function scope(): string
    {
        return CandidateReadScope::identifier();
    }

    protected static function writeScope(): string
    {
        return CandidateWriteScope::identifier();
    }

    public static function register()
    {
        self::registerEditorRoutes(dirname(__DIR__) . '/js/lazy/Editor.js');
        Route::add(self::PATH . '/photo', self::servePhoto(...), ['get'], true, [], self::scope());
        self::registerWriteRoute('/finalize', self::finalize(...));
        self::registerWriteRoute('/message', static fn(mysqli $db, stdClass $input) =>
            self::message($db, $input, self::sendTemplateMail(...)));
    }

    protected static function canEdit(array $record): bool
    {
        return (int) $record['state'] === Profile::ACCEPTED;
    }

    protected static function editorActions(array $record): array
    {
        $db = App::get('session')->getDB()->mysqli;
        $photo = $db->execute_query('select legacy.foto_x, legacy.foto_y, legacy.foto_w, legacy.foto_h
            from vm_candidate_photos p
            join ds_files f on f.file_id = p.file_id and f.table_name = ?
            left join vm_candidate_profile legacy on legacy.email = p.email
                and legacy.updated_at >= p.created_at
            where p.email = ?', ['vm_candidate_photos', $record['email']]);
        if (!$photo instanceof \mysqli_result) {
            throw new RuntimeException('Kandidatenfoto konnte nicht abgefragt werden.');
        }
        $legacyCrop = $photo->fetch_assoc();
        $actions = ['hasPhoto' => $legacyCrop !== null];
        if ($legacyCrop !== null) {
            $form = json_decode($record['form'], true, flags: JSON_THROW_ON_ERROR);
            if (!isset($form['foto_w']) && !isset($form['foto_h'])) {
                $form = $legacyCrop;
            }
            if (!empty($form['foto_w']) && !empty($form['foto_h'])) {
                $crop = [];
                foreach (['x', 'y', 'w', 'h'] as $key) {
                    $value = $form['foto_' . $key] ?? (in_array($key, ['x', 'y'], true) ? 0 : null);
                    if (!is_numeric($value) || $value < 0 || $value > 1) {
                        throw new RuntimeException('Ungültiger gespeicherter Bildausschnitt.');
                    }
                    $crop[$key] = (float) $value;
                }
                $actions['photoCrop'] = $crop;
            }
        }
        if (!Route::canAccessByScope(self::writeScope())) {
            return $actions;
        }
        if (self::canEdit($record)) {
            $actions['finalizeDialog'] = self::texts('finalize', ['title', 'message', 'confirm', 'cancel']);
        }
        if (filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
            $actions['messageDialog'] = self::texts('message', [
                'title', 'recipient', 'body', 'send', 'cancel', 'sending', 'sent',
            ]) + ['maxLength' => self::MESSAGE_LIMIT];
        }
        return $actions;
    }

    private static function servePhoto(): void
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        Route::$finished = true;
        if (!Route::canAccessByScope(self::scope())) {
            http_response_code(403);
            return;
        }

        try {
            $email = self::email($_GET['email'] ?? null);
            $file = self::photoFile(App::get('session')->getDB()->mysqli, $email);
        } catch (InvalidArgumentException) {
            http_response_code(400);
            return;
        } catch (RuntimeException $e) {
            App::logger('VoteManagerCandidates')->error('Kandidatenfoto konnte nicht geladen werden.', [
                'errorType' => $e::class,
                'code' => $e->getCode(),
            ]);
            http_response_code(500);
            return;
        }
        if ($file === null) {
            http_response_code(404);
            return;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($file['content']);
        $isPreviewable = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif', 'image/bmp'], true);
        if (($_GET['download'] ?? null) === '1') {
            $name = basename(str_replace('\\', '/', $file['name'])) ?: 'Kandidatenfoto';
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
            App::contenttype('application/octet-stream');
        } elseif ($isPreviewable) {
            App::contenttype($mime);
        } else {
            http_response_code(415);
            return;
        }
        http_response_code(200);
        App::body($file['content']);
    }

    private static function photoFile(mysqli $db, string $email): ?array
    {
        $result = $db->execute_query('select f.file_id, f.name, d.data
            from vm_application a ' . self::releasedJoin() . '
            join vm_candidate_photos p on p.email = a.email
            join ds_files f on f.file_id = p.file_id and f.table_name = ?
            join ds_files_data d on d.file_id = f.file_id
            where a.email = ?', ['vm_candidate_photos', $email]);
        if (!$result instanceof \mysqli_result) {
            throw new RuntimeException('Kandidatenfoto konnte nicht abgefragt werden.');
        }
        $file = $result->fetch_assoc();
        if ($file === null) {
            return null;
        }
        $encoded = $file['data'];
        if ($encoded === 'chunks') {
            $chunks = $db->execute_query('select data from ds_files_data_chunks where file_id = ? order by page', [$file['file_id']]);
            if (!$chunks instanceof \mysqli_result) {
                throw new RuntimeException('Dateiteile des Kandidatenfotos konnten nicht abgefragt werden.');
            }
            $encoded = implode('', array_column($chunks->fetch_all(MYSQLI_ASSOC), 'data'));
        }
        if (str_starts_with($encoded, 'data:')) {
            $encoded = explode(',', $encoded, 2)[1] ?? '';
        }
        $content = base64_decode($encoded, true);
        if ($content === false || $content === '') {
            throw new RuntimeException('Ungültige Bilddaten für Kandidatenfoto.');
        }
        return ['name' => $file['name'] ?? '', 'content' => $content];
    }

    private static function texts(string $section, array $keys): array
    {
        $texts = [];
        foreach ($keys as $key) {
            $path = self::TEXT_PATH . "$section/$key";
            $value = Text::get($path);
            if (trim($value) === '' || $value === "$path not defined") {
                throw new RuntimeException('Ein Text für den Kandidatureditor fehlt.');
            }
            $texts[$key] = $value;
        }
        return $texts;
    }

    private static function finalize(mysqli $db, stdClass $input): array
    {
        $record = self::loadRecord($db, self::email($input->email ?? null));
        if ($record === null) {
            return self::failure(404, 'Diese Kandidatur ist nicht verfügbar.');
        }
        if (!self::canEdit($record) || !hash_equals(self::editorData($db, $record)['version'], $input->version)) {
            return self::conflict();
        }

        if ($db->execute_query(
            'update vm_application a ' . self::releasedJoin() . '
            set a.state = ?, a.last_updated_by = getSessionUser()
            where a.email = ? and a.state = ? and cast(a.form as binary) = cast(? as binary)',
            [self::FINALIZED, $record['email'], Profile::ACCEPTED, $record['form']]
        ) !== true) {
            throw new RuntimeException('Die Kandidatur konnte nicht finalisiert werden.');
        }
        return $db->affected_rows === 1 ? [] : self::conflict();
    }

    private static function message(mysqli $db, stdClass $input, callable $send): array
    {
        $body = $input->message ?? null;
        if (!is_string($body) || trim($body) === '' || mb_strlen($body) > self::MESSAGE_LIMIT) {
            throw new InvalidArgumentException('Bitte geben Sie eine Nachricht mit maximal ' . self::MESSAGE_LIMIT . ' Zeichen ein.');
        }
        $record = self::loadRecord($db, self::email($input->email ?? null));
        if ($record === null) {
            return self::failure(404, 'Diese Kandidatur ist nicht verfügbar.');
        }
        if (!hash_equals(self::editorData($db, $record)['version'], $input->version)) {
            return self::conflict();
        }
        if (!filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Die Kandidatur hat keine gültige E-Mail-Adresse.');
        }

        $subject = self::texts('message', ['subject'])['subject'];
        try {
            $send($record['email'], $subject, 'vm-candidates-message-mail', ['lines' => preg_split('/\R/u', $body)]);
        } catch (Exception $e) {
            App::logger('VoteManagerCandidates')->error('E-Mail zur Kandidatur fehlgeschlagen.', [
                'errorType' => $e::class,
                'code' => $e->getCode(),
            ]);
            return self::failure(502, 'Die Nachricht konnte nicht versendet werden.');
        }
        return [];
    }
}

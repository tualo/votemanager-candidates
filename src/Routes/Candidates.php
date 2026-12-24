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
use Tualo\Office\VoteManagerApplication\ApplicationEditor;
use Tualo\Office\VoteManagerApplication\Routes\Applications;
use Tualo\Office\VoteManagerCandidates\Profile;
use Tualo\Office\VoteManagerCandidates\Scopes\CandidatePhotoWriteScope;
use Tualo\Office\VoteManagerCandidates\Scopes\CandidateReadScope;
use Tualo\Office\VoteManagerCandidates\Scopes\CandidateWriteScope;

class Candidates extends Applications
{
    protected const PATH = '/votemanager-candidates';
    protected const RELEASE_COLUMN = 'use_in_candidates_form';
    protected const FIELD_TABLE = 'vm_candidates_fields';
    private const FINALIZED = 100;
    private const MESSAGE_LIMIT = 10000;
    private const PHOTO_LIMIT = 5 * 1024 * 1024;
    private const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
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
        Route::add(self::PATH . '/photo', self::handlePhotoWrite(...), ['post'], true, [], CandidatePhotoWriteScope::identifier());
        self::registerWriteRoute('/finalize', self::finalize(...));
        self::registerWriteRoute('/message', static fn(mysqli $db, stdClass $input) =>
            self::message($db, $input, ApplicationEditor::sendTemplateMail(...)));
    }

    protected static function canEdit(array $record): bool
    {
        return (int) $record['state'] === Profile::ACCEPTED;
    }

    protected static function editorActions(array $record): array
    {
        $fileId = self::photoId(ApplicationEditor::db(), $record['email']);
        $actions = ['hasPhoto' => $fileId !== null];
        if (self::canEdit($record) && Route::canAccessByScope(CandidatePhotoWriteScope::identifier())) {
            $actions['photoVersion'] = self::photoVersion($record, $fileId);
            $actions['photoUploadLimit'] = self::PHOTO_LIMIT;
        }
        if ($actions['hasPhoto']) {
            $form = json_decode($record['form'], true, flags: JSON_THROW_ON_ERROR);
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

    private static function photoId(mysqli $db, string $email, bool $lock = false): ?string
    {
        return ApplicationEditor::select($db, "select p.file_id from vm_candidate_photos p
            join ds_files f on f.file_id = p.file_id and f.table_name = 'vm_candidate_photos'
            where p.email = ?" . ($lock ? ' for update' : ''), [$email])->fetch_row()[0] ?? null;
    }

    private static function photoVersion(array $record, ?string $fileId): string
    {
        return hash('sha256', json_encode([$record['email'], $record['form'], $fileId], JSON_THROW_ON_ERROR));
    }

    private static function handlePhotoWrite(): void
    {
        self::respond(static function () {
            if (!Route::canAccessByScope(self::scope()) || !Route::canAccessByScope(CandidatePhotoWriteScope::identifier())) {
                return self::failure(403, 'Keine Berechtigung zum Bearbeiten von Kandidatenfotos.');
            }
            if (($_POST['action'] ?? null) === 'upload') {
                return self::writePhoto(ApplicationEditor::db(), $_POST, self::uploadedPhoto($_FILES['photo'] ?? []));
            }
            if (($_POST['action'] ?? null) === 'crop') {
                return self::writePhoto(ApplicationEditor::db(), $_POST, null);
            }
            throw new InvalidArgumentException('Ungültige Fotoaktion.');
        });
    }

    private static function uploadedPhoto(array $upload): array
    {
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('Das Foto konnte nicht hochgeladen werden.');
        }
        $bytes = file_get_contents($upload['tmp_name'], false, null, 0, self::PHOTO_LIMIT + 1);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::PHOTO_LIMIT) {
            throw new InvalidArgumentException('Das Foto darf höchstens 5 MiB groß sein.');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !in_array($info['mime'], self::PHOTO_TYPES, true) || $info[0] * $info[1] > 40000000) {
            throw new InvalidArgumentException('Erlaubt sind JPEG, PNG und WebP mit höchstens 40 Megapixeln.');
        }
        return [
            'name' => 'Kandidatenfoto.' . match ($info['mime']) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            },
            'type' => $info['mime'],
            'data' => 'data:' . $info['mime'] . ';base64,' . base64_encode($bytes),
        ];
    }

    private static function writePhoto(mysqli $db, array $input, ?array $upload): array
    {
        $email = ApplicationEditor::email($input['email'] ?? null);
        if (!is_string($input['version'] ?? null)) {
            throw new InvalidArgumentException('Der Datenstand muss angegeben werden.');
        }
        if (!$db->begin_transaction()) {
            throw new RuntimeException('Fotoänderung konnte nicht gestartet werden.');
        }
        $committed = false;
        try {
            $record = self::editor()->loadRecord($db, $email, true);
            if ($record === null) {
                return self::failure(404, 'Diese Kandidatur ist nicht verfügbar.');
            }
            $fileId = self::photoId($db, $email, true);
            if (!self::canEdit($record) || !hash_equals(self::photoVersion($record, $fileId), $input['version'])) {
                return self::conflict();
            }
            if ($upload !== null) {
                if ($fileId !== null && ($input['replace'] ?? null) !== '1') {
                    throw new InvalidArgumentException('Das Ersetzen des vorhandenen Fotos muss bestätigt werden.');
                }
                self::storePhoto($db, $email, $fileId, $upload);
                $patch = array_fill_keys(Profile::CROP_FIELDS, null);
            } else {
                if ($fileId === null) {
                    return self::failure(404, 'Kein Kandidatenfoto vorhanden.');
                }
                $patch = Profile::cropPatch($input);
                if ($patch['foto_x'] + $patch['foto_w'] > 1.00001 || $patch['foto_y'] + $patch['foto_h'] > 1.00001) {
                    throw new InvalidArgumentException('Der Bildausschnitt liegt außerhalb des Fotos.');
                }
            }
            self::photoStatement($db, 'update vm_application
                set form = json_merge_patch(form, convert(cast(? as binary) using utf8mb4)), last_updated_by = getSessionUser()
                where email = ?', [json_encode($patch, JSON_THROW_ON_ERROR), $email]);
            if (!$db->commit()) {
                throw new RuntimeException('Fotoänderung konnte nicht gespeichert werden.');
            }
            $committed = true;
            return [];
        } finally {
            if (!$committed && !$db->rollback()) {
                throw new RuntimeException('Fotoänderung konnte nicht zurückgerollt werden.');
            }
        }
    }

    private static function storePhoto(mysqli $db, string $email, ?string $oldId, array $file): void
    {
        $id = ApplicationEditor::select($db, 'select uuid()')->fetch_row()[0];
        self::photoStatement($db, "insert into ds_files (file_id, table_name, name, path, size, mtime, ctime, type, hash, login)
            values (?, 'vm_candidate_photos', ?, concat('files/', ?), ?, now(), now(), ?, md5(?), getSessionUser())",
            [$id, $file['name'], $id, strlen($file['data']), $file['type'], $file['data']]);
        self::photoStatement($db, 'insert into ds_files_data (file_id, data) values (?, ?)', [$id, $file['data']]);
        self::photoStatement($db, 'insert into vm_candidate_photos (email, file_id) values (?, ?)
            on duplicate key update file_id = values(file_id), created_at = current_timestamp()', [$email, $id]);
        if ($oldId !== null) {
            self::photoStatement($db, "delete from ds_files where file_id = ? and table_name = 'vm_candidate_photos'
                and not exists (select 1 from vm_candidate_photos where file_id = ?)", [$oldId, $oldId]);
        }
    }

    private static function photoStatement(mysqli $db, string $sql, array $params): void
    {
        if ($db->execute_query($sql, $params) !== true) {
            throw new RuntimeException('Kandidatenfoto konnte nicht gespeichert werden.');
        }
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
            $email = ApplicationEditor::email($_GET['email'] ?? null);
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
            from vm_application a ' . self::editor()->releasedJoin() . '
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
        $editor = self::editor();
        $record = $editor->loadRecord($db, ApplicationEditor::email($input->email ?? null));
        if ($record === null) {
            return self::failure(404, 'Diese Kandidatur ist nicht verfügbar.');
        }
        if (!self::canEdit($record) || !hash_equals($editor->editorData($db, $record)['version'], $input->version)) {
            return self::conflict();
        }

        if ($db->execute_query(
            'update vm_application a ' . $editor->releasedJoin() . '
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
        $editor = self::editor();
        $record = $editor->loadRecord($db, ApplicationEditor::email($input->email ?? null));
        if ($record === null) {
            return self::failure(404, 'Diese Kandidatur ist nicht verfügbar.');
        }
        if (!hash_equals($editor->editorData($db, $record)['version'], $input->version)) {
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

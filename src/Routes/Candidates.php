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
        if (!Route::canAccessByScope(self::writeScope())) {
            return [];
        }
        $actions = [];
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

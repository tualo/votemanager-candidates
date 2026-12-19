<?php

namespace Tualo\Office\VoteManagerCandidates;

use InvalidArgumentException;
use JsonException;
use mysqli;
use RuntimeException;
use Tualo\Office\Basic\TualoApplication as App;

class Profile
{
    public const ACCEPTED = 2;
    private const FIELD_LIMITS = [
        'unternehmenstaetigkeit' => 50, 'beschaeftigte' => 50, 'unterwahlgruppe' => 50,
        'bezirk' => 50, 'website' => 255, 'linkedin' => 255, 'instagram' => 255,
        'tiktok' => 255, 'facebook' => 255, 'wahlslogan' => 50, 'statement' => 500,
    ];
    private const CROP_FIELDS = ['foto_x', 'foto_y', 'foto_w', 'foto_h', 'foto_ratio'];

    public static function update(string $email, string $action, array $input = []): ?string
    {
        try {
            $patch = match ($action) {
                'profile' => self::profilePatch($input),
                'crop' => self::cropPatch($input),
                'clearCrop' => array_fill_keys(self::CROP_FIELDS, null),
                default => throw new InvalidArgumentException('Ungültige Profilaktion.'),
            };
            $db = App::get('session')->getDB()?->mysqli
                ?? throw new RuntimeException('Mandantendatenbank nicht verfügbar.');
            return self::applyPatch($db, $email, $patch, $action === 'clearCrop')
                ? null : 'Dieses Profil ist nicht mehr zur Bearbeitung freigegeben.';
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        } catch (RuntimeException | JsonException $e) {
            App::logger('VoteManagerCandidates')->error('Kandidatenprofil konnte nicht gespeichert werden.', [
                'errorType' => $e::class,
                'code' => $e->getCode(),
            ]);
            return 'Die Änderungen konnten nicht gespeichert werden.';
        }
    }

    private static function profilePatch(array $input): array
    {
        $patch = [];
        foreach (self::FIELD_LIMITS as $field => $limit) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || mb_strlen($value) > $limit) {
                throw new InvalidArgumentException('Die Profildaten enthalten einen ungültigen oder zu langen Wert.');
            }
            $patch[$field] = $value;
        }
        return $patch;
    }

    private static function cropPatch(array $input): array
    {
        $patch = [];
        foreach (self::CROP_FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (!is_string($value) || !is_numeric($value)) {
                throw new InvalidArgumentException('Ungültiger Bildausschnitt.');
            }
            $number = (float) $value;
            $valid = match ($field) {
                'foto_x', 'foto_y' => $number >= 0 && $number <= 1,
                'foto_w', 'foto_h' => $number > 0 && $number <= 1,
                'foto_ratio' => $number > 0 && $number < 10000,
            };
            if (!$valid) {
                throw new InvalidArgumentException('Ungültiger Bildausschnitt.');
            }
            $patch[$field] = $number;
        }
        return $patch;
    }

    private static function applyPatch(mysqli $db, string $email, array $patch, bool $clearLegacyCrop): bool
    {
        $join = $clearLegacyCrop ? 'left join vm_candidate_profile p on p.email = a.email' : '';
        $clearLegacy = $clearLegacyCrop ? ', p.foto_x = null, p.foto_y = null, p.foto_w = null, p.foto_h = null, p.foto_ratio = null' : '';
        if ($db->execute_query(
            "update vm_application a $join
            set a.form = json_merge_patch(a.form, convert(cast(? as binary) using utf8mb4)),
                a.last_updated_by = a.email $clearLegacy
            where a.email = ? and a.state = ?",
            [json_encode($patch, JSON_THROW_ON_ERROR), $email, self::ACCEPTED]
        ) !== true) {
            throw new RuntimeException('Profilangaben konnten nicht gespeichert werden.');
        }
        if ($db->affected_rows > 0) {
            return true;
        }
        return $db->execute_query(
            'select 1 from vm_application where email = ? and state = ?',
            [$email, self::ACCEPTED]
        )->fetch_row() !== null;
    }
}

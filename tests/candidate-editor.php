<?php

namespace Tualo\Office\Basic {
    class Route
    {
        public static array $routes = [];
        public static array $scopes = ['votemanager-candidates.read', 'votemanager-candidates.write'];
        public static bool $finished = false;

        public static function add(string $path, callable $handler, array $methods, bool $session, array $inputs = [], string $scope = 'basic'): void
        {
            self::$routes[$methods[0] . ' ' . $path] = [$handler, $session, $scope];
        }

        public static function canAccessByScope(string $scope): bool
        {
            return in_array($scope, self::$scopes, true);
        }
    }

    abstract class Scope
    {
        public static function identifier(): string { return static::$identifier; }
    }

    class RouteWrapper {}

    class TualoApplication
    {
        public static \mysqli $db;
        public static array $results = [];
        public static string $body = '';
        public static string $type = '';

        public static function get(string $key): object
        {
            return new class {
                public function getDB(): object { return (object) ['mysqli' => TualoApplication::$db]; }
            };
        }

        public static function logger(string $name): object
        {
            return new class {
                public function warning(mixed ...$args): void {}
                public function error(mixed ...$args): void {}
            };
        }

        public static function contenttype(string $type): void { self::$type = $type; }
        public static function body(string $body): void { self::$body = $body; }
        public static function result(string $key, mixed $value): void { self::$results[$key] = $value; }
    }
}

namespace Tualo\Office\PugTexts\Pug {
    class Text
    {
        public static function get(string $path): string { return $path; }
    }
}

namespace {
    use Tualo\Office\Basic\Route;
    use Tualo\Office\Basic\TualoApplication as App;
    use Tualo\Office\VoteManagerCandidates\Profile;
    use Tualo\Office\VoteManagerCandidates\Routes\Candidates;

    require __DIR__ . '/../../votemanager-application/src/ApplicationEditorException.php';
    require __DIR__ . '/../../votemanager-application/src/ApplicationEditor.php';
    require __DIR__ . '/../../votemanager-application/src/Routes/Applications.php';
    require __DIR__ . '/../src/Scopes/CandidateReadScope.php';
    require __DIR__ . '/../src/Scopes/CandidateWriteScope.php';
    require __DIR__ . '/../src/Scopes/CandidatePhotoWriteScope.php';
    require __DIR__ . '/../src/Profile.php';
    require __DIR__ . '/../src/Routes/Candidates.php';

    function expect(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $port = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
    if (!$port) {
        throw new RuntimeException('Usage: php tests/candidate-editor.php <disposable MariaDB port>');
    }
    $db = App::$db = new mysqli('127.0.0.1', 'root', '', 'vm_editor_test', $port);
    $db->set_charset('utf8mb4');
    $db->query('create temporary table vm_application (
        email varchar(255) primary key, state int, form json not null,
        last_updated_by varchar(255), updated_at timestamp default current_timestamp() on update current_timestamp()
    ) engine=InnoDB');
    $db->query('create temporary table vm_application_states (id int primary key, name varchar(50), use_in_candidates_form boolean)');
    $db->query("insert into vm_application_states values (1, 'Eingereicht', 0), (2, 'Angenommen', 1), (100, 'Finalisiert', 1)");
    $db->query('create temporary table vm_application_fields_types (field_type varchar(255) primary key)');
    $db->query("insert into vm_application_fields_types values ('langtext'), ('text')");
    $db->query('create temporary table vm_candidates_fields (
        field_name varchar(255) primary key, field_label varchar(255), field_type varchar(255),
        field_required boolean, field_backend_visible boolean, field_backend_editable boolean,
        field_section varchar(255), sort_order int,
        field_list_visible boolean not null default 0, field_list_filter boolean not null default 0
    )');
    $db->query("insert into vm_candidates_fields
        (field_name, field_label, field_type, field_required, field_backend_visible, field_backend_editable, field_section, sort_order) values
        ('statement', 'Statement', 'langtext', 0, 1, 1, 'Profil', 1),
        ('private', 'Intern', 'text', 0, 0, 0, 'Profil', 2)");
    $db->query('create temporary table vm_candidate_photos (
        email varchar(255) primary key, file_id varchar(36), created_at timestamp default current_timestamp()
    )');
    $db->query('create temporary table ds_files (
        file_id varchar(36) primary key, table_name varchar(255), name varchar(255),
        path varchar(255), size int, mtime datetime, ctime datetime, type varchar(255), hash varchar(36), login varchar(255)
    )');
    $db->query('create temporary table ds_files_data (file_id varchar(36) primary key, data text)');
    $db->query('create temporary table ds_files_data_chunks (file_id varchar(36), page int, data text)');
    $ddl = file_get_contents(__DIR__ . '/../src/sql/install/ddl.sql');
    preg_match('/create table if not exists `vm_candidate_profile`.*?;\s/s', $ddl, $legacy);
    $db->query(str_replace('create table if not exists', 'create temporary table', preg_replace(
        '/,\s*constraint `fk_vm_candidate_profile_application`.*?on update cascade on delete cascade/s', '', $legacy[0]
    )));

    $email = 'test@example.invalid';
    $db->execute_query('insert into vm_application (email, state, form) values (?, 2, ?), (?, 1, ?)',
        [$email, '{"statement":"alt","private":"intern","name":"Beispiel"}', 'unreleased@example.invalid', '{}']);
    $db->execute_query('insert into vm_candidate_profile (email, statement, foto_x) values (?, ?, ?)', [$email, 'Profil alt', .25]);
    $migrate = static function () use ($db): void {
        $sql = file_get_contents(__DIR__ . '/../src/sql/install/migrate_profile.sql');
        $sql = preg_replace('/^(?:delimiter|--).*$/m', '', $sql);
        foreach (explode(';', $sql) as $statement) {
            if (trim($statement) !== '') {
                $db->query($statement);
            }
        }
    };
    $form = static fn() => json_decode($db->execute_query('select form from vm_application where email = ?', [$email])->fetch_row()[0], true, flags: JSON_THROW_ON_ERROR);
    $migrate();
    expect($form()['statement'] === 'Profil alt' && (float) $form()['foto_x'] === .25
        && $form()['name'] === 'Beispiel', 'Migration keeps unrelated application keys and imports profile and crop');

    Candidates::register();
    $db->query('create temporary table ds_access (table_name varchar(100), role varchar(100), `read` boolean)');
    $db->query('create temporary table view_session_groups (`group` varchar(100))');
    $db->query("update vm_candidates_fields set field_list_visible = 1, field_list_filter = 1 where field_name = 'statement'");
    $listRoute = Route::$routes['get /votemanager-candidates/records'];
    expect(array_slice($listRoute, 1) === [true, 'votemanager-candidates.read'], 'Candidate list requires its own read scope');
    expect(array_slice(Route::$routes['get /votemanager-candidates/export'], 1) === [true, 'votemanager-candidates.read'],
        'Candidate export requires its own read scope');
    expect(array_slice(Route::$routes['get /votemanager-candidates/history'], 1) === [true, 'votemanager-candidates.read'],
        'Candidate history requires its own read scope');
    expect(array_slice(Route::$routes['get /votemanager-candidates/pdf$'], 1) === [true, 'votemanager-candidates.read'],
        'Candidate PDFs require their own read scope');
    $_GET = ['filter' => '[{"property":"form_statement","operator":"like","value":"Profil"}]'];
    App::$results = [];
    $listRoute[0]();
    expect(App::$results['success'] && App::$results['total'] === 1
        && array_column(App::$results['metaData']['listColumns'], 'dataIndex') === ['form_statement']
        && App::$results['data'][0]['formValues']->form_statement === 'Profil alt',
        'Candidate list filters and displays its own configured fields from the application JSON');
    $get = static function (string $address): array {
        $_GET = ['email' => $address];
        App::$results = [];
        Route::$routes['get /votemanager-candidates/record'][0]();
        return App::$results;
    };
    foreach (['record', 'finalize', 'message'] as $path) {
        expect(array_slice(Route::$routes['post /votemanager-candidates/' . $path], 1) === [true, 'votemanager-candidates.write'], 'Candidate write action has its own scope');
    }
    expect($get('unreleased@example.invalid')['success'] === false && http_response_code() === 404, 'Unreleased candidate is not displayed');
    $data = $get($email);
    expect(array_column($data['fields'], 'field_name') === ['statement'] && isset($data['finalizeDialog'], $data['messageDialog']),
        'Candidate editor uses its own visible fields and actions');
    expect($data['hasPhoto'] === false, 'Editor reports a missing photo separately from the editable fields');
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGNgAAAAAgABSK+kcQAAAABJRU5ErkJggg==';
    $db->execute_query('insert into vm_candidate_photos (email, file_id) values (?, ?), (?, ?)', [$email, 'photo', 'unreleased@example.invalid', 'photo']);
    $db->query("insert into ds_files (file_id, table_name, name) values ('photo', 'vm_candidate_photos', 'Kandidatenfoto.png')");
    $db->query("insert into ds_files_data values ('photo', 'chunks')");
    $db->execute_query('insert into ds_files_data_chunks values (?, 1, ?), (?, 0, ?)',
        ['photo', substr($png, 40), 'photo', 'data:image/png;base64,' . substr($png, 0, 40)]);
    $photoRoute = Route::$routes['get /votemanager-candidates/photo'];
    expect(array_slice($photoRoute, 1) === [true, 'votemanager-candidates.read'], 'Photo route requires candidate read scope');
    $photo = static function (array $query) use ($photoRoute): int {
        $_GET = $query;
        App::$body = '';
        $photoRoute[0]();
        return http_response_code();
    };
    Route::$scopes = ['votemanager-candidates.read'];
    expect($get($email)['hasPhoto'] === true && $photo(['email' => $email]) === 200
        && App::$type === 'image/png' && App::$body === base64_decode($png), 'Read-only user can preview the chunked photo');
    expect($photo(['email' => $email, 'download' => '1']) === 200
        && App::$type === 'application/octet-stream' && App::$body === base64_decode($png), 'Download returns the original photo bytes');
    expect(!isset($get($email)['photoCrop']), 'Without a complete crop the editor shows the original');
    $db->execute_query('update vm_candidate_profile
        set foto_x = .1, foto_y = 0, foto_w = .7, foto_h = .8, crop_migrated_to_form = 0 where email = ?', [$email]);
    expect(!isset($get($email)['photoCrop']), 'The editor does not read the legacy table directly');
    $migrate();
    expect($get($email)['photoCrop'] === ['x' => .1, 'y' => 0.0, 'w' => .7, 'h' => .8],
        'A crop saved by an older portal after migration is transferred to the central profile');
    expect(Profile::update($email, 'crop', [
        'foto_x' => '.25', 'foto_y' => '0', 'foto_w' => '.5', 'foto_h' => '.75', 'foto_ratio' => '1',
    ]) === null && $get($email)['photoCrop'] === ['x' => .25, 'y' => 0.0, 'w' => .5, 'h' => .75],
        'Editor receives normalized crop coordinates without adding editable fields');
    expect($photo(['email' => 'unreleased@example.invalid']) === 404 && App::$body === '', 'Unreleased candidate photo stays private');
    Route::$scopes = [];
    expect($photo(['email' => $email]) === 403 && App::$body === '', 'Photo cannot be accessed without the read scope');
    Route::$scopes = ['votemanager-candidates.read', 'votemanager-candidates.write'];
    $call = static fn(string $method, mixed ...$args) => (new ReflectionMethod(Candidates::class, $method))->invoke(null, ...$args);
    $writePhotoRoute = Route::$routes['post /votemanager-candidates/photo'];
    expect(array_slice($writePhotoRoute, 1) === [true, 'votemanager-candidates.photo.write'], 'Photo writes have a separate scope');
    expect(!isset($get($email)['photoVersion']), 'Candidate write scope alone does not grant photo editing');
    $_POST = ['action' => 'crop'];
    $writePhotoRoute[0]();
    expect(http_response_code() === 403, 'The photo handler rejects users without the photo scope');
    Route::$scopes = ['votemanager-candidates.read', 'votemanager-candidates.photo.write'];
    $photoInput = ['email' => $email, 'version' => $get($email)['photoVersion']];
    $pngFile = ['name' => 'Kandidatenfoto.png', 'type' => 'image/png', 'data' => 'data:image/png;base64,' . $png];
    try {
        $call('writePhoto', $db, $photoInput, $pngFile);
        throw new RuntimeException('Photo was replaced without confirmation');
    } catch (InvalidArgumentException $expected) {
        expect(str_contains($expected->getMessage(), 'bestätigt'), 'Replacement requires confirmation');
    }
    expect($call('writePhoto', $db, $photoInput + ['replace' => '1'], $pngFile) === []
        && !isset($get($email)['photoCrop']) && $photo(['email' => $email]) === 200
        && App::$body === base64_decode($png), 'Replacing a photo resets its crop and serves the new image');
    $cropInput = ['foto_x' => '.1', 'foto_y' => '0', 'foto_w' => '.6', 'foto_h' => '.8', 'foto_ratio' => '1'];
    expect($call('writePhoto', $db, $photoInput + $cropInput, null)['success'] === false
        && http_response_code() === 409, 'The crop of a replaced image cannot be applied to the new photo');
    $_POST = array_replace($photoInput, ['action' => 'crop', 'version' => $get($email)['photoVersion']]) + $cropInput;
    $writePhotoRoute[0]();
    expect($get($email)['photoCrop'] === ['x' => .1, 'y' => 0.0, 'w' => .6, 'h' => .8],
        'Photo scope and read access are sufficient to save a crop centrally');
    Route::$scopes = ['votemanager-candidates.read', 'votemanager-candidates.write'];
    $input = (object) ['email' => $email, 'version' => $data['version'], 'changes' => (object) ['statement' => 'Backoffice']];
    $editor = $call('editor');
    expect($editor->saveRecord($db, $input) === [], 'Candidate editor saves to central JSON');
    $migrate();
    expect($form()['statement'] === 'Backoffice', 'Reinstall does not restore stale legacy content');
    expect(Profile::update($email, 'clearCrop') === null && !isset($form()['foto_x'])
        && $form()['private'] === 'intern', 'Public crop removal only removes crop metadata');
    $migrate();
    expect(!isset($get($email)['photoCrop']), 'Clearing the crop does not revive a legacy crop');
    $db->execute_query("update vm_application set form = json_set(form, '$.unterwahlgruppe', '3') where email = ?", [$email]);
    expect(Profile::update($email, 'profile', ['website' => 'example.invalid']) === null
        && $form()['website'] === 'example.invalid' && $form()['unterwahlgruppe'] === '3'
        && $form()['statement'] === 'Backoffice', 'Public profile updates leave omitted and unrelated fields intact');
    expect($call('finalize', $db, $input)['success'] === false && http_response_code() === 409, 'Stale candidate cannot be finalized');
    $input->version = $get($email)['version'];
    $input->message = "Ihre Nachricht\nZweite Zeile";
    $input->recipient = 'ignored@example.invalid';
    $sent = [];
    $notify = static function (mixed ...$args) use (&$sent): void { $sent[] = $args; };
    expect($call('message', $db, $input, $notify) === []
        && $sent === [[$email, 'vm/candidates/backoffice/message/subject', 'vm-candidates-message-mail',
            ['lines' => ['Ihre Nachricht', 'Zweite Zeile']]]], 'Free text is sent only to the record address');
    expect($call('finalize', $db, $input) === [] && count($sent) === 1, 'Finalizing sets the status without another mail');
    $finalized = $get($email);
    Route::$scopes[] = 'votemanager-candidates.photo.write';
    expect(!isset($get($email)['photoVersion'])
        && $call('writePhoto', $db, $photoInput + $cropInput, null)['success'] === false
        && http_response_code() === 409, 'A finalized candidate photo is read-only');
    expect(!$finalized['canWrite'] && !isset($finalized['finalizeDialog']) && isset($finalized['messageDialog']),
        'Finalized candidate is read-only but can still be contacted');
    expect(Profile::update($email, 'profile', ['statement' => 'Nicht ändern']) !== null
        && $form()['statement'] === 'Backoffice', 'A finalized candidate cannot overwrite the central JSON via the portal');
    echo "Candidate editor checks passed.\n";
}

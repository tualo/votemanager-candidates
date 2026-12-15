<?php

namespace Tualo\Office\VoteManagerCandidates\Commands;

use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\CommandLineInstallSQL;

class InstallMain extends CommandLineInstallSQL implements ICommandline
{

    public static function getDir(): string
    {
        return dirname(__DIR__, 1);
    }
    public static $shortName  = 'votemanager-candidates';
    public static $files = [
        'install/ddl' => 'setup votemanager-candidates tables',
        'install/vm_candidates_fields' => 'setup candidate editor fields',
        'install/migrate_profile' => 'migrate legacy profiles to application JSON',
    ];
}

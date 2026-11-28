<?php

namespace Tualo\Office\VoteManagerCandidates\Commands;

use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\CommandLineInstallSQL;

class InstallInitial extends CommandLineInstallSQL implements ICommandline
{

    public static function getDir(): string
    {
        return dirname(__DIR__, 1);
    }
    public static $shortName  = 'votemanager-candidates-initial';
    public static $files = [
        'install/page' => 'insert initial candidates page and middleware'
    ];
}

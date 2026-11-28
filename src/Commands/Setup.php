<?php

namespace Tualo\Office\VoteManagerCandidates\Commands;

use Garden\Cli\Cli;
use Garden\Cli\Args;
use Tualo\Office\VoteManagerApplication\Commands\Setup as ApplicationSetup;

/**
 * Komplettes Setup der Kandidaten-Profilplattform.
 * Baut auf dem Setup von tualo/votemanager-application auf (gemeinsame
 * OTP-/Branding-/SCSS-Basis) und installiert zusätzlich die eigenen
 * Tabellen, Pug-Templates und SCSS-Dateien.
 */
class Setup extends ApplicationSetup
{

    public static function getHeadLine(): string
    {
        return 'VoteManager Candidates Setup';
    }
    public static function getCommandName(): string
    {
        return 'votemanager-candidates';
    }
    public static function getCommandDescription(): string
    {
        return 'perform a complete votemanager-candidates setup';
    }
    public static function setup(Cli $cli)
    {
        $cli->command(self::getCommandName())
            ->description(self::getCommandDescription())
            ->opt('client', 'only use this client', true, 'string')
            ->opt('user', 'only use this user', true, 'string');
    }

    public static function getCommands(Args $args): array
    {
        $parentCommands = parent::getCommands($args);
        $commands = [
            ...$parentCommands,
            'install-sql-votemanager-candidates',
            'install-pug-votemanager-candidates',
            'install-scss-votemanager-candidates'
        ];

        // remove duplicates
        $commands = array_unique($commands);

        return $commands;
    }
}

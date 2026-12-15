<?php

namespace Tualo\Office\VoteManagerCandidates\Scopes;

use Tualo\Office\Basic\Scope;

class CandidateReadScope extends Scope
{
    protected static string $identifier = 'votemanager-candidates.read';
    protected static array $name = ['EN' => 'View candidates', 'DE' => 'Kandidaturen einsehen'];
    protected static array $description = [
        'EN' => 'View configured fields in released candidate states.',
        'DE' => 'Konfigurierte Felder in freigegebenen Kandidaturzuständen einsehen.',
    ];
}

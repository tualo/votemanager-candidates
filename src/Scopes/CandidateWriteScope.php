<?php

namespace Tualo\Office\VoteManagerCandidates\Scopes;

use Tualo\Office\Basic\Scope;

class CandidateWriteScope extends Scope
{
    protected static string $identifier = 'votemanager-candidates.write';
    protected static array $name = ['EN' => 'Edit candidates', 'DE' => 'Kandidaturen bearbeiten'];
    protected static array $description = [
        'EN' => 'Edit, finalize and contact candidates. Also requires the read scope.',
        'DE' => 'Kandidaturen bearbeiten, finalisieren und anschreiben. Der Lesescope ist zusätzlich erforderlich.',
    ];
}

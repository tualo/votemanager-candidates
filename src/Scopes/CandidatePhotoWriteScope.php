<?php

namespace Tualo\Office\VoteManagerCandidates\Scopes;

use Tualo\Office\Basic\Scope;

class CandidatePhotoWriteScope extends Scope
{
    protected static string $identifier = 'votemanager-candidates.photo.write';
    protected static array $name = ['EN' => 'Edit candidate photos', 'DE' => 'Kandidatenfotos bearbeiten'];
    protected static array $description = [
        'EN' => 'Upload, replace and crop candidate photos. Also requires the read scope.',
        'DE' => 'Kandidatenfotos hochladen, ersetzen und zuschneiden. Der Lesescope ist zusätzlich erforderlich.',
    ];
}

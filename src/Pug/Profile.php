<?php

namespace Tualo\Office\VoteManagerCandidates\Pug;

use Tualo\Office\PUG\IPUGFunction;
use Tualo\Office\VoteManagerCandidates\Profile as CandidateProfile;

class Profile implements IPUGFunction
{
    public static function register(): array
    {
        return ['pug_name' => 'updateCandidateProfile', 'function' => CandidateProfile::update(...)];
    }
}

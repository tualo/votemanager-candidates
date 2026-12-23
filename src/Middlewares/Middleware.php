<?php

namespace Tualo\Office\VoteManagerCandidates\Middlewares;

use Tualo\Office\Basic\TualoApplication;
use Tualo\Office\Basic\IMiddleware;

class Middleware implements IMiddleware
{
    public static function register()
    {
        TualoApplication::use('votemanager-candidates', static function () {
            $base = './votemanager-candidates-js/';
            TualoApplication::javascript('votemanager-candidates-photo-crop', $base . 'photo-crop.js', [], -10000);
            TualoApplication::javascript('votemanager-candidates-photo-box', $base . 'photo-box.js', [], -10000);
            TualoApplication::stylesheet($base . 'photo-crop.css');
        }, -100, [
            'needActiveSession' => true,
        ]);
    }
}

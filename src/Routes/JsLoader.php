<?php

namespace Tualo\Office\VoteManagerCandidates\Routes;

use Tualo\Office\Basic\Route as BasicRoute;
use Tualo\Office\Basic\RouteSecurityHelper;

class JsLoader extends \Tualo\Office\Basic\RouteWrapper
{
    public static function register()
    {


        BasicRoute::add('/votemanager-candidates-js/(?P<file>photo-crop\.js|photo-box\.js|photo-crop\.css)$', static function ($matches) {
            RouteSecurityHelper::serveSecureStaticFile(
                $matches['file'],
                dirname(__DIR__) . '/js/lib/',
                ['js', 'css'],
                ['js' => 'application/javascript', 'css' => 'text/css']
            );
            BasicRoute::$finished = true;
        }, ['get'], true);
    }
}

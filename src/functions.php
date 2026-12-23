<?php

require_once "Commands/InstallMain.php";
require_once "Commands/InstallInitial.php";
require_once "Commands/InstallPug.php";
require_once "Commands/InstallScss.php";
require_once "Commands/Setup.php";
require_once "Compiler.php";
require_once "Scopes/CandidateReadScope.php";
require_once "Scopes/CandidateWriteScope.php";
require_once "Scopes/CandidatePhotoWriteScope.php";
require_once "Pug/Profile.php";
require_once "Routes/Candidates.php";
require_once "Routes/Js.php";
require_once "Routes/JsLoader.php";
require_once "Middlewares/Middleware.php";

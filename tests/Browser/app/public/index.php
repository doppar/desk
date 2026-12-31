<?php

use Phaseolies\Http\Request;

require __DIR__ . '/../autoload.php';
$app = require __DIR__ . '/../runtime/app.php';

$app->dispatch(Request::capture())->terminate();

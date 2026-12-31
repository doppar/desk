<?php

use Phaseolies\Application;

return ($app = new Application(dirname(__DIR__)))->configure(app: $app)->build();

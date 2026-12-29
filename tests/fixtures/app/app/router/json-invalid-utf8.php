<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => ['name' => "a\xff"]);

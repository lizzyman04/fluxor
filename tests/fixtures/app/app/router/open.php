<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => 'open');
Flow::POST()->do(fn($req) => 'posted');

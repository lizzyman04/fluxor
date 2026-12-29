<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(function ($req) {
    throw new RuntimeException('boom-marker');
});

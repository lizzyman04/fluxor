<?php

use Fluxor\Core\Routing\Flow;

foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
    Flow::$method()->do(fn($req) => $req->all());
}
// Flow::PUT() Flow::PATCH() Flow::DELETE()

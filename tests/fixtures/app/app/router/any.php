<?php

use Fluxor\Core\Routing\Flow;

Flow::any(fn($req) => 'any ' . $req->method);

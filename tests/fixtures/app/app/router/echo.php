<?php

use Fluxor\Core\Routing\Flow;

Flow::POST()->do(fn($req) => ['type' => $req->header('content-type'), 'json' => $req->json]);

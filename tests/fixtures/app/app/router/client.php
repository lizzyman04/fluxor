<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => ['ip' => $req->getClientIp(), 'secure' => $req->isSecure(), 'url' => base_url('x')]);

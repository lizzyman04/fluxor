<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => ['path' => $req->param('path')]);

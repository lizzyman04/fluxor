<?php

use Fluxor\Core\Routing\Flow;
use Fluxor\Core\View;

Flow::GET()->do(fn($req) => View::csrfField());
Flow::POST()->do(fn($req) => ['valid' => $req->validateCsrf()]);

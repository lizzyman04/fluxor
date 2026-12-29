<?php

use Fluxor\Core\Routing\Flow;
use Fluxor\Core\Http\Response;

Flow::GET()->do(fn($req) => Response::download(__DIR__ . '/../../file.txt', 'a"/ x="relatório.txt'));

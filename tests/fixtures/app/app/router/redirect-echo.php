<?php

use Fluxor\Core\Http\Response;
use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn() => Response::redirect('/client')->header('X-Hop', 'first'));

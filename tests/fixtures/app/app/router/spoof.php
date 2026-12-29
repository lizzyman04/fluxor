<?php

use Fluxor\Core\Routing\Flow;
use Fluxor\Core\View;

Flow::GET()->do(fn($req) => View::method('PUT'));
Flow::PUT()->do(fn($req) => 'put');
Flow::POST()->do(fn($req) => 'post');

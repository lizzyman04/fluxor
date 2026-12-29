<?php

use Fluxor\Core\Routing\Flow;

Flow::cors(['allowed_origins' => ['https://only.example'], 'allowed_methods' => ['GET']]);

Flow::GET()->do(fn($req) => 'restricted');

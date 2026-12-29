<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => [
    'item' => Flow::route('items.show', ['id' => 7]),
    'known' => Flow::hasRoute('items.show'),
    'unknown' => Flow::hasRoute('nope'),
    'helpers' => (string) str('ok')->upper(),
]);

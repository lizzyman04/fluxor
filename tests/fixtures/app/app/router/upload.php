<?php

use Fluxor\Core\Routing\Flow;

Flow::POST()->do(fn($req) => [
    'fields' => $req->body,
    'files' => array_map(fn($f) => [$f['name'], $f['type'], file_get_contents($f['tmp_name'])], $req->files),
]);

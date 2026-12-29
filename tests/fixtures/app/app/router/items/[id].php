<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->name('items.show')->do(fn($req) => 'item ' . $req->param('id'));

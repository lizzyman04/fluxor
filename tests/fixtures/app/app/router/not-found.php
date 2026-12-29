<?php

use Fluxor\Core\Http\Response;

return fn($req) => Response::text('custom not found', 404);

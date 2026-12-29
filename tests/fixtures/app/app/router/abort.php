<?php

use Fluxor\Core\Routing\Flow;

Flow::GET()->do(fn($req) => abort(400, 'bad <script>'));

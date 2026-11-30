<?php
declare(strict_types=1);

// The only public PHP file. Everything else lives outside the web root:
// public_html/api/index.php → /data/horseand/app/bootstrap.php
require dirname(__DIR__, 2) . '/app/bootstrap.php';

(new App(hm_config()))->handleHttp();

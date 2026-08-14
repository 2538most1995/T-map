<?php
declare(strict_types=1);

// This page is frequently embedded in an iframe. Prevent the parent page or
// browser from reusing an older map shell after a deployment; versioned CSS
// and JavaScript URLs in index.html take care of the static assets.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require __DIR__ . '/index.html';

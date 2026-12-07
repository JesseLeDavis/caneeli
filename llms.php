<?php
// Served at /llms.txt (rewrite in .htaccess). See includes/llms.php.
require_once __DIR__ . '/includes/llms.php';
header('Content-Type: text/plain; charset=utf-8');
echo llms_markdown();

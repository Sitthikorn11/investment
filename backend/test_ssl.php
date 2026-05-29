<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    $response = \Illuminate\Support\Facades\Http::timeout(10)->get('https://cointelegraph.com/rss');
    echo "Success: " . $response->status();
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage();
}

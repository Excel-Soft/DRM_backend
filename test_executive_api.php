<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Laravel\Sanctum\Sanctum;

$user = User::where('username', '03317404026')->first();
if (!$user) {
    echo "User not found\n";
    exit(1);
}
Sanctum::actingAs($user);

try {
    $request = Illuminate\Http\Request::create('/api/sales/executive', 'GET', [
        'interval' => '',
        'activity_interval' => '1 DAY',
        'from_date' => '',
        'to_date' => ''
    ]);
    $response = app()->handle($request);
    echo "Status code: " . $response->getStatusCode() . "\n";
    echo "Content:\n" . $response->getContent() . "\n";
} catch (\Exception $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}

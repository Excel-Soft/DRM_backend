<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Laravel\Sanctum\Sanctum;

$user = User::where('username', '03317404026')->first();
Sanctum::actingAs($user);

try {
    echo "Testing GET /api/sales/executive under refactored service...\n";
    $request = Illuminate\Http\Request::create('/api/sales/executive', 'GET', [
        'interval' => '',
        'activity_interval' => '1 DAY',
        'from_date' => '',
        'to_date' => ''
    ]);
    $response = app()->handle($request);
    echo "Status: " . $response->getStatusCode() . "\n";
    if ($response->getStatusCode() === 200) {
        echo "Success! Targets count: " . count(json_decode($response->getContent(), true)['targets']['ab'] ?? []) . "\n";
    } else {
        echo "Response Content: " . $response->getContent() . "\n";
    }
} catch (\Exception $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n";
}

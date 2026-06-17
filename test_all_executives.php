<?php
ob_implicit_flush(true);
while (ob_get_level()) ob_end_clean();

require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Laravel\Sanctum\Sanctum;

$users = User::whereRaw("FIND_IN_SET('25', role_id) OR FIND_IN_SET('26', role_id)")->get();
echo "Found " . $users->count() . " executive users.\n";

$failedCount = 0;
foreach ($users as $idx => $user) {
    Sanctum::actingAs($user);
    try {
        $request = Illuminate\Http\Request::create('/api/sales/executive', 'GET', [
            'interval' => '',
            'activity_interval' => '1 DAY',
            'from_date' => '',
            'to_date' => ''
        ]);
        $response = app()->handle($request);
        if ($response->getStatusCode() !== 200) {
            echo "FAIL: User {$user->username} (ID: {$user->user_id}) returned status " . $response->getStatusCode() . "\n";
            echo "Content: " . substr($response->getContent(), 0, 500) . "\n\n";
            $failedCount++;
        }
    } catch (\Exception $e) {
        echo "EXCEPTION for {$user->username}: " . $e->getMessage() . "\n";
        $failedCount++;
    }
    
    if (($idx + 1) % 10 === 0) {
        echo "Processed " . ($idx + 1) . " users...\n";
    }
}

echo "Completed. Failed accounts: $failedCount / " . $users->count() . "\n";

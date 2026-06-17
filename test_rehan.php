<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Models\UserProfile;
use Laravel\Sanctum\Sanctum;

// Find UserProfile by name
$profile = UserProfile::where('name', 'like', '%Rehman%')->first();

if (!$profile) {
    echo "UserProfile for Rehan Faisal not found.\n";
    // List some profiles to check
    $someProfiles = UserProfile::limit(5)->get(['user_id', 'name']);
    echo "Sample profiles:\n";
    foreach ($someProfiles as $p) {
        echo "ID: {$p->user_id}, Name: {$p->name}\n";
    }
    exit(1);
}

$user = User::where('user_id', $profile->user_id)->first();
if (!$user) {
    echo "User record for ID {$profile->user_id} not found.\n";
    exit(1);
}

echo "Found user: {$user->username} (ID: {$user->user_id}, Name: {$profile->name}, Role: {$user->role_id})\n";

Sanctum::actingAs($user);

try {
    echo "Testing GET /api/sales/manager...\n";
    $request = Illuminate\Http\Request::create('/api/sales/manager', 'GET', [
        'interval' => '1 WEEK',
        'activity_interval' => '1 DAY',
        'activity_user' => 'all'
    ]);
    $response = app()->handle($request);
    echo "Status: " . $response->getStatusCode() . "\n";
    if ($response->getStatusCode() !== 200) {
        echo "Response Content: " . substr($response->getContent(), 0, 1000) . "\n";
    } else {
        $data = json_decode($response->getContent(), true);
        echo "Success! Team members count: " . count($data['team_users'] ?? []) . "\n";
        echo "Meetings count: " . count($data['meetings'] ?? []) . "\n";
        echo "Performance rows count: " . count($data['performance_table'] ?? []) . "\n";
    }
} catch (\Exception $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

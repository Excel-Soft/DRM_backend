<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$request = new \Illuminate\Http\Request();
$request->setUserResolver(function() { return App\Models\User::find(3018); });

$controller = new App\Http\Controllers\SalaryCreateController();
$response = $controller->getPendingSalaries($request);
echo $response->getContent();

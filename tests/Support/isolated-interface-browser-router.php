<?php

declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

// Test harness only: initialize storage before Application::configure() on Windows.
$runtime = realpath((string) getenv('LARAVEL_STORAGE_PATH'));
$database = realpath((string) getenv('DB_DATABASE'));
$temporaryRoot = realpath(sys_get_temp_dir());
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'local' || getenv('DB_CONNECTION') !== 'sqlite'
    || ! $runtime || ! $database || ! $temporaryRoot
    || dirname($runtime) !== dirname($database)
    || ! str_starts_with(dirname($runtime), $temporaryRoot.DIRECTORY_SEPARATOR)
    || ! str_starts_with(basename(dirname($runtime)), 'hoa-alert-browser-interface-')) {
    http_response_code(404);
    exit;
}
$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $runtime;
$_ENV['VIEW_COMPILED_PATH'] = $_SERVER['VIEW_COMPILED_PATH'] = $runtime.'/framework/views';

// cli-server may reset the startup timeout between Windows requests. This is
// confined to the guarded disposable payment harness, never public/index.php.
if (getenv('HOA_PAYMENT_BROWSER') === 'true' || getenv('HOA_RBI_BROWSER') === 'true') {
    set_time_limit(180);
}

if (getenv('HOA_BILLING_SMS_BROWSER') === 'true') {
    $requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if ($requestPath !== '/' && is_file(getcwd().$requestPath)) {
        return false;
    }
    require __DIR__.'/../../vendor/autoload.php';
    $app = require __DIR__.'/../../bootstrap/app.php';
    $request = Request::capture();
    $app->instance('request', $request);
    $app->make(Kernel::class)->bootstrap();
    config(['textbee.enabled' => true, 'textbee.api_key' => 'synthetic', 'textbee.device_id' => 'synthetic-device']);
    Queue::fake();
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['*/devices/synthetic-device' => Http::response([
        'data' => ['enabled' => true, 'heartbeatIntervalMinutes' => 30, 'lastHeartbeat' => now()->toIso8601String(), 'receiveSMSEnabled' => false, 'smsSendDelaySeconds' => 5],
    ])]);
    $app->handleRequest($request);

    return;
}

return require __DIR__.'/../../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';

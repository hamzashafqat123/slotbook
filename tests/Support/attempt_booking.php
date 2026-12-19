<?php

/**
 * Child process for ConcurrentBookingTest.
 *
 * Boots the real application against a shared SQLite file (configured via
 * environment variables by the parent), waits for a common start instant so
 * all children fire at once, sends POST /api/v1/bookings through the full
 * HTTP kernel and prints the resulting status code.
 *
 * Usage: php attempt_booking.php <json-payload> <start-at-unix-microtime>
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

[$payload, $goAt] = [json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR), (float) $argv[2]];

// Barrier: everything is booted; now wait so the requests really overlap.
while (microtime(true) < $goAt) {
    usleep(500);
}

$request = Request::create('/api/v1/bookings', 'POST', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'REMOTE_ADDR' => '10.0.0.'.random_int(1, 250),
], content: json_encode($payload));

$response = $kernel->handle($request);
fwrite(STDOUT, (string) $response->getStatusCode());
if ($response->getStatusCode() >= 500) {
    fwrite(STDERR, (string) $response->getContent());
}
$kernel->terminate($request, $response);

<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real concurrency, not a simulation: several OS processes boot the app and
 * POST the same slot at the same instant against one shared SQLite file.
 * Exactly one must win (201); every other request must get 409.
 */
class ConcurrentBookingTest extends TestCase
{
    private const WORKERS = 6;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePath = storage_path('framework/testing/race-'.bin2hex(random_bytes(4)).'.sqlite');
        @mkdir(dirname($this->databasePath), 0777, true);
        touch($this->databasePath);

        config(['database.connections.sqlite.database' => $this->databasePath]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
        foreach (glob($this->databasePath.'*') ?: [] as $file) {
            @unlink($file);
        }
    }

    #[Test]
    public function simultaneous_requests_for_one_slot_produce_exactly_one_booking(): void
    {
        [$service, $start] = $this->openSalonWithSlot();

        $statuses = $this->race(self::WORKERS, fn (int $i) => [
            'service_id' => $service->id,
            'start_at' => $start,
            'customer_name' => "Customer {$i}",
            'customer_email' => "customer{$i}@example.com",
        ]);

        $this->assertSame(1, count(array_keys($statuses, 201, true)), 'Exactly one request should win: '.json_encode($statuses));
        $this->assertSame(self::WORKERS - 1, count(array_keys($statuses, 409, true)), 'All others should be 409: '.json_encode($statuses));
        $this->assertSame(1, Booking::query()->count());
    }

    #[Test]
    public function simultaneous_requests_with_two_staff_produce_exactly_two_bookings(): void
    {
        [$service, $start] = $this->openSalonWithSlot(staff: ['Amara', 'Jonas']);

        $statuses = $this->race(self::WORKERS, fn (int $i) => [
            'service_id' => $service->id,
            'start_at' => $start,
            'customer_name' => "Customer {$i}",
            'customer_email' => "customer{$i}@example.com",
        ]);

        $this->assertSame(2, count(array_keys($statuses, 201, true)), json_encode($statuses));
        $this->assertSame(self::WORKERS - 2, count(array_keys($statuses, 409, true)), json_encode($statuses));
        $this->assertEqualsCanonicalizing(
            $service->staffMembers()->pluck('staff_members.id')->all(),
            Booking::query()->pluck('staff_member_id')->all(),
        );
    }

    /**
     * Uses the real clock (children cannot share a faked one), so the slot is
     * tomorrow at 10:00 in a business open every day.
     *
     * @return array{0: Service, 1: string}
     */
    private function openSalonWithSlot(array $staff = []): array
    {
        $business = Business::factory()->openDaily('09:00', '17:00')->create(['timezone' => 'UTC', 'slot_length_minutes' => 60]);
        $service = Service::factory()->for($business)->create(['duration_minutes' => 60]);
        foreach ($staff as $name) {
            $service->staffMembers()->attach($business->staffMembers()->create(['name' => $name]));
        }

        return [$service, CarbonImmutable::now('UTC')->addDay()->setTime(10, 0)->toIso8601ZuluString()];
    }

    /**
     * @param  callable(int): array  $payloadFor
     * @return list<int> HTTP status per worker
     */
    private function race(int $workers, callable $payloadFor): array
    {
        $script = base_path('tests/Support/attempt_booking.php');
        // Leave enough time for every child to boot before the barrier opens.
        $goAt = sprintf('%.6F', microtime(true) + 4.0);
        $env = [
            'APP_ENV' => 'testing',
            'APP_KEY' => config('app.key') ?: 'base64:'.base64_encode(random_bytes(32)),
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->databasePath,
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
            'LOG_CHANNEL' => 'null',
            'APP_DEBUG' => 'true',
        ];

        $results = Process::pool(function (Pool $pool) use ($workers, $payloadFor, $script, $goAt, $env): void {
            for ($i = 0; $i < $workers; $i++) {
                $pool->as("w{$i}")
                    ->path(base_path())
                    ->env($env)
                    ->timeout(60)
                    ->command([PHP_BINARY, $script, json_encode($payloadFor($i)), $goAt]);
            }
        })->start()->wait();

        $statuses = [];
        foreach ($results as $name => $result) {
            $this->assertTrue($result->successful(), "{$name} crashed: ".$result->errorOutput());
            $statuses[] = (int) trim($result->output());
            $this->assertLessThan(500, end($statuses), "{$name} failed: ".$result->errorOutput());
        }

        return $statuses;
    }
}

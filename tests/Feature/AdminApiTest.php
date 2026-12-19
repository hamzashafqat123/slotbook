<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Notification::fake();
        [$this->business, $this->service] = $this->salon();
        $this->admin = User::factory()->adminOf($this->business)->create(['email' => 'owner@example.com']);
    }

    #[Test]
    public function an_admin_exchanges_credentials_for_a_token_that_works(): void
    {
        $token = $this->postJson('/api/v1/auth/tokens', ['email' => 'owner@example.com', 'password' => 'password'])
            ->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/admin/business')
            ->assertOk()
            ->assertJsonPath('data.id', $this->business->id);
    }

    #[Test]
    public function wrong_credentials_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/tokens', ['email' => 'owner@example.com', 'password' => 'wrong'])
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('detail', 'Invalid credentials.');
    }

    #[Test]
    public function login_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/tokens', ['email' => 'owner@example.com', 'password' => 'wrong'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/tokens', ['email' => 'owner@example.com', 'password' => 'password'])->assertStatus(429);
    }

    #[Test]
    public function admin_endpoints_require_a_token(): void
    {
        foreach (['/api/v1/admin/business', '/api/v1/admin/services', '/api/v1/admin/bookings'] as $uri) {
            $this->getJson($uri)
                ->assertUnauthorized()
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 401);
        }
    }

    #[Test]
    public function a_revoked_token_stops_working(): void
    {
        $token = $this->postJson('/api/v1/auth/tokens', ['email' => 'owner@example.com', 'password' => 'password'])->json('token');

        $this->withToken($token)->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/admin/business')->assertUnauthorized();
    }

    #[Test]
    public function an_admin_manages_services(): void
    {
        Sanctum::actingAs($this->admin);
        $staff = $this->business->staffMembers()->create(['name' => 'Priya']);

        $id = $this->postJson('/api/v1/admin/services', [
            'name' => 'Balayage', 'duration_minutes' => 120, 'price_cents' => 12000, 'staff_member_ids' => [$staff->id],
        ])->assertCreated()->assertJsonPath('data.staff_member_ids', [$staff->id])->json('data.id');

        $this->patchJson("/api/v1/admin/services/{$id}", ['price_cents' => 11000])
            ->assertOk()
            ->assertJsonPath('data.price_cents', 11000);

        $this->deleteJson("/api/v1/admin/services/{$id}")->assertOk()->assertJsonPath('data.active', false);

        $this->postJson('/api/v1/admin/services', ['name' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duration_minutes', 'price_cents']);
    }

    #[Test]
    public function an_admin_cannot_touch_another_business(): void
    {
        Sanctum::actingAs($this->admin);
        $foreign = Service::factory()->create();
        $foreignBooking = Booking::factory()->for($foreign)->create();

        $this->patchJson("/api/v1/admin/services/{$foreign->id}", ['price_cents' => 1])->assertNotFound();
        $this->patchJson("/api/v1/admin/bookings/{$foreignBooking->id}", ['status' => 'cancelled'])->assertNotFound();
        $this->assertSame(4500, $foreign->fresh()->price_cents);
    }

    #[Test]
    public function an_admin_replaces_opening_hours_and_availability_follows(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/v1/admin/business/opening-hours', ['hours' => [['weekday' => 1, 'opens_at' => '12:00', 'closes_at' => '14:00']]])
            ->assertOk()
            ->assertJsonCount(1, 'data.opening_hours');

        $this->getJson("/api/v1/businesses/{$this->business->slug}/availability?service_id={$this->service->id}&from=2026-03-02&to=2026-03-03")
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('data.0.local_time', '12:00');

        $this->putJson('/api/v1/admin/business/opening-hours', ['hours' => [['weekday' => 1, 'opens_at' => '14:00', 'closes_at' => '12:00']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['hours.0.closes_at']);
    }

    #[Test]
    public function an_admin_updates_settings(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson('/api/v1/admin/business', ['buffer_minutes' => 15, 'timezone' => 'America/New_York'])
            ->assertOk()
            ->assertJsonPath('data.buffer_minutes', 15)
            ->assertJsonPath('data.timezone', 'America/New_York');

        $this->patchJson('/api/v1/admin/business', ['timezone' => 'Nowhere/Land'])->assertStatus(422);
    }

    #[Test]
    public function an_admin_lists_bookings_for_a_local_day_and_confirms_pending_ones(): void
    {
        Sanctum::actingAs($this->admin);
        $this->business->update(['auto_confirm' => false]);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($this->service, '2026-03-02T15:00:00Z'))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($this->service, '2026-03-02T10:00:00Z'))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($this->service, '2026-03-03T10:00:00Z'))->assertCreated();

        $response = $this->getJson('/api/v1/admin/bookings')
            ->assertOk()
            ->assertJsonPath('meta.date', '2026-03-02')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.start_at', '2026-03-02T10:00:00Z');

        $id = $response->json('data.0.id');
        $this->patchJson("/api/v1/admin/bookings/{$id}", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');
        Notification::assertSentTimes(BookingConfirmation::class, 4);

        $this->getJson('/api/v1/admin/bookings?date=2026-03-02&status=pending')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/bookings?date=2026-03-03')->assertJsonCount(1, 'data');
    }
}

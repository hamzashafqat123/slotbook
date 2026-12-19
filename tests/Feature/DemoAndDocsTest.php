<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoAndDocsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_demo_page_renders(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('SlotBook')
            ->assertSee('glow-studio');
    }

    #[Test]
    public function the_seeded_demo_business_is_bookable(): void
    {
        $this->seed(DatabaseSeeder::class);

        $business = $this->getJson('/api/v1/businesses/glow-studio')
            ->assertOk()
            ->assertJsonPath('data.name', 'Glow Studio')
            ->assertJsonCount(4, 'data.services')
            ->assertJsonCount(3, 'data.staff');

        $serviceId = $business->json('data.services.0.id');
        $from = now('Europe/London')->format('Y-m-d');
        $to = now('Europe/London')->addDays(6)->format('Y-m-d');

        $this->getJson("/api/v1/businesses/glow-studio/availability?service_id={$serviceId}&from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('meta.timezone', 'Europe/London');
        $this->assertDatabaseCount('bookings', 10);
    }

    #[Test]
    public function the_openapi_document_and_ui_are_served(): void
    {
        $this->get('/docs/api')->assertOk();

        $spec = $this->getJson('/docs/api.json')->assertOk();
        $this->assertSame('SlotBook API', $spec->json('info.title'));
        $this->assertArrayHasKey('/v1/bookings', $spec->json('paths'));
        $this->assertArrayHasKey('/v1/businesses/{business}/availability', $spec->json('paths'));
    }
}

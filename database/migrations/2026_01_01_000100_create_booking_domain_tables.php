<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('timezone', 64);
            $table->char('currency', 3)->default('GBP');
            $table->unsignedSmallInteger('slot_length_minutes')->default(30);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->unsignedSmallInteger('booking_window_days')->default(30);
            $table->boolean('auto_confirm')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO 8601: 1 = Monday ... 7 = Sunday
            $table->string('opens_at', 5);  // 'H:i' local time
            $table->string('closes_at', 5); // 'H:i' local time
            $table->timestamps();
            $table->unique(['business_id', 'weekday']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedInteger('price_cents');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('service_staff_member', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->primary(['service_id', 'staff_member_id']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_member_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone', 32)->nullable();
            $table->dateTime('start_at'); // UTC
            $table->dateTime('end_at');   // UTC
            $table->string('status', 16)->default('confirmed');
            $table->string('cancellation_token', 64)->unique();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('reminder_sent_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'start_at']);
            $table->index(['status', 'reminder_sent_at', 'start_at']);
        });

        // Last line of defence against double booking: at most one active booking
        // per (business, staff lane, start). Services without staff share lane 0.
        // Partial + expression indexes are supported identically by SQLite and PostgreSQL.
        DB::statement(
            "CREATE UNIQUE INDEX bookings_active_slot_unique
             ON bookings (business_id, COALESCE(staff_member_id, 0), start_at)
             WHERE status <> 'cancelled'"
        );

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('route');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->nullable(); // null = request in flight
            $table->longText('response_body')->nullable();
            $table->timestamps();
            $table->unique(['key', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('service_staff_member');
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('services');
        Schema::dropIfExists('opening_hours');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
        });
        Schema::dropIfExists('businesses');
    }
};

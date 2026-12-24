<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Used in the public registration link, for example /events/tech-summit-2027
            $table->string('slug')->unique();
            $table->string('short_description', 255)->nullable();
            $table->text('description')->nullable();

            $table->dateTime('start_at');
            $table->dateTime('end_at');

            // Venue and location
            $table->string('venue_name')->nullable();
            $table->string('venue_address')->nullable();
            $table->string('map_url', 500)->nullable();

            // Files stored on the public disk
            $table->string('banner_path')->nullable();
            $table->string('brochure_path')->nullable();

            // Publishing and registration window
            $table->boolean('is_published')->default(false);
            $table->boolean('registration_open')->default(true);
            $table->dateTime('registration_deadline')->nullable();

            // Payment details shown on the registration form
            $table->boolean('is_paid')->default(false);
            $table->decimal('fee_amount', 10, 2)->nullable();
            $table->string('payment_upi_id', 100)->nullable();
            $table->text('payment_instructions')->nullable();

            // When true, attendees can download their certificate
            $table->boolean('certificate_released')->default(false);

            $table->timestamps();
        });

        // Which admin can manage which event
        Schema::create('event_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_user');
        Schema::dropIfExists('events');
    }
};
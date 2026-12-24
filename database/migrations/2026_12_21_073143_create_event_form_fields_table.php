<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_form_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();

            // Key used in the form and in the answers JSON, for example "t_shirt_size"
            $table->string('field_key', 50);
            $table->string('label', 150);

            // text, textarea, number, email, mobile, date, select, radio, checkbox, file
            $table->string('type', 20);

            $table->string('placeholder')->nullable();
            $table->string('help_text')->nullable();

            // Choices for select, radio and checkbox fields
            $table->json('options')->nullable();

            // Extra rules, for example min, max, accept (image or document), max_kb
            $table->json('settings')->nullable();

            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);

            // Built-in fields (name, mobile, email, city, photo) cannot be deleted
            $table->boolean('is_system')->default(false);

            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['event_id', 'field_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_form_fields');
    }
};
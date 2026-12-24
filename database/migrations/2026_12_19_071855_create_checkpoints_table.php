<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            // Controls the display order, smaller numbers come first
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Which staff member is allowed to scan at which checkpoint
        Schema::create('checkpoint_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkpoint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // A staff member can be assigned to the same checkpoint only once
            $table->unique(['checkpoint_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkpoint_user');
        Schema::dropIfExists('checkpoints');
    }
};
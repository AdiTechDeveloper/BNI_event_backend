<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Member list of an event (for TRIDENT: BNI Poseidon members).
 * A member who enters their mobile number on the form gets their details filled in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('mobile', 10);
            $table->string('company', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('email', 150)->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'mobile']);
        });

        // { enabled, question, hide_fields: [keys], answers: { key: value } }
        Schema::table('events', function (Blueprint $table) {
            $table->json('member_check')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('member_check');
        });

        Schema::dropIfExists('event_members');
    }
};
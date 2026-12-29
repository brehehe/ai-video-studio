<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('eleven_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->text('api_key');
            $table->string('workspace', 64);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('priority')->default(10);
            $table->unsignedInteger('reserve')->default(500);
            $table->string('tier')->nullable();
            $table->unsignedBigInteger('remaining')->nullable();
            $table->unsignedBigInteger('credits')->nullable();
            $table->timestamp('reset_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('problem')->nullable();
            $table->json('voices')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'workspace']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eleven_accounts');
    }
};

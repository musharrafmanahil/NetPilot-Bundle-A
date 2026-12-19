<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_a')->constrained('devices')->restrictOnDelete();
            $table->foreignId('device_b')->constrained('devices')->restrictOnDelete();
            $table->unique(['device_a', 'device_b']);
            $table->index('device_b');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_connections');
    }
};

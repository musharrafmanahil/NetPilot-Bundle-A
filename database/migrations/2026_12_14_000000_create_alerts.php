<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained();
            $t->string('source', 12);
            $t->string('address', 15);
            $t->boolean('open')->nullable();
            $t->unique(['device_id', 'source', 'address', 'open']);
            $t->string('severity', 16);
            $t->string('state', 16)->index();
            $t->foreignId('acknowledged_by')->nullable()->constrained('users');
            $t->timestamp('acknowledged_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('alert_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alert_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('event', 24);
            $t->string('severity', 16);
            $t->timestamp('created_at');
            $t->timestamp('read_at')->nullable();
            $t->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_notifications');
        Schema::dropIfExists('alerts');
    }
};

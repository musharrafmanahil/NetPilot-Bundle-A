<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoring_configs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->unique()->constrained();
            $t->string('source', 12);
            $t->string('address', 15)->default('');
            $t->unsignedSmallInteger('interval_minutes');
            $t->timestamps();
        });
        foreach (['monitoring_checks', 'device_status_histories'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->foreignId('device_id')->constrained();
                $t->string('source', 12);
                $t->string('address', 15)->default('');
                $t->string('status', 12);
                $t->timestamp('checked_at')->index();
                $t->index(['device_id', 'source', 'checked_at']);
                if ($table === 'monitoring_checks') {
                    $t->unsignedInteger('latency_ms')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('device_status_histories');
        Schema::dropIfExists('monitoring_checks');
        Schema::dropIfExists('monitoring_configs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('workspace_name', 60)->default('Network operations');
            $table->string('notice', 240)->nullable();
            $table->unsignedTinyInteger('report_days')->default(7);
            $table->unsignedTinyInteger('activity_page_size')->default(25);
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('updated_at')->nullable();
        });
        DB::table('system_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        throw new LogicException('Keep system settings during application rollback.');
    }
};

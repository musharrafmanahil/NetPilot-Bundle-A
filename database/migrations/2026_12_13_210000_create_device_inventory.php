<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
        });
        foreach (['Router', 'Switch', 'Server', 'Desktop', 'Laptop', 'Printer', 'Access point', 'Mobile device', 'Firewall', 'Storage device', 'IP camera', 'Other'] as $name) {
            DB::table('device_types')->insert(['name' => $name]);
        }
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('device_type_id')->constrained()->restrictOnDelete();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('mac_address', 17)->nullable()->unique();
            $table->string('hostname', 253)->nullable()->index();
            foreach (['manufacturer', 'model', 'serial_number', 'location'] as $field) {
                $table->string($field, 120)->nullable();
            }
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['deleted_at', 'name']);
            $table->index('location');
            $table->index(['device_type_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('device_types');
    }
};

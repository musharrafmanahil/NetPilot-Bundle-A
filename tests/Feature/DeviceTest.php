<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceType;
use App\Models\User;
use App\Role;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', $this->app['db']->connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->payload = ['name' => 'Lab router', 'device_type_id' => DeviceType::where('name', 'Router')->firstOrFail()->id];
    }

    private function loginAs(Role $role, bool $active = true): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $active]));
    }

    public function test_managers_can_register_edit_and_archive(): void
    {
        foreach ([Role::Administrator, Role::NetworkAdministrator] as $roleIndex => $role) {
            $this->loginAs($role);
            $this->getJson('/api/devices/count')->assertJsonPath('total', 0);
            $id = $this->postJson('/api/devices', $this->payload + ['monitoring_status' => 'online', 'ip_address' => '2001:0db8::1', 'mac_address' => 'aa-bb-cc-dd-ee-0'.$roleIndex])
                ->assertCreated()->assertJsonPath('data.monitoring_status', 'unknown')->assertJsonPath('data.ip_address', '2001:db8::1')->assertJsonPath('data.mac_address', 'AA:BB:CC:DD:EE:0'.$roleIndex)->json('data.id');
            $url = "/api/devices/$id";
            $this->getJson('/api/devices')->assertJsonCount(12, 'types')->assertJsonPath('can_manage', true);
            $this->getJson('/api/devices/count')->assertJsonPath('total', 1);
            $this->patchJson($url, ['name' => 'New router'])->assertOk();
            $this->getJson($url)->assertJsonPath('data.name', 'New router');
            $this->deleteJson($url)->assertNoContent();
            $this->assertSoftDeleted('devices', ['id' => $id]);
            $this->getJson($url)->assertNotFound();
            $this->getJson('/api/devices/count')->assertJsonPath('total', 0);
            $this->getJson('/api/devices')->assertJsonCount(0, 'data');
        }
    }

    public function test_support_reads_only(): void
    {
        $this->loginAs(Role::Support);
        $device = Device::create($this->payload);
        $url = '/api/devices/'.$device->id;
        $this->getJson('/api/devices')->assertOk()->assertJsonPath('can_manage', false);
        $this->getJson('/api/devices/count')->assertOk();
        $this->getJson($url)->assertOk();
        $this->postJson('/api/devices', $this->payload)->assertForbidden();
        $this->putJson($url, $this->payload)->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
    }

    public function test_guest_and_inactive_users_denied(): void
    {
        $url = '/api/devices/'.Device::create($this->payload)->id;
        foreach ([['GET', '/api/devices'], ['GET', '/api/devices/count'], ['POST', '/api/devices'], ['GET', $url], ['PATCH', $url], ['DELETE', $url]] as [$method,$path]) {
            $this->json($method, $path)->assertUnauthorized();
            $this->loginAs(Role::Administrator, false);
            $this->json($method, $path)->assertUnauthorized();
        }
    }

    public function test_validation_and_address_reuse(): void
    {
        $this->loginAs(Role::Administrator);
        $bad = ['name' => '   ', 'device_type_id' => 999, 'ip_address' => '300.0.0.1', 'mac_address' => '00:11-22:33:44:55', 'hostname' => 'bad-.test', 'model' => [], 'manufacturer' => 23, 'location' => str_repeat('a', 121), 'serial_number' => false, 'description' => str_repeat('a', 2001)];
        $this->postJson('/api/devices', $bad)->assertUnprocessable()->assertJsonValidationErrors(array_keys($bad));
        $this->postJson('/api/devices', $this->payload + ['ip_address' => [], 'hostname' => []])
            ->assertJsonValidationErrors(['ip_address', 'hostname']);
        $data = $this->payload + ['ip_address' => '192.0.2.3'];
        $mac = $data + ['mac_address' => '0011.2233.4455'];
        $id = $this->postJson('/api/devices', $mac)->assertCreated()->json('data.id');
        $this->putJson("/api/devices/$id", $mac)->assertOk();
        $this->postJson('/api/devices', $data + ['mac_address' => '00:11:22:33:44:55'])->assertJsonValidationErrors('mac_address');
        $this->postJson('/api/devices', $data)->assertCreated();
        $this->postJson('/api/devices', $this->payload)->assertCreated();
        $this->getJson('/api/devices?sort=password&per_page=200&page=-1')->assertJsonValidationErrors(['sort', 'per_page', 'page']);
    }

    public function test_filtered_search_and_stable_pagination(): void
    {
        $this->loginAs(Role::Support);
        $type = $this->payload['device_type_id'];
        foreach (['A', 'B', 'C'] as $name) {
            Device::create(['name' => $name, 'location' => 'Lab', 'hostname' => 'host-'.$name] + $this->payload);
        }
        Device::create(['name' => 'D', 'location' => 'Office', 'hostname' => 'host-d'] + $this->payload);
        Device::create(['name' => 'E', 'location' => 'Lab', 'device_type_id' => DeviceType::where('name', 'Printer')->firstOrFail()->id, 'hostname' => 'host-e']);
        Device::create(['name' => 'F', 'location' => 'Lab'] + $this->payload);
        $this->getJson("/api/devices?search=host&location=Lab&device_type_id=$type&sort=name&direction=desc&page=2&per_page=2")
            ->assertOk()->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data')->assertJsonPath('data.0.name','A');
        $this->getJson('/api/devices?search=%25')->assertJsonCount(0,'data');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceType;
use App\Models\User;
use App\Role;
use Tests\TestCase;

class TopologyTest extends TestCase
{
    private const LINKS = '/api/topology/connections';

    private array $pair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', $this->app['db']->connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        foreach (['device_a', 'device_b'] as $key) {
            $this->pair[$key] = Device::create(['name' => $key, 'device_type_id' => DeviceType::first()->id])->id;
        }
    }

    private function login(Role $role, bool $active = true): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $active]));
    }

    public function test_permissions(): void
    {
        $this->getJson('/api/topology')->assertUnauthorized();
        $this->postJson(self::LINKS, $this->pair)->assertUnauthorized();
        $this->login(Role::Support);
        $this->getJson('/api/topology')->assertJsonPath('can_manage', false);
        $this->postJson(self::LINKS, $this->pair)->assertForbidden();
        $this->deleteJson(self::LINKS.'/1')->assertForbidden();
        $this->login(Role::Administrator, false);
        $this->getJson('/api/topology')->assertUnauthorized();
    }

    public function test_manual_links_and_existing_results(): void
    {
        $this->assertFalse(config('monitoring.live'));
        $this->login(Role::NetworkAdministrator);
        $this->postJson(self::LINKS, $this->pair)->assertNoContent();
        $this->postJson(self::LINKS, array_combine(array_keys($this->pair), array_reverse($this->pair)))->assertConflict();
        $this->assertDatabaseCount('monitoring_checks', 0);
        $url = '/api/monitoring/'.$this->pair['device_a'];
        $this->putJson($url, ['source' => 'simulated', 'interval_minutes' => 1])->assertNoContent();
        $this->postJson($url.'/checks')->assertOk();
        $result = $this->getJson('/api/topology')->assertJsonPath('can_manage', true)
            ->assertJsonCount(1, 'connections')->assertJsonPath('devices.0.source', 'simulated')
            ->assertJsonPath('devices.1.monitoring_status', 'unknown');
        $this->login(Role::Administrator);
        $this->deleteJson(self::LINKS.'/'.$result->json('connections.0.id'))->assertNoContent();
        $this->assertDatabaseCount('devices', 2);
        $this->assertDatabaseCount('monitoring_checks', 1);
    }

    public function test_invalid_and_archived_endpoints(): void
    {
        $this->login(Role::Administrator);
        foreach ([0, 999, 'example.org', $this->pair['device_b']] as $bad) {
            $this->postJson(self::LINKS, ['device_a' => $bad] + $this->pair)->assertStatus(422);
        }
        $this->postJson(self::LINKS, $this->pair + ['source' => 'local'])->assertStatus(422);
        $this->postJson(self::LINKS, $this->pair)->assertNoContent();
        Device::findOrFail($this->pair['device_b'])->delete();
        $this->postJson(self::LINKS, $this->pair)->assertStatus(422);
        $this->getJson('/api/topology')->assertJsonCount(1, 'devices')->assertJsonCount(0, 'connections');
        $this->deleteJson(self::LINKS.'/1')->assertNotFound();
        $this->assertDatabaseCount('device_connections', 1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceType;
use App\Models\MonitoringCheck;
use App\Models\User;
use App\Monitoring\LocalHealth;
use App\Role;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    private Device $device;

    private string $url;

    private array $settings = ['source' => 'simulated', 'interval_minutes' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', $this->app['db']->connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        config(['monitoring.live' => false, 'monitoring.retention_days' => 30]);
        $this->device = Device::create(['name' => 'Lab', 'device_type_id' => DeviceType::first()->id, 'ip_address' => '10.1.1.1']);
        $this->url = '/api/monitoring/'.$this->device->id;
    }

    private function login(Role $role = Role::Administrator, bool $active = true): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $active]));
    }

    public function test_schedule_transitions_dashboard_and_retention(): void
    {
        $this->login(Role::NetworkAdministrator);
        $this->travelTo(now()->startOfDay()->addMinutes(3));
        $this->getJson('/api/monitoring')->assertJsonPath('counts.unknown', 1)->assertJsonPath('devices.0.availability', null);
        $this->postJson($this->url.'/checks')->assertForbidden();
        $this->putJson($this->url, $this->settings)->assertNoContent();
        $this->postJson($this->url.'/checks')->assertOk();
        $this->postJson($this->url.'/checks')->assertConflict();
        $this->getJson('/api/devices')->assertJsonPath('data.0.monitoring_status', 'online');
        $this->travel(1)->minutes();
        Cache::lock('monitor:worker', 15)->get(fn () => $this->artisan('monitoring:run')->run());
        $this->assertDatabaseCount('monitoring_checks', 1);
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->getJson('/api/monitoring')->assertJsonPath('counts.offline', 1)->assertJsonPath('devices.0.availability', 50)->assertJsonPath('simulated', true);
        $this->assertDatabaseHas('alerts', ['source' => 'simulated', 'state' => 'active']);
        $this->getJson($this->url)->assertJsonCount(2, 'changes')->assertJsonPath('checks.0.latency_ms', null);
        $this->travel(2)->minutes();
        $this->getJson('/api/monitoring')->assertJsonPath('counts.stale', 1);
        $this->travel(25)->hours();
        $this->getJson('/api/monitoring')->assertJsonPath('devices.0.availability', null);
        $this->device->delete();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_checks', 2);
        $this->postJson($this->url.'/checks')->assertNotFound();
        $this->getJson('/api/monitoring')->assertJsonPath('total', 0);
        $this->travel(31)->days();
        $this->artisan('monitoring:prune')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_checks', 0);
        $this->assertDatabaseCount('device_status_histories', 0);
    }

    public function test_access(): void
    {
        $this->getJson('/api/monitoring')->assertUnauthorized();
        $this->login(Role::Support);
        $this->getJson('/api/monitoring')->assertJsonPath('can_manage', false);
        $this->getJson($this->url)->assertOk();
        $this->putJson($this->url, $this->settings)->assertForbidden();
        $this->postJson($this->url.'/checks')->assertForbidden();
        $this->login(Role::Administrator, false);
        $this->postJson($this->url.'/checks')->assertUnauthorized();
    }

    public function test_local_controls_and_timeout_without_network(): void
    {
        $this->login();
        $local = ['source' => 'local', 'interval_minutes' => 1];
        $this->putJson($this->url, $local + ['target' => 'example'])->assertUnprocessable();
        $this->postJson($this->url.'/checks', ['command' => 'example'])->assertUnprocessable();
        $this->putJson($this->url, $local)->assertForbidden();
        config(['monitoring.live' => true, 'monitoring.allowlist' => ['2=10.1.1.1']]);
        $this->putJson($this->url, $local)->assertForbidden();
        config(['monitoring.allowlist' => ['1=10.1.1.1']]);
        $fixture = new class extends LocalHealth
        {
            public int $timeout = 0;

            protected function connect(string $ip, int $timeout)
            {
                $this->timeout = $timeout;

                return false;
            }
        };
        $this->app->instance(LocalHealth::class, $fixture);
        $this->putJson($this->url, $local)->assertNoContent();
        foreach (['1=10.1.1.10', '1=10.1.1.0/24', '2=10.1.1.1', '1=*'] as $invalid) {
            config(['monitoring.allowlist' => [$invalid]]);
            $this->postJson($this->url.'/checks')->assertForbidden();
            $this->artisan('monitoring:run')->assertSuccessful();
        }
        config(['monitoring.allowlist' => ['1=10.1.1.1'], 'monitoring.live' => false]);
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->postJson($this->url.'/checks')->assertForbidden();
        $this->assertSame(0, $fixture->timeout);
        $this->assertDatabaseCount('monitoring_checks', 0);
        config(['monitoring.live' => true]);
        $this->postJson($this->url.'/checks')->assertOk()->assertExactJson(['result' => 'recorded']);
        $this->getJson('/api/monitoring')->assertJsonPath('devices.0.source', 'local')
            ->assertJsonPath('devices.0.latency_ms', null)->assertJsonPath('simulated', false);
        $this->assertSame(2, $fixture->timeout);
        $this->assertSame('offline', MonitoringCheck::first()->status);
        $this->patchJson('/api/devices/1', ['ip_address' => '10.1.1.2'])->assertOk()->assertJsonPath('data.monitoring_status', 'unknown');
        $this->assertDatabaseCount('monitoring_configs', 0);
        config(['monitoring.allowlist' => ['1=10.1.1.2']]);
        $this->putJson($this->url, $local)->assertNoContent();
        $this->getJson('/api/monitoring')->assertJsonPath('devices.0.availability', null);
        $this->device->update(['ip_address' => '127.0.0.1']);
        config(['monitoring.allowlist' => ['1=127.0.0.1']]);
        $this->putJson($this->url, $local)->assertForbidden();
        $this->postJson($this->url.'/checks')->assertForbidden();
    }

    public function test_interval_retention_boundary_and_disabling(): void
    {
        $this->login();
        config(['monitoring.retention_days' => 2]);
        $this->travelTo(now()->startOfDay());
        foreach ([0, 61] as $invalid) {
            $this->putJson($this->url, ['interval_minutes' => $invalid] + $this->settings)->assertUnprocessable();
        }
        $this->putJson($this->url, ['interval_minutes' => 5] + $this->settings)->assertNoContent();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->travel(299)->seconds();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->postJson($this->url.'/checks')->assertConflict();
        $this->assertDatabaseCount('monitoring_checks', 1);
        $this->travel(1)->seconds();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_checks', 2);
        $this->putJson($this->url, ['source' => 'disabled'] + $this->settings)->assertNoContent();
        $this->travel(2)->days();
        $this->artisan('monitoring:run')->assertSuccessful();
        $this->postJson($this->url.'/checks')->assertForbidden();
        $this->artisan('monitoring:prune')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_checks', 1);
        $this->assertDatabaseCount('device_status_histories', 0);
        $this->getJson('/api/monitoring')->assertJsonPath('counts.unknown', 1);
        $this->travel(1)->seconds();
        $this->artisan('monitoring:prune')->assertSuccessful();
        $this->assertDatabaseCount('monitoring_checks', 0);
    }
}

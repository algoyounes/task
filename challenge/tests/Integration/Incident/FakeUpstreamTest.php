<?php

declare(strict_types=1);

namespace Tests\Integration\Incident;

use Illuminate\Support\Str;
use Tests\FakeServices\OnlyFans\ScriptStep;
use Tests\FakeServices\OnlyFans\ScriptStore;
use Tests\TestCase;

class FakeUpstreamTest extends TestCase
{
    public function test_it_serves_the_script_in_order_and_repeats_the_last_step(): void
    {
        $client = Str::random(40);
        $username = 'creator-'.Str::random(8);

        $this->app->make(ScriptStore::class)->set($client, [
            new ScriptStep(status: 429),
            new ScriptStep(status: 500),
            new ScriptStep(fixture: 'old-format'),
            new ScriptStep(fixture: 'new-format'),
        ]);

        $limited = $this->get("/api2/v2/users/{$username}", ['x-bc' => $client]);
        $limited->assertStatus(429);
        $limited->assertHeaderMissing('Retry-After');
        $this->assertSame('', $limited->getContent());

        $failed = $this->get("/api2/v2/users/{$username}", ['x-bc' => $client]);
        $failed->assertStatus(500);
        $this->assertSame('', $failed->getContent());

        $this->get("/api2/v2/users/{$username}", ['x-bc' => $client])
            ->assertOk()
            ->assertExactJson(['likes' => 120000, 'revision' => 10]);

        $this->get("/api2/v2/users/{$username}", ['x-bc' => $client])
            ->assertOk()
            ->assertExactJson(['profile' => ['likes' => 121000], 'revision' => 11]);

        $this->get("/api2/v2/users/{$username}", ['x-bc' => $client])
            ->assertOk()
            ->assertExactJson(['profile' => ['likes' => 121000], 'revision' => 12]);
    }

    public function test_each_client_gets_its_own_script(): void
    {
        $busy = Str::random(40);
        $steady = Str::random(40);
        $scripts = $this->app->make(ScriptStore::class);

        $scripts->set($busy, [new ScriptStep(status: 429)]);
        $scripts->set($steady, [new ScriptStep(fixture: 'new-format', revision: 11)]);

        $this->get('/api2/v2/users/busy', ['x-bc' => $busy])->assertStatus(429);
        $this->get('/api2/v2/users/steady', ['x-bc' => $steady])->assertOk()->assertJsonPath('revision', 11);
        $this->get('/api2/v2/users/busy', ['x-bc' => $busy])->assertStatus(429);
        $this->get('/api2/v2/users/steady', ['x-bc' => $steady])->assertOk()->assertJsonPath('revision', 11);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_readiness_reports_database_failure(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJsonPath('db', 'ok');

        DB::partialMock()->shouldReceive('connection')->once()->andThrow(new PDOException);

        $this->getJson('/api/health')->assertStatus(503)
            ->assertJsonPath('status', 'degraded')->assertJsonPath('db', 'error');
    }
}

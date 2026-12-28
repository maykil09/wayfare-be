<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class InfrastructureConnectivityTest extends TestCase
{
    public function test_postgresql_postgis_and_redis_are_reachable_when_configured(): void
    {
        $host = (string) config('database.connections.pgsql.host');

        if (gethostbyname($host) === $host && filter_var($host, FILTER_VALIDATE_IP) === false) {
            $this->markTestSkipped('PostgreSQL integration checks run inside the Docker network.');
        }

        // Read-only checks, so connecting to the development database is safe here.
        config(['database.connections.pgsql.database' => 'wayfare']);
        $connection = DB::connection('pgsql');

        $this->assertSame(1, $connection->selectOne('select 1 as ok')->ok);
        $this->assertNotEmpty($connection->selectOne('select PostGIS_Version() as version')->version);
        $this->assertNotEmpty(Redis::connection()->ping());
    }
}

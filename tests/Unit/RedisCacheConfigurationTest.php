<?php

namespace Tests\Unit;

use Tests\TestCase;

class RedisCacheConfigurationTest extends TestCase
{
    public function test_automated_tests_use_array_cache_without_external_redis(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('simrs.cache_store'));
    }

    public function test_redis_store_uses_dedicated_cache_and_lock_connections(): void
    {
        $this->assertSame('redis', config('cache.stores.redis.driver'));
        $this->assertSame('cache', config('cache.stores.redis.connection'));
        $this->assertSame('default', config('cache.stores.redis.lock_connection'));
        $this->assertSame('1', (string) config('database.redis.cache.database'));
        $this->assertSame('0', (string) config('database.redis.default.database'));
        $this->assertSame('2', (string) config('database.redis.session.database'));
        $this->assertSame('3', (string) config('database.redis.queue.database'));
        $this->assertSame('cache', config('cache.stores.redis.connection'));
        $this->assertSame('default', config('cache.stores.redis.lock_connection'));
        $this->assertSame('queue', config('queue.connections.redis.connection'));
    }
}

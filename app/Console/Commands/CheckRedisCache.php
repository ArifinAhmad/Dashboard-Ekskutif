<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CheckRedisCache extends Command
{
    protected $signature = 'cache:check-redis';

    protected $description = 'Memeriksa operasi nilai dan distributed lock pada cache Redis aplikasi';

    public function handle(): int
    {
        if (config('cache.stores.redis.driver') !== 'redis') {
            $this->components->error('Store Redis tidak terkonfigurasi.');

            return self::FAILURE;
        }

        $key = 'health:'.Str::uuid();
        $cache = null;
        $lock = null;

        try {
            $cache = Cache::store('redis');
            $lock = $cache->lock($key.':lock', 10);
            $cache->put($key, 'ok', 10);
            if ($cache->get($key) !== 'ok') {
                throw new \RuntimeException('Operasi set/get Redis tidak konsisten.');
            }
            if (! $lock->get()) {
                throw new \RuntimeException('Distributed lock Redis tidak dapat diperoleh.');
            }
            $cache->forget($key);
            if ($cache->has($key)) {
                throw new \RuntimeException('Operasi forget Redis gagal.');
            }
        } catch (\Throwable $exception) {
            $this->components->error('Redis tidak sehat: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            try {
                $lock?->release();
                $cache?->forget($key);
            } catch (\Throwable) {
            }
        }

        $this->components->info('Redis sehat: set/get/forget dan distributed lock berhasil.');

        return self::SUCCESS;
    }
}

<?php

namespace Coroq\Cache\Test;

use Coroq\Cache\WithCache;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

class WithCacheTest extends TestCase {
    public function testCachesMethodResult(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(): string {
                $this->callCount++;
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): string {
                return $this->withCache();
            }
        };

        $this->assertSame('result', $cached->getValue());
        $this->assertSame('result', $cached->getValue());
        $this->assertSame(1, $origin->callCount);
    }

    public function testCachesNullResult(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(): ?string {
                $this->callCount++;
                return null;
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): ?string {
                return $this->withCache();
            }
        };

        $this->assertNull($cached->getValue());
        $this->assertNull($cached->getValue());
        $this->assertSame(1, $origin->callCount);
    }

    public function testWithoutCacheBypassesCache(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(): string {
                $this->callCount++;
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): string {
                return $this->withoutCache();
            }
        };

        $this->assertSame('result', $cached->getValue());
        $this->assertSame('result', $cached->getValue());
        $this->assertSame(2, $origin->callCount);
    }

    public function testDifferentArgumentsAreCachedSeparately(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(int $id): string {
                $this->callCount++;
                return "result-$id";
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(int $id): string {
                return $this->withCache();
            }
        };

        $this->assertSame('result-1', $cached->getValue(1));
        $this->assertSame('result-2', $cached->getValue(2));
        $this->assertSame('result-1', $cached->getValue(1));
        $this->assertSame(2, $origin->callCount);
    }

    public function testClearCacheClearsPool(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(): string {
                $this->callCount++;
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): string {
                return $this->withCache();
            }
            public function reset(): void {
                $this->clearCache();
            }
        };

        $cached->getValue();
        $this->assertSame(1, $origin->callCount);

        $cached->reset();

        $cached->getValue();
        $this->assertSame(2, $origin->callCount);
    }

    public function testDeleteCacheItemDeletesSingleEntry(): void {
        $origin = new class {
            public int $callCount = 0;
            public function getValue(int $id): string {
                $this->callCount++;
                return "result-$id";
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(int $id): string {
                return $this->withCache();
            }
            public function invalidateValue(int $id): void {
                $this->deleteCacheItem('getValue', $id);
            }
        };

        // Populate cache for two entries
        $cached->getValue(1);
        $cached->getValue(2);
        $this->assertSame(2, $origin->callCount);

        // Delete only id=1
        $cached->invalidateValue(1);

        // id=1 should call origin again, id=2 should still be cached
        $cached->getValue(1);
        $this->assertSame(3, $origin->callCount);

        $cached->getValue(2);
        $this->assertSame(3, $origin->callCount);  // still cached
    }

    public function testDeleteCacheItemWithMultipleArguments(): void {
        $origin = new class {
            public int $callCount = 0;
            public function find(string $name, int $age): string {
                $this->callCount++;
                return "$name-$age";
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function find(string $name, int $age): string {
                return $this->withCache();
            }
            public function invalidateFind(string $name, int $age): void {
                $this->deleteCacheItem('find', $name, $age);
            }
        };

        $cached->find('Alice', 30);
        $cached->find('Bob', 25);
        $this->assertSame(2, $origin->callCount);

        $cached->invalidateFind('Alice', 30);

        $cached->find('Alice', 30);
        $this->assertSame(3, $origin->callCount);

        $cached->find('Bob', 25);
        $this->assertSame(3, $origin->callCount);  // still cached
    }

    public function testCustomCacheKey(): void {
        $origin = new class {
            public function getValue(): string {
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): string {
                return $this->withCache();
            }
            protected function makeCacheKey(string $method_name, array $arguments): string {
                return "custom-key-$method_name";
            }
        };

        $cached->getValue();
        $this->assertTrue($cache->hasItem('custom-key-getValue'));
    }

    public function testGetCacheOriginReturnsOrigin(): void {
        $origin = new class {
            public function getValue(): string {
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getOrigin(): object {
                return $this->getCacheOrigin();
            }
        };

        $this->assertSame($origin, $cached->getOrigin());
    }

    public function testGetCachePoolReturnsCache(): void {
        $origin = new class {
            public function getValue(): string {
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getPool(): CacheItemPoolInterface {
                return $this->getCachePool();
            }
        };

        $this->assertSame($cache, $cached->getPool());
    }

    public function testCustomTtl(): void {
        $origin = new class {
            public function getValue(): string {
                return 'result';
            }
        };

        $cache = new InMemoryCachePool();
        $cached = new class($origin, $cache) {
            use WithCache;
            public function __construct(object $origin, CacheItemPoolInterface $cache) {
                $this->setCacheOrigin($origin);
                $this->setCachePool($cache);
            }
            public function getValue(): string {
                return $this->withCache();
            }
            protected function getCacheTtl(string $method_name, array $arguments, mixed $result): ?int {
                return 3600;
            }
            public function getTestCacheKey(string $method, array $args): string {
                return $this->makeCacheKey($method, $args);
            }
        };

        $cached->getValue();
        $item = $cache->getItem($cached->getTestCacheKey('getValue', []));
        $this->assertSame(3600, $item->getTtl());
    }
}

class InMemoryCachePool implements CacheItemPoolInterface {
    private array $items = [];
    private array $deferred = [];

    public function getItem(string $key): CacheItemInterface {
        if (isset($this->items[$key])) {
            return $this->items[$key];
        }
        return new InMemoryCacheItem($key);
    }

    public function getItems(array $keys = []): iterable {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->getItem($key);
        }
        return $result;
    }

    public function hasItem(string $key): bool {
        return isset($this->items[$key]) && $this->items[$key]->isHit();
    }

    public function clear(): bool {
        $this->items = [];
        $this->deferred = [];
        return true;
    }

    public function deleteItem(string $key): bool {
        unset($this->items[$key]);
        return true;
    }

    public function deleteItems(array $keys): bool {
        foreach ($keys as $key) {
            unset($this->items[$key]);
        }
        return true;
    }

    public function save(CacheItemInterface $item): bool {
        $this->items[$item->getKey()] = $item;
        $item->markAsHit();
        return true;
    }

    public function saveDeferred(CacheItemInterface $item): bool {
        $this->deferred[$item->getKey()] = $item;
        return true;
    }

    public function commit(): bool {
        foreach ($this->deferred as $item) {
            $this->save($item);
        }
        $this->deferred = [];
        return true;
    }
}

class InMemoryCacheItem implements CacheItemInterface {
    private string $key;
    private mixed $value = null;
    private bool $isHit = false;
    private ?int $ttl = null;

    public function __construct(string $key) {
        $this->key = $key;
    }

    public function getKey(): string {
        return $this->key;
    }

    public function get(): mixed {
        return $this->value;
    }

    public function isHit(): bool {
        return $this->isHit;
    }

    public function set(mixed $value): static {
        $this->value = $value;
        return $this;
    }

    public function expiresAt(?\DateTimeInterface $expiration): static {
        return $this;
    }

    public function expiresAfter(\DateInterval|int|null $time): static {
        $this->ttl = $time;
        return $this;
    }

    public function markAsHit(): void {
        $this->isHit = true;
    }

    public function getTtl(): ?int {
        return $this->ttl;
    }
}

<?php

namespace Coroq\Cache;

use Psr\Cache\CacheItemPoolInterface;

trait WithCache {
  private object $cacheOrigin;
  private CacheItemPoolInterface $cachePool;

  protected function setCacheOrigin(object $cacheOrigin): void {
    $this->cacheOrigin = $cacheOrigin;
  }

  protected function getCacheOrigin(): object {
    return $this->cacheOrigin;
  }

  protected function setCachePool(CacheItemPoolInterface $cachePool): void {
    $this->cachePool = $cachePool;
  }

  protected function getCachePool(): CacheItemPoolInterface {
    return $this->cachePool;
  }

  protected function clearCache(): void {
    $this->cachePool->clear();
  }

  protected function deleteCacheItem(string $methodName, mixed ...$arguments): void {
    $cacheKey = $this->makeCacheKey($methodName, $arguments);
    $this->cachePool->deleteItem($cacheKey);
  }

  protected function makeCacheKey(string $methodName, array $arguments): string {
    return sha1(static::class . ".$methodName." . serialize($arguments));
  }

  protected function getCacheTtl(string $methodName, array $arguments, mixed $result): ?int {
    return null;
  }

  private function callWithCache(string $methodName, array $arguments): mixed {
    $cacheKey = $this->makeCacheKey($methodName, $arguments);
    $item = $this->cachePool->getItem($cacheKey);
    if ($item->isHit()) {
      return $item->get();
    }
    $result = $this->cacheOrigin->$methodName(...$arguments);
    $item->set($result);
    $ttl = $this->getCacheTtl($methodName, $arguments, $result);
    if ($ttl !== null) {
      $item->expiresAfter($ttl);
    }
    $this->cachePool->save($item);
    return $result;
  }

  protected function withCache(): mixed {
    $backtrace = debug_backtrace(0, 2);
    $methodName = $backtrace[1]["function"];
    $arguments = $backtrace[1]["args"];
    return $this->callWithCache($methodName, $arguments);
  }

  protected function withoutCache(): mixed {
    $backtrace = debug_backtrace(0, 2);
    $methodName = $backtrace[1]["function"];
    $arguments = $backtrace[1]["args"];
    return $this->cacheOrigin->$methodName(...$arguments);
  }
}

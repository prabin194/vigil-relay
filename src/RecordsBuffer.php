<?php

namespace Vigil\Relay;

use Countable;

/**
 * Bounded deduplication buffer, following the fixed-size buffer pattern used
 * by Laravel Nightwatch. It suppresses repeated identical events instead of
 * delaying delivery, which keeps the wire contract with Vigil unchanged.
 */
final class RecordsBuffer implements Countable
{
    /** @var array<string, true> */
    private array $fingerprints = [];

    public function __construct(private readonly int $length) {}

    public function write(string $fingerprint): bool
    {
        if (isset($this->fingerprints[$fingerprint])) {
            return false;
        }

        $this->fingerprints[$fingerprint] = true;

        if (count($this->fingerprints) > $this->length) {
            array_shift($this->fingerprints);
        }

        return true;
    }

    public function count(): int
    {
        return count($this->fingerprints);
    }

    public function flush(): void
    {
        $this->fingerprints = [];
    }
}

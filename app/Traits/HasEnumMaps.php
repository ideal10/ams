<?php

namespace App\Traits;

trait HasEnumMaps
{
    abstract protected static function maps(): array;

    protected function map(string $key): mixed
    {
        return static::maps()[$key][$this->value]
            ?? throw new \LogicException("Missing enum map [$key] for {$this->name}");
    }

    public static function fromMapped(string $key, string $value): static
    {
        $flipped = array_flip(static::maps()[$key]);

        return static::from(
            $flipped[$value]
                ?? throw new \ValueError("Invalid mapped value [$value] for [$key]")
        );
    }

    public static function tryFromMapped(string $key, string $value): ?static
    {
        $flipped = array_flip(static::maps()[$key]);

        return isset($flipped[$value]) ? static::from($flipped[$value]) : null;
    }
}

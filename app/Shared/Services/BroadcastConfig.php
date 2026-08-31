<?php

namespace App\Shared\Services;

class BroadcastConfig
{
    /**
     * Pusher/Soketi connection details the frontend needs to open a
     * broadcast socket. Sourced from runtime config (like DB/Redis) and
     * handed to the client via a Blade-rendered script tag, so the compiled
     * JS bundle never needs environment-specific values baked in at build
     * time.
     *
     * @return array{key: ?string, cluster: ?string, host: ?string, port: int, scheme: string}
     */
    public static function forClient(): array
    {
        return [
            'key' => config('broadcasting.connections.pusher.key'),
            'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            'host' => config('broadcasting.connections.pusher.options.host'),
            'port' => (int) config('broadcasting.connections.pusher.options.port'),
            'scheme' => config('broadcasting.connections.pusher.options.scheme'),
        ];
    }
}

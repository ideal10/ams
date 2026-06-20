<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Lifecycle trait for config/settings resources managed by an is_active flag.
 * These records are never deleted — only activated or deactivated.
 *
 * @property bool $is_active
 */
trait HasActiveState
{
    public function activate(): bool
    {
        return $this->update(['is_active' => true]);
    }

    public function deactivate(): bool
    {
        return $this->update(['is_active' => false]);
    }

    public function toggleActive(): bool
    {
        return $this->is_active ? $this->deactivate() : $this->activate();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }
}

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
    /**
     * The flag is toggled through mass assignment (activate()/deactivate()), so every model
     * using this trait must accept it. Models that use $guarded instead of $fillable already do,
     * and adding a $fillable list to them would make every other attribute guarded.
     */
    public function initializeHasActiveState(): void
    {
        if ($this->getFillable() !== []) {
            $this->mergeFillable(['is_active']);
        }

        $this->mergeCasts(['is_active' => 'boolean']);
    }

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

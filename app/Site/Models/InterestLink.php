<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class InterestLink extends Model
{
    use AuditsChanges, HasFactory, HasManualOrder;

    protected $fillable = [
        'title',
        'url',
        'file',
        'original_name',
        'order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'order' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order');
    }

    /** Uploaded file links keep the file's path on the "public" disk in `file`; external links use `url`. */
    public function isFile(): bool
    {
        return $this->file !== null;
    }

    public function deleteFile(): void
    {
        if ($this->file) {
            Storage::disk('public')->delete($this->file);
        }
    }

    public function domain(): ?string
    {
        if ($this->isFile()) {
            return null;
        }

        $stripped = preg_replace('#^https?://#', '', $this->url);

        return explode('/', $stripped, 2)[0];
    }
}

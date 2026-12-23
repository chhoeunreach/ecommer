<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SecurityIpBlock extends Model
{
    protected $table = 'security_ip_blocks';

    protected $guarded = ['id'];

    protected $casts = [
        'blocked_until' => 'datetime',
        'unblocked_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('unblocked_at')->where('blocked_until', '>', now());
    }

    public function isActive(): bool
    {
        return $this->unblocked_at === null && $this->blocked_until->isFuture();
    }
}

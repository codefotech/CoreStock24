<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class);
    }

    public function currentStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'current_store_id');
    }

    /** True when the user's role carries the permission key (admin roles carry "*"). */
    public function hasPermission(string $key): bool
    {
        $permissions = $this->role?->permissions ?? [];

        return in_array('*', $permissions, true) || in_array($key, $permissions, true);
    }

    /** True when the user may see every store (all-stores role or cross-store reports). */
    public function seesAllStores(): bool
    {
        return (bool) ($this->role?->all_stores) || $this->hasPermission('reports.cross_store');
    }

    /** IDs of the stores the user may work in (FR-SEC-01). */
    public function accessibleStoreIds(): array
    {
        if ($this->seesAllStores()) {
            return Store::query()->pluck('id')->all();
        }

        return $this->stores()->pluck('stores.id')->all();
    }

    public function canAccessStore(int|Store|null $store): bool
    {
        if ($store === null) {
            return false;
        }
        $id = $store instanceof Store ? $store->id : $store;

        return in_array($id, $this->accessibleStoreIds(), true);
    }

    /** The store the user is currently working in (falls back to the default store). */
    public function workingStore(): ?Store
    {
        if ($this->current_store_id && $this->canAccessStore($this->current_store_id)) {
            return $this->currentStore;
        }
        $ids = $this->accessibleStoreIds();
        $default = Store::query()->where('is_default', true)->first();
        if ($default && in_array($default->id, $ids, true)) {
            return $default;
        }

        return Store::query()->whereIn('id', $ids)->orderBy('name')->first();
    }
}

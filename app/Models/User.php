<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'username', 'password', 'role', 'unit', 'active'];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->username) {
                $user->username = strtolower(trim($user->username));
            }
        });
    }

    protected $hidden = ['password', 'remember_token', 'avatar_path'];

    protected $appends = ['avatar_url'];

    protected function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? url('avatar/'.$this->id).'?v='.substr(hash('sha256', $this->avatar_path), 0, 12) : null;
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean'];
    }

    public function permissions(): array
    {
        $permissions = config('mustirapi.permissions.'.$this->role, []);
        $restrictions = FeatureAccess::all();
        return array_values(array_filter($permissions, fn ($permission) =>
            !$restrictions->contains(fn ($feature) =>
                $feature->permission === $permission && !in_array($this->role, $feature->roles, true))));

    }

    public function permits(string $permission): bool
    {
        return $this->active && in_array($permission, $this->permissions(), true);
    }
}

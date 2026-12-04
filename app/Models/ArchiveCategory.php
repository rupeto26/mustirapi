<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveCategory extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'roles' => 'array'];

    public function types()
    {
        return $this->hasMany(ArchiveType::class);
    }

    public function scopeVisibleTo($q, User $user)
    {
        if ($user->role === 'Admin') {
            return $q;
        }

        return $q->whereHas('types', fn ($types) => $types->visibleTo($user))
            ->where(fn ($q) => $q->whereNull('roles')->orWhereJsonContains('roles', $user->role));
    }
}

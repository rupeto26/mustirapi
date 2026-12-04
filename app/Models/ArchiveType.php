<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveType extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'is_media' => 'boolean', 'allowed_roles' => 'array'];

    public function scopeVisibleTo($q, User $user)
    {
        return $user->role === 'Admin' ? $q : $q->whereJsonContains('allowed_roles', $user->role);
    }

    public function category()
    {
        return $this->belongsTo(ArchiveCategory::class, 'archive_category_id');
    }

    public function fields()
    {
        return $this->hasMany(ArchiveMetadataField::class)->orderBy('sort_order')->orderBy('id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Archive extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['document_date' => 'date:Y-m-d'];

    public function type()
    {
        return $this->belongsTo(ArchiveType::class, 'archive_type_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by')->select('id', 'name', 'unit', 'avatar_path');
    }

    public function metadata()
    {
        return $this->hasMany(ArchiveMetadataValue::class);
    }

    public function versions()
    {
        return $this->hasMany(ArchiveVersion::class);
    }

    public function scopeVisibleTo($q, User $user)
    {
        return $q->whereHas('type', fn ($q) => $q->visibleTo($user));
    }
}

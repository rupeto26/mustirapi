<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    public const KINDS = ['group', 'page', 'categories', 'url'];

    protected $guarded = ['id'];

    protected $casts = ['roles' => 'array', 'active' => 'boolean', 'sort_order' => 'integer'];

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}

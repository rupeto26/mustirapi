<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class)->select('id', 'name', 'avatar_path');
    }

    public static function record(string $action, ?Model $object, string $description): self
    {
        return static::create(['user_id' => auth()->id(), 'action' => $action, 'object_type' => $object ? class_basename($object) : null, 'object_id' => $object?->id, 'description' => $description, 'ip' => app()->runningInConsole() ? null : request()->ip(), 'created_at' => now()]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeatureAccess extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['roles' => 'array'];

    public const FEATURES = [
        'archive.upload' => ['label' => 'Tambah arsip', 'roles' => ['Admin', 'Pelaksana'], 'action' => 'Dapat menambah arsip'],
        'archive.search' => ['label' => 'Temu Kembali Arsip', 'roles' => ['Admin', 'Pelaksana', 'Pelihat'], 'action' => 'Dapat mencari arsip'],
    ];
}

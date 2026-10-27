<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FirmaEcRequest extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['id'];

    protected $hidden = ['identity', 'configuration_hash', 'launch_url'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime', 'launch_url' => 'encrypted'];
    }
}

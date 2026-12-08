<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TentativaLogin extends Model
{
    protected $table = 'tentativas_login';

    protected $primaryKey = 'identificador';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tentativas' => 'integer',
            'bloqueado_ate' => 'datetime',
            'ultima_tentativa' => 'datetime',
        ];
    }
}

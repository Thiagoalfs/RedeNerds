<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;

class Novidade extends Model
{
    use HasConcurrencyHash;

    protected $table = 'novidades';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'criado_em' => 'datetime',
        ];
    }
}

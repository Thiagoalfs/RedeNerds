<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChaveCategoria extends Model
{
    use HasConcurrencyHash;

    protected $table = 'categorias_pacotes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'ativo' => 'boolean',
            'criado_em' => 'datetime',
        ];
    }

    public function chaves(): HasMany
    {
        return $this->hasMany(Chave::class, 'categoria_id');
    }
}

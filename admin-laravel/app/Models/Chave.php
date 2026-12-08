<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chave extends Model
{
    use HasConcurrencyHash;

    protected $table = 'chaves';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'servidor_id' => 'integer',
            'categoria_id' => 'integer',
            'preco' => 'decimal:2',
            'destaque' => 'boolean',
            'permite_multiplo' => 'boolean',
            'ativo' => 'boolean',
            'vantagens' => 'array',
            'criado_em' => 'datetime',
        ];
    }

    public function servidorRel(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(ChaveCategoria::class, 'categoria_id');
    }
}

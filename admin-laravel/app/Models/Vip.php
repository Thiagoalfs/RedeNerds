<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vip extends Model
{
    use HasConcurrencyHash;

    protected $table = 'vips';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'servidor_id' => 'integer',
            'preco' => 'decimal:2',
            'duracao_dias' => 'integer',
            'destaque' => 'boolean',
            'ativo' => 'boolean',
            'vantagens' => 'array',
        ];
    }

    public function servidorRel(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }
}

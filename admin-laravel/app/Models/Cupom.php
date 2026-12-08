<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cupom extends Model
{
    use HasConcurrencyHash;

    protected $table = 'cupons';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'porcentagem_desconto' => 'decimal:2',
            'servidor_id' => 'integer',
            'ativo' => 'boolean',
            'usos_total' => 'integer',
            'expira_em' => 'datetime',
            'criado_em' => 'datetime',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServidorWebhook extends Model
{
    protected $table = 'servidores_webhooks';

    const CREATED_AT = null;

    const UPDATED_AT = 'atualizado_em';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'servidor_id' => 'integer',
            'atualizado_em' => 'datetime',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }
}

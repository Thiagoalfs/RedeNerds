<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WikiArtigo extends Model
{
    use HasConcurrencyHash;

    protected $table = 'wiki_artigos';

    const CREATED_AT = 'criado_em';

    const UPDATED_AT = 'atualizado_em';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'categoria_id' => 'integer',
            'publicado' => 'boolean',
            'ordem' => 'integer',
            'visualizacoes' => 'integer',
            'criado_em' => 'datetime',
            'atualizado_em' => 'datetime',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(WikiCategoria::class, 'categoria_id');
    }
}

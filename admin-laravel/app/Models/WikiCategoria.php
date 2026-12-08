<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WikiCategoria extends Model
{
    use HasConcurrencyHash;

    protected $table = 'wiki_categorias';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'servidor_id' => 'integer',
            'ordem' => 'integer',
            'criado_em' => 'datetime',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }

    public function artigos(): HasMany
    {
        return $this->hasMany(WikiArtigo::class, 'categoria_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModpackVersao extends Model
{
    protected $table = 'modpack_versoes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'modpack_id' => 'integer',
            'tamanho_bytes' => 'integer',
            'is_latest' => 'boolean',
            'ativo' => 'boolean',
            'downloads' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function modpack(): BelongsTo
    {
        return $this->belongsTo(Modpack::class, 'modpack_id');
    }
}

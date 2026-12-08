<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Equipe extends Model
{
    use HasConcurrencyHash;

    protected $table = 'equipe';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'criado_em' => 'datetime',
        ];
    }

    public function cargoInfo(): BelongsTo
    {
        return $this->belongsTo(EquipeCargo::class, 'cargo', 'nome');
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class, 'equipe_id');
    }
}

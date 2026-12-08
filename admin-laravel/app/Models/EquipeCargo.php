<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EquipeCargo extends Model
{
    use HasConcurrencyHash;

    protected $table = 'equipe_cargos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'criado_em' => 'datetime',
        ];
    }

    public function membros(): HasMany
    {
        return $this->hasMany(Equipe::class, 'cargo', 'nome');
    }
}

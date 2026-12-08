<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Modpack extends Model
{
    use HasConcurrencyHash;

    protected $table = 'modpacks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'downloads_total' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function versoes(): HasMany
    {
        return $this->hasMany(ModpackVersao::class, 'modpack_id');
    }

    public function latestVersao(): HasOne
    {
        return $this->hasOne(ModpackVersao::class, 'modpack_id')->where('is_latest', true);
    }
}

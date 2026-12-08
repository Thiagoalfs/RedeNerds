<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Servidor extends Model
{
    use HasConcurrencyHash;

    protected $table = 'servidores';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'enabled' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function vips(): HasMany
    {
        return $this->hasMany(Vip::class, 'servidor_id');
    }

    public function chaves(): HasMany
    {
        return $this->hasMany(Chave::class, 'servidor_id');
    }

    public function wikiCategorias(): HasMany
    {
        return $this->hasMany(WikiCategoria::class, 'servidor_id');
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(ServidorWebhook::class, 'servidor_id');
    }
}

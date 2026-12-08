<?php

namespace App\Models;

use App\Concerns\HasConcurrencyHash;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    use HasConcurrencyHash;

    protected $table = 'usuarios';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = [
        'senha',
        'reset_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'equipe_id' => 'integer',
            'admin' => 'boolean',
            'reset_expira_em' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return (string) $this->senha;
    }

    public function getAuthPasswordName(): string
    {
        return 'senha';
    }

    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'equipe_id');
    }

    /**
     * Fallback para contas legadas com equipe_id NULL vinculadas pelo nick.
     */
    public function resolvedEquipe(): ?Equipe
    {
        if ($this->equipe) {
            return $this->equipe;
        }

        if ($this->equipe_id === null && ! empty($this->usuario)) {
            return Equipe::query()
                ->whereRaw('LOWER(nick) = ?', [mb_strtolower((string) $this->usuario, 'UTF-8')])
                ->first();
        }

        return null;
    }

    public static function normalizarCargo(?string $cargo): ?string
    {
        $c = mb_strtolower(trim((string) $cargo), 'UTF-8');
        if ($c === '') {
            return null;
        }
        if (str_contains($c, 'fundad')) {
            return 'fundador';
        }
        if (str_contains($c, 'diretor') || $c === 'diretoria') {
            return 'diretor';
        }
        if (str_contains($c, 'coordena') || str_contains($c, 'design')) {
            return 'coordenador';
        }
        if (str_contains($c, 'desenvolvedor') || str_contains($c, 'developer') || $c === 'dev' || $c === 'devs') {
            return 'desenvolvedor';
        }

        return null;
    }

    public function cargoNivel(): ?string
    {
        return static::normalizarCargo($this->resolvedEquipe()?->cargo);
    }

    public function isAdminAtivo(): bool
    {
        return (bool) $this->admin && $this->cargoNivel() !== null;
    }

    public function podeAcessar(string $modulo): bool
    {
        if (! $this->admin) {
            return false;
        }

        $nivel = $this->cargoNivel();
        if ($nivel === null) {
            return false;
        }

        $roles = config("redenerds.modules.{$modulo}.roles", []);

        return in_array($nivel, $roles, true);
    }

    public function paginaInicial(): string
    {
        return in_array($this->cargoNivel(), ['fundador', 'desenvolvedor', 'diretor'], true)
            ? '/admin/dashboard'
            : '/admin/email';
    }

    public function modulosPermitidos(): array
    {
        $permitidos = [];
        foreach (config('redenerds.modules', []) as $key => $module) {
            if ($this->podeAcessar($key)) {
                $permitidos[$key] = $module;
            }
        }

        return $permitidos;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebmailConfiguracao extends Model
{
    protected $table = 'webmail_configuracoes';

    public const CREATED_AT = null;

    public const UPDATED_AT = 'updated_at';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'assinatura_em_respostas' => 'boolean',
            'mensagens_por_pagina' => 'integer',
            'carregar_imagens_externas' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public static function defaultsFor(Usuario $user): array
    {
        $nome = static::realNameFromEmail((string) ($user->email ?? ''));
        $assinatura = $nome !== ''
            ? "Atenciosamente,\n{$nome} - RN Team"
            : "Atenciosamente,\nRN Team";

        return [
            'nome_exibicao' => $nome !== '' ? $nome : null,
            'assinatura' => $assinatura,
            'assinatura_tipo' => 'texto',
            'assinatura_em_respostas' => true,
            'mensagens_por_pagina' => 25,
            'carregar_imagens_externas' => false,
            'densidade' => 'normal',
        ];
    }

    public static function realNameFromEmail(string $email): string
    {
        $email = trim($email);
        if ($email === '' || ! str_contains($email, '@')) {
            return '';
        }

        $local = explode('@', $email, 2)[0];
        $parts = preg_split('/[._-]+/', $local) ?: [];
        $words = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $words[] = mb_convert_case($part, MB_CASE_TITLE, 'UTF-8');
        }

        return implode(' ', $words);
    }

    public static function forUser(Usuario $user): array
    {
        $defaults = static::defaultsFor($user);

        try {
            $config = static::query()
                ->where('usuario_id', $user->id)
                ->first();
        } catch (\Throwable) {
            return $defaults;
        }

        if (! $config) {
            return $defaults;
        }

        $assinaturaTipo = ($config->assinatura_tipo ?? 'texto') === 'html' ? 'html' : 'texto';

        return [
            'nome_exibicao' => ($config->nome_exibicao !== null && trim($config->nome_exibicao) !== '')
                ? $config->nome_exibicao
                : $defaults['nome_exibicao'],
            'assinatura' => $config->assinatura ?? ($assinaturaTipo === 'html' ? '' : $defaults['assinatura']),
            'assinatura_tipo' => $assinaturaTipo,
            'assinatura_em_respostas' => (bool) $config->assinatura_em_respostas,
            'mensagens_por_pagina' => (int) ($config->mensagens_por_pagina ?: $defaults['mensagens_por_pagina']),
            'carregar_imagens_externas' => (bool) $config->carregar_imagens_externas,
            'densidade' => $config->densidade ?: $defaults['densidade'],
        ];
    }
}

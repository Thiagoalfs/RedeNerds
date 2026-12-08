<?php

namespace App\Services;

use App\Models\AdminLog;
use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminLoggerService
{
    public function log(
        string $acao,
        string $modulo,
        string $descricao,
        ?int $entidadeId = null,
        array $detalhes = [],
        ?Usuario $ator = null,
        ?string $atorNomeFallback = null
    ): void {
        try {
            $user = $ator ?? Auth::user();
            $equipe = $user instanceof Usuario ? $user->resolvedEquipe() : null;

            $usuarioNome = trim((string) ($equipe?->nick ?? ($user instanceof Usuario ? $user->usuario : null) ?? $atorNomeFallback ?? 'Sistema'));
            if ($usuarioNome === '') {
                $usuarioNome = 'Sistema';
            }

            $cargo = $equipe?->cargo ? trim((string) $equipe->cargo) : null;
            $filtrado = $this->filterDetails($detalhes);

            AdminLog::query()->create([
                'usuario_id' => $user instanceof Usuario && $user->id > 0 ? $user->id : null,
                'usuario_nome' => mb_substr($usuarioNome, 0, 100, 'UTF-8'),
                'cargo' => $cargo !== '' && $cargo !== null ? mb_substr($cargo, 0, 100, 'UTF-8') : null,
                'acao' => mb_substr($acao, 0, 40, 'UTF-8'),
                'modulo' => mb_substr($modulo, 0, 50, 'UTF-8'),
                'alvo_id' => $entidadeId,
                'descricao' => mb_substr($descricao, 0, 500, 'UTF-8'),
                'detalhes' => $filtrado !== [] ? $filtrado : null,
                'ip' => substr((string) (request()?->ip() ?? '127.0.0.1'), 0, 45),
                'criado_em' => now('America/Sao_Paulo')->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar admin_logs: '.$e->getMessage());
        }
    }

    protected function filterDetails(array $dados): array
    {
        $clean = [];
        foreach ($dados as $key => $value) {
            if (preg_match('/(senha|password|token|secret|hash)/i', (string) $key)) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->filterDetails($value) : $value;
        }

        return $clean;
    }
}

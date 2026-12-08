<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    private const ACOES = [
        'login' => 'Login',
        'login_falha' => 'Login Falho',
        'logout' => 'Logout',
        'criar' => 'Criação',
        'editar' => 'Edição',
        'deletar' => 'Deleção',
        'toggle' => 'Status',
        'reordenar' => 'Ordem',
        'reset_senha' => 'Reset Senha',
        'exportar' => 'Exportação',
        'upload' => 'Upload',
    ];

    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));
        $modulo = trim((string) $request->query('modulo', ''));
        $acao = trim((string) $request->query('acao', ''));
        $dataInicio = trim((string) $request->query('data_inicio', ''));
        $dataFim = trim((string) $request->query('data_fim', ''));

        $modulos = [];
        foreach (config('redenerds.modules', []) as $key => $cfg) {
            $modulos[(string) $key] = (string) ($cfg['label'] ?? $key);
        }

        $query = AdminLog::query()->orderByDesc('id');

        if ($busca !== '') {
            $like = '%'.$busca.'%';
            $query->where(function ($q) use ($like): void {
                $q->where('usuario_nome', 'like', $like)
                    ->orWhere('descricao', 'like', $like)
                    ->orWhere('ip', 'like', $like);
            });
        }

        if ($modulo !== '' && isset($modulos[$modulo])) {
            $query->where('modulo', $modulo);
        }

        if ($acao !== '' && isset(self::ACOES[$acao])) {
            $query->where('acao', $acao);
        }

        if ($dataInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) {
            $query->where('criado_em', '>=', $dataInicio.' 00:00:00');
        }

        if ($dataFim !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) {
            $query->where('criado_em', '<=', $dataFim.' 23:59:59');
        }

        $logs = $query->paginate(15)->withQueryString()->through(fn (AdminLog $log) => [
            'id' => $log->id,
            'usuario_nome' => $log->usuario_nome,
            'cargo' => $log->cargo,
            'acao' => $log->acao,
            'modulo' => $log->modulo,
            'alvo_id' => $log->alvo_id,
            'descricao' => $log->descricao,
            'detalhes' => $log->detalhes,
            'ip' => $log->ip,
            'criado_em' => $log->criado_em?->format('d/m/Y H:i:s'),
        ]);

        return Inertia::render('Admin/Logs/Index', [
            'logs' => $logs,
            'filters' => [
                'busca' => $busca,
                'modulo' => $modulo,
                'acao' => $acao,
                'data_inicio' => $dataInicio,
                'data_fim' => $dataFim,
            ],
            'modulos' => $modulos,
            'acoes' => self::ACOES,
        ]);
    }
}

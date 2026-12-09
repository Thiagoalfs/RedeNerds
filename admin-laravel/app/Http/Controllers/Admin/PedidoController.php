<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\Servidor;
use App\Services\AdminLoggerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PedidoController extends Controller
{
    public function index(Request $request): Response
    {
        Pedido::expirarPendentes();

        $servidores = Servidor::query()
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor']);

        $servidoresMap = $servidores->keyBy('id');
        $servidoresByName = [];
        foreach ($servidores as $s) {
            foreach ([$s->servername, $s->nome] as $key) {
                $norm = mb_strtolower(trim((string) $key));
                if ($norm !== '') {
                    $servidoresByName[$norm] = $s;
                }
            }
        }

        $baseQuery = $this->buildFilteredQuery($request, $servidores);

        $totalFiltrado = (clone $baseQuery)->count();
        $receitaFiltrada = (float) (clone $baseQuery)->where('status', 'pago')->sum('valor');
        $pendentesFiltrados = (clone $baseQuery)->where('status', 'pendente')->count();

        $pedidos = (clone $baseQuery)
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (Pedido $p) use ($servidoresMap, $servidoresByName): array {
                $srv = $p->servidor_id
                    ? $servidoresMap->get($p->servidor_id)
                    : ($servidoresByName[mb_strtolower(trim((string) $p->servidor))] ?? null);
                $srvNome = $p->servidor ?: ($srv ? ($srv->nome ?: $srv->servername) : 'Geral');

                return [
                    'id' => $p->id,
                    'txid' => $p->txid,
                    'mp_payment_id' => $p->mp_payment_id,
                    'nick' => $p->nick,
                    'destinatario' => $p->destinatario,
                    'payer_email' => $p->payer_email,
                    'payer_cpf' => $p->payer_cpf,
                    'pais_ip' => $p->pais_ip,
                    'tipo_conta' => $p->tipo_conta,
                    'servidor_id' => $p->servidor_id,
                    'servidor_nome' => $srvNome,
                    'servidor_cor' => $srv?->themecolor ?? '#64748b',
                    'tipo_produto' => $p->tipo_produto,
                    'quantidade' => (int) $p->quantidade,
                    'vip_nome' => $p->vip_nome,
                    'cupom_codigo' => $p->cupom_codigo,
                    'valor' => (float) $p->valor,
                    'valor_original' => (float) ($p->valor_original ?? $p->valor),
                    'desconto_aplicado' => (float) $p->desconto_aplicado,
                    'valor_total' => (float) ($p->valor_total ?? $p->valor),
                    'status' => $p->status,
                    'status_detail' => $p->status_detail,
                    'metodo_pagamento' => $p->metodo_pagamento,
                    'parcelas' => (int) $p->parcelas,
                    'card_first_six_digits' => $p->card_first_six_digits,
                    'card_last_four_digits' => $p->card_last_four_digits,
                    'card_payment_method_id' => $p->card_payment_method_id,
                    'entregue' => (bool) $p->entregue,
                    'criado_em_fmt' => $p->criado_em?->format('d/m/Y H:i'),
                    'pago_em_fmt' => $p->pago_em?->format('d/m/Y H:i'),
                ];
            });

        return Inertia::render('Admin/Pedidos/Index', [
            'pedidos' => $pedidos,
            'stats' => [
                'total' => $totalFiltrado,
                'receita' => $receitaFiltrada,
                'pendentes' => $pendentesFiltrados,
            ],
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'servername' => $s->servername,
            ])->values(),
            'filters' => [
                'busca' => trim((string) $request->query('busca', '')),
                'status' => trim((string) $request->query('status', '')),
                'servidor' => trim((string) $request->query('servidor', '')),
                'metodo' => trim((string) $request->query('metodo', '')),
                'data_inicio' => trim((string) $request->query('data_inicio', '')),
                'data_fim' => trim((string) $request->query('data_fim', '')),
            ],
        ]);
    }

    public function exportar(Request $request, AdminLoggerService $logger): StreamedResponse|JsonResponse
    {
        $servidores = Servidor::query()->get(['id', 'servername', 'nome']);
        $servidoresMap = $servidores->keyBy('id');
        $query = $this->buildFilteredQuery($request, $servidores)->orderByDesc('id');

        if ($request->boolean('contar')) {
            return response()->json([
                'ok' => true,
                'total' => (clone $query)->count(),
            ]);
        }

        $logger->log('exportar', 'pedidos', 'Exportou relatório CSV de pedidos');

        $filename = 'pedidos_'.now('America/Sao_Paulo')->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($query, $servidoresMap): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'ID Pedido',
                'TXID / Transação',
                'Data de Criação',
                'Data de Pagamento',
                'Nick do Jogador',
                'Destinatário (Presente)',
                'Tipo de Conta',
                'Produto / Pacote',
                'Servidor',
                'Valor Original (R$)',
                'Desconto (R$)',
                'Valor Pago (R$)',
                'Cupom Aplicado',
                'Método de Pagamento',
                'Parcelas',
                'Status',
                'Status Detalhado',
                'E-mail Pagador',
                'CPF Pagador',
                'Entregue no Jogo',
                'MP Payment ID',
            ], ';');

            $query->chunk(500, function ($rows) use ($out, $servidoresMap): void {
                foreach ($rows as $row) {
                    $srv = $row->servidor_id ? $servidoresMap->get($row->servidor_id) : null;
                    $srvNome = $row->servidor ?: ($srv ? ($srv->servername ?: $srv->nome) : 'Geral');

                    $statusLabel = match (strtolower((string) $row->status)) {
                        'pago' => 'Aprovado',
                        'pendente' => 'Pendente',
                        'cancelado' => 'Cancelado',
                        'recusado' => 'Recusado',
                        'expirado' => 'Expirado',
                        default => ucfirst((string) $row->status),
                    };

                    $metodoLabel = match (strtolower((string) $row->metodo_pagamento)) {
                        'cartao' => 'Cartão de Crédito',
                        'pix' => 'PIX',
                        default => strtoupper((string) $row->metodo_pagamento),
                    };

                    fputcsv($out, [
                        $row->id,
                        $this->escapeCsv((string) ($row->txid ?? '')),
                        $row->criado_em?->format('d/m/Y H:i:s') ?? '',
                        $row->pago_em?->format('d/m/Y H:i:s') ?? '',
                        $this->escapeCsv((string) $row->nick),
                        $this->escapeCsv((string) ($row->destinatario ?? '')),
                        $this->escapeCsv(ucfirst((string) ($row->tipo_conta ?: 'Original'))),
                        $this->escapeCsv((string) ($row->vip_nome ?? '')),
                        $this->escapeCsv((string) $srvNome),
                        number_format((float) ($row->valor_original ?? $row->valor ?? 0), 2, ',', '.'),
                        number_format((float) ($row->desconto_aplicado ?? 0), 2, ',', '.'),
                        number_format((float) ($row->valor ?? $row->valor_total ?? 0), 2, ',', '.'),
                        $this->escapeCsv((string) ($row->cupom_codigo ?? '')),
                        $this->escapeCsv($metodoLabel),
                        (int) ($row->parcelas ?? 1),
                        $this->escapeCsv($statusLabel),
                        $this->escapeCsv((string) ($row->status_detail ?? '')),
                        $this->escapeCsv((string) ($row->payer_email ?? '')),
                        $this->escapeCsv((string) ($row->payer_cpf ?? '')),
                        $row->entregue ? 'Sim' : 'Não',
                        $this->escapeCsv((string) ($row->mp_payment_id ?? '')),
                    ], ';');
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
        ]);
    }

    protected function buildFilteredQuery(Request $request, $servidores): Builder
    {
        $query = Pedido::query();

        $todoPeriodo = $request->boolean('todo_periodo');
        if (! $todoPeriodo) {
            $dataInicio = trim((string) $request->query('data_inicio', ''));
            $dataFim = trim((string) $request->query('data_fim', ''));
            if ($dataInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio) === 1) {
                $query->where('criado_em', '>=', $dataInicio.' 00:00:00');
            }
            if ($dataFim !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim) === 1) {
                $query->where('criado_em', '<=', $dataFim.' 23:59:59');
            }
        }

        if ($request->boolean('apenas_aprovados')) {
            $query->where('status', 'pago');
        } else {
            $status = trim((string) $request->query('status', ''));
            if ($status === 'recusado') {
                $query->whereIn('status', ['recusado', 'cancelado', 'expirado']);
            } elseif ($status !== '') {
                $query->where('status', $status);
            }
        }

        $metodo = trim((string) $request->query('metodo', ''));
        if ($metodo !== '') {
            $query->where('metodo_pagamento', $metodo);
        }

        $filtroServidor = trim((string) $request->query('servidor', ''));
        if ($filtroServidor !== '') {
            $srvMatch = $servidores->first(function (Servidor $s) use ($filtroServidor): bool {
                return (string) $s->id === $filtroServidor
                    || strcasecmp($s->servername, $filtroServidor) === 0
                    || strcasecmp((string) $s->nome, $filtroServidor) === 0;
            });

            if ($srvMatch) {
                $query->where(function (Builder $q) use ($srvMatch): void {
                    $q->where('servidor_id', $srvMatch->id)
                        ->orWhere('servidor', $srvMatch->servername)
                        ->orWhere('servidor', 'like', '%'.$srvMatch->servername.'%');
                    if ($srvMatch->nome) {
                        $q->orWhere('servidor', $srvMatch->nome);
                    }
                });
            } else {
                $query->where(function (Builder $q) use ($filtroServidor): void {
                    if (ctype_digit($filtroServidor)) {
                        $q->where('servidor_id', (int) $filtroServidor)->orWhere('servidor', 'like', '%'.$filtroServidor.'%');
                    } else {
                        $q->where('servidor', 'like', '%'.$filtroServidor.'%');
                    }
                });
            }
        }

        $busca = trim((string) $request->query('busca', ''));
        if ($busca !== '') {
            $query->where(function (Builder $q) use ($busca): void {
                $like = '%'.$busca.'%';
                $q->where('nick', 'like', $like)
                    ->orWhere('destinatario', 'like', $like)
                    ->orWhere('txid', 'like', $like)
                    ->orWhere('mp_payment_id', 'like', $like)
                    ->orWhere('payer_email', 'like', $like)
                    ->orWhere('payer_cpf', 'like', $like)
                    ->orWhere('servidor', 'like', $like)
                    ->orWhere('vip_nome', 'like', $like);
            });
        }

        return $query;
    }

    protected function escapeCsv(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = mb_substr($value, 0, 1);
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r", "\n"], true) || preg_match('/^[\x00-\x1F]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}

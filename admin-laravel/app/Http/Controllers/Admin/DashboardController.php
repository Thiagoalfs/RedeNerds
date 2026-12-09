<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\Servidor;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const DIAS_SEMANA_PT = [
        'Sun' => 'Dom',
        'Mon' => 'Seg',
        'Tue' => 'Ter',
        'Wed' => 'Qua',
        'Thu' => 'Qui',
        'Fri' => 'Sex',
        'Sat' => 'Sáb',
    ];

    public function index(): Response
    {
        Pedido::expirarPendentes();

        $agora = now('America/Sao_Paulo');
        $inicioMes = $agora->copy()->startOfMonth();
        $inicioMesAnterior = $agora->copy()->subMonthNoOverflow()->startOfMonth();
        $inicio7Dias = $agora->copy()->subDays(6)->startOfDay();

        $totalFaturamento = (float) Pedido::pagos()->sum('valor');
        $faturamentoMes = (float) Pedido::pagos()->where('criado_em', '>=', $inicioMes)->sum('valor');
        $faturamentoMesAnterior = (float) Pedido::pagos()
            ->where('criado_em', '>=', $inicioMesAnterior)
            ->where('criado_em', '<', $inicioMes)
            ->sum('valor');

        $totalPedidosPagos = Pedido::pagos()->count();
        $pedidosMes = Pedido::pagos()->where('criado_em', '>=', $inicioMes)->count();
        $pedidosMesAnterior = Pedido::pagos()
            ->where('criado_em', '>=', $inicioMesAnterior)
            ->where('criado_em', '<', $inicioMes)
            ->count();
        $totalPedidosPendentes = Pedido::pendentes()->count();

        $ticketMedioMes = $pedidosMes > 0 ? round($faturamentoMes / $pedidosMes, 2) : 0.0;

        $deltaFaturamento = $this->calcDelta($faturamentoMes, $faturamentoMesAnterior);
        $deltaPedidos = $this->calcDelta($pedidosMes, $pedidosMesAnterior);

        // Vendas dos últimos 7 dias (computadas em PHP para compatibilidade SQLite + MySQL)
        $ultimos7DiasMap = [];
        for ($i = 6; $i >= 0; $i--) {
            $dt = $agora->copy()->subDays($i);
            $ymd = $dt->format('Y-m-d');
            $dayEng = $dt->format('D');
            $ultimos7DiasMap[$ymd] = [
                'dia' => $ymd,
                'label' => self::DIAS_SEMANA_PT[$dayEng] ?? $dayEng,
                'data_formatada' => $dt->format('d/m'),
                'total' => 0.0,
                'qtd' => 0,
                'is_hoje' => $i === 0,
            ];
        }

        Pedido::pagos()
            ->where('criado_em', '>=', $inicio7Dias)
            ->get(['criado_em', 'valor'])
            ->each(function (Pedido $p) use (&$ultimos7DiasMap): void {
                $ymd = $p->criado_em?->format('Y-m-d');
                if ($ymd && isset($ultimos7DiasMap[$ymd])) {
                    $ultimos7DiasMap[$ymd]['total'] += (float) $p->valor;
                    $ultimos7DiasMap[$ymd]['qtd']++;
                }
            });

        $vendas7Dias = array_values($ultimos7DiasMap);
        $totalValor7Dias = array_sum(array_column($vendas7Dias, 'total'));
        $totalQtd7Dias = array_sum(array_column($vendas7Dias, 'qtd'));

        // Métodos de pagamento (PIX vs Cartão)
        $metodoPix = ['qtd' => 0, 'total' => 0.0];
        $metodoCartao = ['qtd' => 0, 'total' => 0.0];

        $metodosRows = Pedido::pagos()
            ->selectRaw("CASE WHEN LOWER(COALESCE(metodo_pagamento, '')) LIKE '%pix%' THEN 'pix' ELSE 'cartao' END as tipo, COUNT(*) as qtd, COALESCE(SUM(valor), 0) as total")
            ->groupBy('tipo')
            ->get();

        foreach ($metodosRows as $row) {
            if ($row->tipo === 'pix') {
                $metodoPix['qtd'] = (int) $row->qtd;
                $metodoPix['total'] = (float) $row->total;
            } else {
                $metodoCartao['qtd'] = (int) $row->qtd;
                $metodoCartao['total'] = (float) $row->total;
            }
        }

        $totalMetodosQtd = $metodoPix['qtd'] + $metodoCartao['qtd'];
        $percPix = $totalMetodosQtd > 0 ? (int) round(($metodoPix['qtd'] / $totalMetodosQtd) * 100) : 0;
        $percCartao = $totalMetodosQtd > 0 ? (100 - $percPix) : 0;

        // Cores dos servidores + últimos 8 pedidos
        $servidores = Servidor::query()->get(['id', 'nome', 'servername', 'themecolor']);
        $coresPorId = [];
        $coresPorNome = [];
        foreach ($servidores as $srv) {
            $cor = $srv->themecolor ?: '#64748b';
            $coresPorId[$srv->id] = $cor;
            if (! empty($srv->nome)) {
                $coresPorNome[mb_strtolower($srv->nome, 'UTF-8')] = $cor;
            }
            if (! empty($srv->servername)) {
                $coresPorNome[mb_strtolower($srv->servername, 'UTF-8')] = $cor;
            }
        }

        $ultimosPedidos = Pedido::query()
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(function (Pedido $p) use ($coresPorId, $coresPorNome): array {
                $srvKey = (string) ($p->servidor ?? '');
                $srvCor = $coresPorId[$p->servidor_id ?? 0]
                    ?? $coresPorNome[mb_strtolower($srvKey, 'UTF-8')]
                    ?? '#64748b';

                return [
                    'id' => $p->id,
                    'txid' => $p->txid,
                    'nick' => $p->nick,
                    'destinatario' => $p->destinatario,
                    'payer_email' => $p->payer_email,
                    'payer_cpf' => $p->payer_cpf,
                    'servidor' => $srvKey !== '' ? $srvKey : 'Geral',
                    'servidor_cor' => $srvCor,
                    'tipo_produto' => $p->tipo_produto,
                    'quantidade' => (int) $p->quantidade,
                    'vip_nome' => $p->vip_nome,
                    'cupom_codigo' => $p->cupom_codigo,
                    'desconto_aplicado' => (float) $p->desconto_aplicado,
                    'valor' => (float) $p->valor,
                    'status' => $p->status,
                    'metodo_pagamento' => $p->metodo_pagamento,
                    'parcelas' => (int) $p->parcelas,
                    'card_first_six_digits' => $p->card_first_six_digits,
                    'card_last_four_digits' => $p->card_last_four_digits,
                    'criado_em' => $p->criado_em instanceof Carbon ? $p->criado_em->format('d/m/Y H:i') : null,
                    'pago_em' => $p->pago_em instanceof Carbon ? $p->pago_em->format('d/m/Y H:i') : null,
                ];
            })
            ->values();

        return Inertia::render('Admin/Dashboard', [
            'kpis' => [
                'totalFaturamento' => $totalFaturamento,
                'faturamentoMes' => $faturamentoMes,
                'faturamentoMesAnterior' => $faturamentoMesAnterior,
                'deltaFaturamento' => $deltaFaturamento,
                'totalPedidosPagos' => $totalPedidosPagos,
                'pedidosMes' => $pedidosMes,
                'pedidosMesAnterior' => $pedidosMesAnterior,
                'deltaPedidos' => $deltaPedidos,
                'totalPedidosPendentes' => $totalPedidosPendentes,
                'ticketMedioMes' => $ticketMedioMes,
                'metodoPix' => $metodoPix,
                'metodoCartao' => $metodoCartao,
                'percPix' => $percPix,
                'percCartao' => $percCartao,
                'vendas7Dias' => $vendas7Dias,
                'totalValor7Dias' => $totalValor7Dias,
                'totalQtd7Dias' => $totalQtd7Dias,
            ],
            'ultimosPedidos' => $ultimosPedidos,
        ]);
    }

    protected function calcDelta(float|int $atual, float|int $anterior): ?float
    {
        if ($anterior > 0) {
            return round((($atual - $anterior) / $anterior) * 100, 1);
        }

        return $atual > 0 ? 100.0 : null;
    }
}

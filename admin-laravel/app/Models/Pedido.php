<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pedido extends Model
{
    protected $table = 'pedidos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'servidor_id' => 'integer',
            'vip_id' => 'integer',
            'chave_id' => 'integer',
            'quantidade' => 'integer',
            'valor' => 'decimal:2',
            'valor_original' => 'decimal:2',
            'desconto_aplicado' => 'decimal:2',
            'valor_total' => 'decimal:2',
            'parcelas' => 'integer',
            'entregue' => 'boolean',
            'cupom_computado' => 'boolean',
            'criado_em' => 'datetime',
            'pago_em' => 'datetime',
        ];
    }

    public function vip(): BelongsTo
    {
        return $this->belongsTo(Vip::class, 'vip_id');
    }

    public function chave(): BelongsTo
    {
        return $this->belongsTo(Chave::class, 'chave_id');
    }

    public function servidorRel(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'servidor_id');
    }

    public function scopePagos(Builder $query): Builder
    {
        return $query->where('status', 'pago');
    }

    public function scopePendentes(Builder $query): Builder
    {
        return $query->where('status', 'pendente');
    }

    public function scopeDoMes(Builder $query): Builder
    {
        return $query->where('criado_em', '>=', now('America/Sao_Paulo')->startOfMonth());
    }

    public static function expirarPendentes(int $limitePadraoSeg = 900, int $limiteCheckoutProSeg = 7200): int
    {
        $agora = now('America/Sao_Paulo');
        $cortePadrao = $agora->copy()->subSeconds($limitePadraoSeg);
        $corteCheckoutPro = $agora->copy()->subSeconds($limiteCheckoutProSeg);

        return static::query()
            ->where('status', 'pendente')
            ->where(function (Builder $q) use ($cortePadrao, $corteCheckoutPro): void {
                $q->where(function (Builder $sub) use ($corteCheckoutPro): void {
                    $sub->whereRaw("LOWER(COALESCE(metodo_pagamento, 'pix')) = 'checkout_pro'")
                        ->where('criado_em', '<=', $corteCheckoutPro);
                })->orWhere(function (Builder $sub) use ($cortePadrao): void {
                    $sub->whereRaw("LOWER(COALESCE(metodo_pagamento, 'pix')) <> 'checkout_pro'")
                        ->where('criado_em', '<=', $cortePadrao);
                });
            })
            ->update(['status' => 'expirado']);
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LegacyCacheInvalidator
{
    public function invalidate(string ...$chaves): void
    {
        foreach ($chaves as $chave) {
            $chave = trim($chave);
            if ($chave === '') {
                continue;
            }

            $novaVersao = md5($chave.'_'.microtime(true).'_'.bin2hex(random_bytes(8)));

            try {
                DB::table('site_cache_versions')->upsert(
                    [
                        'chave' => $chave,
                        'versao' => $novaVersao,
                        'atualizado_em' => now(),
                    ],
                    ['chave'],
                    ['versao', 'atualizado_em']
                );
            } catch (\Throwable $e) {
                Log::warning("Falha ao invalidar cache legado para '{$chave}': ".$e->getMessage());
            }
        }
    }
}

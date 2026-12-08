<?php

namespace App\Concerns;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

trait HasConcurrencyHash
{
    public static function concurrencyFieldsForTable(string $table): ?array
    {
        foreach (config('redenerds.modules', []) as $module) {
            if (($module['tabela'] ?? null) === $table && !empty($module['campos_concorrencia'])) {
                return $module['campos_concorrencia'];
            }
        }

        return null;
    }

    public function concurrencyHash(array $ignore = []): string
    {
        $fields = static::concurrencyFieldsForTable($this->getTable());
        $filtered = [];

        foreach ($this->getAttributes() as $key => $value) {
            if (is_int($key) || is_array($value) || is_object($value) || $key === '_versao_hash' || in_array($key, $ignore, true)) {
                continue;
            }
            if ($fields !== null && !in_array((string) $key, $fields, true)) {
                continue;
            }

            if (is_bool($value)) {
                $filtered[(string) $key] = $value ? '1' : '0';
            } elseif ($value === null) {
                $filtered[(string) $key] = '';
            } else {
                $filtered[(string) $key] = (string) $value;
            }
        }

        ksort($filtered);

        return substr(hash('sha256', json_encode($filtered, JSON_UNESCAPED_UNICODE)), 0, 24);
    }

    public function assertConcurrencyOrAbort(?string $expectedHash, array $ignore = []): static
    {
        return DB::transaction(function () use ($expectedHash, $ignore): static {
            $fresh = static::query()->lockForUpdate()->find($this->getKey());

            if (! $fresh) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'erro' => 'Registro não encontrado ou já foi excluído por outro administrador.',
                ], 404));
            }

            if ($expectedHash !== null && $expectedHash !== '' && ! hash_equals($fresh->concurrencyHash($ignore), $expectedHash)) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'conflito' => true,
                    'erro' => 'Este registro foi alterado por outro administrador enquanto você editava. Recarregue a página para ver os dados atuais.',
                ], 409));
            }

            return $fresh;
        });
    }
}

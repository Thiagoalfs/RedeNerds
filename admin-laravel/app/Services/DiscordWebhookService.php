<?php

namespace App\Services;

use App\Models\Novidade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DiscordWebhookService
{
    public function getWebhookConfig(string $serverName, string $category): ?array
    {
        $srv = trim($serverName);
        $cat = trim($category);
        if ($srv === '' || $cat === '') {
            return null;
        }

        $row = DB::table('servidores_webhooks as w')
            ->join('servidores as s', 's.id', '=', 'w.servidor_id')
            ->where(function ($q) use ($srv): void {
                $q->where('s.servername', $srv)->orWhere('s.nome', $srv);
            })
            ->where('w.categoria', $cat)
            ->select(['w.webhook_url', 's.discord_role_id'])
            ->first();

        if (! $row || trim((string) ($row->webhook_url ?? '')) === '') {
            return null;
        }

        $roleId = trim((string) ($row->discord_role_id ?? ''));

        return [
            'url' => trim((string) $row->webhook_url),
            'role_id' => $roleId !== '' ? $roleId : null,
        ];
    }

    public function buildEmbed(Novidade $novidade): array
    {
        $embed = [
            'title' => $this->truncate((string) $novidade->titulo, 256),
            'description' => $this->truncate((string) $novidade->conteudo, 4096),
            'color' => (int) config('redenerds.discord.embed_color', 3447003),
            'author' => [
                'name' => $this->truncate((string) $novidade->autor, 256),
                'icon_url' => 'https://mc-heads.net/avatar/'.urlencode((string) $novidade->autor),
            ],
            'footer' => [
                'text' => $this->truncate('Servidor: '.$novidade->category, 2048),
            ],
            'timestamp' => now()->toIso8601String(),
        ];

        if ($coverUrl = $this->formatCoverUrl($novidade->capa)) {
            $embed['image'] = ['url' => $coverUrl];
        }

        return $embed;
    }

    public function sendNews(Novidade $novidade, bool $mentionEveryone = false): ?string
    {
        $cfg = $this->getWebhookConfig((string) $novidade->category, (string) $novidade->categoria_envio);
        if (! $cfg) {
            Log::warning("Discord webhook não cadastrado para '{$novidade->category}' ({$novidade->categoria_envio}).");

            return null;
        }

        $payload = [
            'content' => '',
            'embeds' => [$this->buildEmbed($novidade)],
        ];

        if ($mentionEveryone) {
            if (! empty($cfg['role_id'])) {
                $payload['content'] = "<@&{$cfg['role_id']}>";
                $payload['allowed_mentions'] = ['roles' => [$cfg['role_id']]];
            } else {
                $payload['content'] = '@everyone';
            }
        }

        $url = $cfg['url'].(str_contains($cfg['url'], '?') ? '&wait=true' : '?wait=true');

        try {
            $response = $this->request()->post($url, $payload);
        } catch (\Throwable $e) {
            Log::error('Exceção ao enviar webhook do Discord: '.$e->getMessage());

            return null;
        }

        if (! $response->successful()) {
            Log::error("Erro Discord webhook envio HTTP {$response->status()}: ".$response->body());

            return null;
        }

        $msgId = $response->json('id');
        if ($msgId) {
            try {
                $novidade->forceFill(['discord_msg_id' => (string) $msgId])->save();
            } catch (\Throwable $e) {
                Log::warning('Webhook enviado ao Discord, mas falhou ao salvar discord_msg_id: '.$e->getMessage());
            }
        }

        return $msgId ? (string) $msgId : null;
    }

    public function editNews(Novidade $novidade): bool
    {
        if (! $this->isValidSnowflake($novidade->discord_msg_id)) {
            return false;
        }

        $cfg = $this->getWebhookConfig((string) $novidade->category, (string) $novidade->categoria_envio);
        if (! $cfg) {
            return false;
        }

        $url = $this->buildMessageUrl($cfg['url'], (string) $novidade->discord_msg_id);

        try {
            $response = $this->request()->patch($url, [
                'embeds' => [$this->buildEmbed($novidade)],
            ]);
        } catch (\Throwable $e) {
            Log::error('Exceção ao editar webhook do Discord: '.$e->getMessage());

            return false;
        }

        if (! $response->successful()) {
            Log::error("Erro Discord webhook edição HTTP {$response->status()}");

            return false;
        }

        return true;
    }

    public function deleteNews(string $serverName, string $category, ?string $messageId): bool
    {
        if (! $this->isValidSnowflake($messageId)) {
            return false;
        }

        $cfg = $this->getWebhookConfig($serverName, $category);
        if (! $cfg) {
            return false;
        }

        $url = $this->buildMessageUrl($cfg['url'], (string) $messageId);

        try {
            $response = $this->request()->delete($url);
        } catch (\Throwable $e) {
            Log::error('Exceção ao deletar webhook do Discord: '.$e->getMessage());

            return false;
        }

        if (! $response->successful()) {
            Log::error("Erro Discord webhook exclusão HTTP {$response->status()}");

            return false;
        }

        return true;
    }

    protected function buildMessageUrl(string $webhookUrl, string $messageId): string
    {
        [$base, $query] = array_pad(explode('?', $webhookUrl, 2), 2, '');

        return rtrim($base, '/').'/messages/'.$messageId.($query !== '' ? '?'.$query : '');
    }

    protected function request()
    {
        return Http::connectTimeout((int) config('redenerds.discord.connect_timeout', 5))
            ->timeout((int) config('redenerds.discord.timeout', 10))
            ->withUserAgent((string) config('redenerds.discord.user_agent', 'DiscordBot (Rede Nerd, 1.0)'))
            ->acceptJson();
    }

    protected function isValidSnowflake(?string $id): bool
    {
        return ! empty($id) && preg_match('/^\d{10,25}$/', $id) === 1;
    }

    protected function formatCoverUrl(?string $capa): ?string
    {
        if (empty($capa)) {
            return null;
        }
        if (preg_match('#^https?://#i', $capa)) {
            return $capa;
        }

        $baseUrl = rtrim((string) config('redenerds.site_url', 'https://redenerds.com.br'), '/');
        $clean = preg_replace('#^(\.\./|\./|/)+#', '', $capa);

        return $baseUrl.'/'.$clean;
    }

    protected function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $limit - 3), 'UTF-8')).'...';
    }
}

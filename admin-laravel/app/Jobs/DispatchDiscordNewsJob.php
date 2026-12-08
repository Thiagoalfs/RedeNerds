<?php

namespace App\Jobs;

use App\Models\Novidade;
use App\Services\DiscordWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchDiscordNewsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $action,
        public readonly ?int $novidadeId = null,
        public readonly bool $mentionEveryone = false,
        public readonly ?string $serverName = null,
        public readonly ?string $category = null,
        public readonly ?string $messageId = null,
    ) {}

    public function handle(DiscordWebhookService $discord): void
    {
        if ($this->action === 'delete') {
            if ($this->serverName && $this->category && $this->messageId) {
                $discord->deleteNews($this->serverName, $this->category, $this->messageId);
            }

            return;
        }

        if (! $this->novidadeId) {
            return;
        }

        $novidade = Novidade::query()->find($this->novidadeId);
        if (! $novidade) {
            return;
        }

        if ($this->action === 'send') {
            $discord->sendNews($novidade, $this->mentionEveryone);
        } elseif ($this->action === 'edit') {
            $discord->editNews($novidade);
        }
    }
}

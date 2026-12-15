<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PeminjamanStatusNotification extends Notification
{
    private bool $isDemo = false;

    public function tandaiSebagaiDemo(bool $isDemo): void
    {
        $this->isDemo = $isDemo;
    }

    /**
     * @param  array<string, int|string>  $routeParameters
     */
    public function __construct(
        public readonly string $judul,
        public readonly string $pesan,
        public readonly string $nomor,
        public readonly string $routeName,
        public readonly array $routeParameters = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{judul: string, pesan: string, nomor: string, url: string, is_demo: bool}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'nomor' => $this->nomor,
            'url' => route($this->routeName, $this->routeParameters),
            'is_demo' => $this->isDemo,
        ];
    }
}

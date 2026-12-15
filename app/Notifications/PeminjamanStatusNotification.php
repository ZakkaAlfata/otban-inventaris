<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PeminjamanStatusNotification extends Notification
{
    use Queueable;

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
     * @return array{judul: string, pesan: string, nomor: string, route: string}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'nomor' => $this->nomor,
            'url' => route($this->routeName, $this->routeParameters),
        ];
    }
};

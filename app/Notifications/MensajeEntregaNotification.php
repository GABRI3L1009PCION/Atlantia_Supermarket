<?php

namespace App\Notifications;

use App\Models\MensajeEntrega;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Aviso dentro de la plataforma de que llegó un mensaje nuevo en el chat de una entrega.
 */
class MensajeEntregaNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly MensajeEntrega $mensaje,
        private readonly string $enlace,
        private readonly string $numeroPedido,
        private readonly string $chat,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $deQuien = $this->mensaje->rol === MensajeEntrega::ROL_REPARTIDOR ? 'Tu repartidor' : 'El cliente';

        return [
            'title' => "{$deQuien} te escribió",
            'message' => "Pedido {$this->numeroPedido}: ".Str::limit($this->mensaje->texto, 80),
            'route' => $this->enlace,
            'chat' => $this->chat,
            'variant' => 'info',
        ];
    }
}

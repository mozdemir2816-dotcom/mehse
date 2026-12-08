<?php

namespace App\Notifications\Channels;

use App\Support\WhatsAppCloudServisi;
use Illuminate\Notifications\Notification;

/**
 * Laravel Notification kanalı — Meta WhatsApp Cloud API üzerinden otomatik mesaj gönderir.
 */
class WhatsAppCloudChannel
{
    /** @return array<string, mixed>|null */
    public function send(object $notifiable, Notification $notification): ?array
    {
        if (! method_exists($notification, 'toWhatsApp')) {
            return null;
        }

        $veri = $notification->toWhatsApp($notifiable);
        if (! is_array($veri) || empty($veri['message'])) {
            return null;
        }

        $telefon = $veri['to'] ?? (method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $notification)
            : null);

        if (blank($telefon)) {
            return null;
        }

        return WhatsAppCloudServisi::gonder(
            (string) $telefon,
            (string) $veri['message'],
            (array) ($veri['template_params'] ?? []),
            array_key_exists('template_name', $veri) ? (string) $veri['template_name'] : null,
        );
    }
}

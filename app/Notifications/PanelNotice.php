<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Sender;
use Throwable;

/** Aviso breve entre el artista y el equipo, con un botón a la pantalla del panel donde se atiende. */
class PanelNotice extends Notification
{
    use Queueable;

    public function __construct(public string $subject, public string $text, public string $path)
    {
    }

    /** Al equipo: todos los usuarios activos con ese permiso. */
    public static function toTeam(string $permiso, string $subject, string $text, string $path): void
    {
        self::deliver(User::withPermission($permiso)->get(), new self($subject, $text, $path));
    }

    /** Al artista, si tiene una cuenta activa. */
    public static function toArtist(?User $user, string $subject, string $text, string $path): void
    {
        if ($user?->is_active) {
            self::deliver($user, new self($subject, $text, $path));
        }
    }

    /** Si el correo falla, lo que hizo la persona ya quedó guardado: solo se registra el error. */
    private static function deliver(mixed $to, self $notice): void
    {
        try {
            Sender::send($to, $notice);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->greeting("Hola, {$notifiable->name}")
            ->line($this->text)
            ->action('Abrir en el panel', url($this->path));
    }
}

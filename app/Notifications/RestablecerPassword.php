<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;

class RestablecerPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Restablecer tu contrasena de Bynad')
            ->greeting('Hola!')
            ->line('Recibimos un pedido para cambiar la contrasena de tu cuenta de Bynad.')
            ->action('Elegir una contrasena nueva', url(config('app.url').$url))
            ->line('El enlace vence en '.$minutes.' minutos.')
            ->line('Si no pediste esto, no hace falta que hagas nada: tu contrasena sigue siendo la misma.')
            ->salutation('Bynad');
    }
}

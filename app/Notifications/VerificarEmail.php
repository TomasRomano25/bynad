<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * El mail de verificacion de Laravel viene en ingles. Este es el mismo
 * mecanismo con el texto en castellano y el tono de la app.
 */
class VerificarEmail extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('Confirma tu email en Bynad')
            ->greeting('Hola '.($notifiable->name ?: '').'!')
            ->line('Gracias por crear tu cuenta en Bynad. Para empezar a usarla, confirma que este email es tuyo.')
            ->action('Confirmar mi email', $url)
            ->line('El enlace vence en 60 minutos. Si no fuiste vos, podes ignorar este mensaje: sin confirmar, la cuenta no se activa.')
            ->salutation('Bynad');
    }
}

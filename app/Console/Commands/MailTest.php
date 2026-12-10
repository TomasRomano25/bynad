<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class MailTest extends Command
{
    protected $signature = 'mail:test {email : A donde mandar la prueba}';

    protected $description = 'Manda un mail de prueba para verificar que el envio funciona';

    public function handle(): int
    {
        $to = $this->argument('email');

        $this->line('Mailer:  '.config('mail.default'));
        $this->line('Host:    '.(config('mail.mailers.smtp.host') ?: '(no aplica)'));
        $this->line('Puerto:  '.(config('mail.mailers.smtp.port') ?: '(no aplica)'));
        $this->line('Desde:   '.config('mail.from.address').' ('.config('mail.from.name').')');
        $this->newLine();

        if (config('mail.default') === 'log') {
            $this->warn('El mailer es "log": el mail se escribe en storage/logs/laravel.log y no sale a internet.');
            $this->line('Para que salga de verdad hay que configurar MAIL_* en el .env.');
        }

        try {
            Mail::raw(
                "Esto es una prueba de envio de Bynad.\n\n".
                "Si lo estas leyendo en tu bandeja, el correo funciona: ya se pueden mandar\n".
                "confirmaciones de cuenta y recuperaciones de contrasena.\n\n".
                'Enviado el '.now()->format('d/m/Y H:i').".\n",
                fn ($m) => $m->to($to)->subject('Prueba de envio de Bynad')
            );
        } catch (\Throwable $e) {
            $this->error('No se pudo enviar: '.$e->getMessage());
            $this->newLine();
            $this->line('Suele ser: credenciales mal, el puerto bloqueado, o el remitente sin verificar en el proveedor.');

            return self::FAILURE;
        }

        $this->info('Enviado a '.$to.' sin errores.');

        if (config('mail.default') === 'log') {
            $this->line('Revisalo con: tail -n 40 storage/logs/laravel.log');
        } else {
            $this->line('Si no llega, mira la carpeta de spam y el panel del proveedor.');
        }

        return self::SUCCESS;
    }
}

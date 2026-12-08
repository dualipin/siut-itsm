<?php

namespace App\Filament\Pages\Auth;

use App\Mail\PasswordResetMail;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DiogoGPinto\AuthUIEnhancer\Pages\Auth\PasswordReset\AuthUiEnhancerRequestPasswordReset;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Override;
use SensitiveParameter;
use Throwable;

class RequestPasswordReset extends AuthUiEnhancerRequestPasswordReset
{
    #[Override]
    public function getTitle(): string|Htmlable
    {
        return 'Recuperar contraseña';
    }

    #[Override]
    public function getHeading(): string|Htmlable|null
    {
        return '¿Olvidaste tu contraseña?';
    }

    #[Override]
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('curp')
            ->label('CURP')
            ->placeholder('18 caracteres')
            ->prefixIcon('heroicon-m-identification')
            ->required()
            ->maxLength(25)
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes([
                'style' => 'text-transform: uppercase;',
                'autocapitalize' => 'characters',
                'spellcheck' => 'false',
            ]);
    }

    #[Override]
    protected function getRequestFormAction(): Action
    {
        return Action::make('request')
            ->label('Enviar enlace de recuperación')
            ->submit('request');
    }

    #[Override]
    public function loginAction(): Action
    {
        return parent::loginAction()
            ->label('Volver al inicio de sesión');
    }

    #[Override]
    public function request(): void
    {
        try {
            $this->rateLimit(3);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $data = $this->form->getState();
        $curp = mb_strtoupper(trim((string) ($data['curp'] ?? '')));

        $user = User::query()
            ->where('curp', $curp)
            ->first();

        if (! $user) {
            Notification::make()
                ->title('CURP no encontrado')
                ->body('No encontramos ninguna cuenta registrada con ese CURP. Verifica los datos o contacta al sindicato.')
                ->danger()
                ->send();

            return;
        }

        if (! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            Notification::make()
                ->title('Cuenta inactiva')
                ->body('Tu cuenta no se encuentra activa. Contacta al sindicato para recibir asistencia.')
                ->danger()
                ->send();

            return;
        }

        if (blank($user->email)) {
            Notification::make()
                ->title('Sin correo registrado')
                ->body('Tu cuenta no tiene un correo electrónico registrado. Contacta al sindicato para restablecer tu contraseña.')
                ->danger()
                ->send();

            return;
        }

        $brokerName = Filament::getAuthPasswordBroker() ?? (string) config('auth.defaults.passwords', 'users');
        $expireMinutes = (int) config("auth.passwords.{$brokerName}.expire", 60);

        try {
            $status = Password::broker(Filament::getAuthPasswordBroker())->sendResetLink(
                ['email' => $user->email],
                function (CanResetPassword $notifiable, #[SensitiveParameter] string $token) use ($expireMinutes): void {
                    if (! $notifiable instanceof User) {
                        return;
                    }

                    $resetUrl = Filament::getResetPasswordUrl($token, $notifiable);

                    Mail::to($notifiable->email)->send(
                        new PasswordResetMail($notifiable, $resetUrl, $expireMinutes)
                    );

                    if (class_exists(PasswordResetLinkSent::class)) {
                        event(new PasswordResetLinkSent($notifiable));
                    }
                },
            );
        } catch (Throwable $exception) {
            Log::error('Failed to send password reset email.', [
                'user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);

            Notification::make()
                ->title('Error al enviar el correo')
                ->body('No fue posible enviar el correo de recuperación en este momento. Intenta de nuevo más tarde o contacta al sindicato.')
                ->danger()
                ->send();

            return;
        }

        if ($status === Password::RESET_THROTTLED) {
            Notification::make()
                ->title('Demasiadas solicitudes')
                ->body('Ya enviamos un enlace recientemente. Por favor espera un minuto antes de intentarlo de nuevo.')
                ->warning()
                ->send();

            return;
        }

        if ($status !== Password::RESET_LINK_SENT) {
            $this->getFailureNotification($status)?->send();

            return;
        }

        $maskedEmail = self::maskEmail($user->email);

        Notification::make()
            ->title('Enlace de recuperación enviado')
            ->body("Enviamos las instrucciones para restablecer tu contraseña a {$maskedEmail}. Revisa tu bandeja de entrada o carpeta de spam.")
            ->success()
            ->send();

        $this->form->fill();
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);

        if (count($parts) !== 2) {
            return '***';
        }

        [$local, $domain] = $parts;
        $localLength = mb_strlen($local);

        if ($localLength <= 1) {
            $maskedLocal = '*';
        } elseif ($localLength === 2) {
            $maskedLocal = mb_substr($local, 0, 1).'***';
        } else {
            $maskedLocal = mb_substr($local, 0, 2).'***';
        }

        return "{$maskedLocal}@{$domain}";
    }
}

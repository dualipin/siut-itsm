<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\AuditService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DiogoGPinto\AuthUIEnhancer\Pages\Auth\PasswordReset\AuthUiEnhancerResetPassword;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Override;

class ResetPassword extends AuthUiEnhancerResetPassword
{
    #[Override]
    public function getTitle(): string|Htmlable
    {
        return 'Restablecer contraseña';
    }

    #[Override]
    public function getHeading(): string|Htmlable|null
    {
        return 'Restablecer contraseña';
    }

    #[Override]
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Correo electrónico')
            ->disabled()
            ->autofocus();
    }

    #[Override]
    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('Nueva contraseña')
            ->placeholder('Mínimo 8 caracteres')
            ->prefixIcon('heroicon-m-lock-closed')
            ->password()
            ->autocomplete('new-password')
            ->revealable(filament()->arePasswordsRevealable())
            ->required()
            ->rule(PasswordRule::min(8))
            ->same('passwordConfirmation')
            ->validationAttribute('nueva contraseña');
    }

    #[Override]
    protected function getPasswordConfirmationFormComponent(): Component
    {
        return TextInput::make('passwordConfirmation')
            ->label('Confirmar nueva contraseña')
            ->placeholder('Repite tu nueva contraseña')
            ->prefixIcon('heroicon-m-lock-closed')
            ->password()
            ->autocomplete('new-password')
            ->revealable(filament()->arePasswordsRevealable())
            ->required()
            ->dehydrated(false);
    }

    #[Override]
    public function getResetPasswordFormAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Restablecer contraseña')
            ->submit('resetPassword');
    }

    #[Override]
    public function resetPassword(): ?PasswordResetResponse
    {
        try {
            $this->rateLimit(3);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if ($this->isResetPasswordRateLimited($this->email)) {
            return null;
        }

        $data = $this->form->getState();

        $data['email'] = $this->email;
        $data['token'] = $this->token;

        $hasPanelAccess = true;

        $status = Password::broker(Filament::getAuthPasswordBroker())->reset(
            $this->getCredentialsFromFormData($data),
            function (CanResetPassword|Model|Authenticatable $user) use ($data, &$hasPanelAccess): void {
                if (
                    ($user instanceof FilamentUser) &&
                    (! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel()))
                ) {
                    $hasPanelAccess = false;

                    return;
                }

                $user->forceFill([
                    $user->getAuthPasswordName() => Hash::make($data['password']),
                    $user->getRememberTokenName() => Str::random(60),
                ])->save();

                if ($user instanceof User) {
                    AuditService::log('self_reset_password', $user->id, $user->id);
                }

                event(new PasswordReset($user));
            }
        );

        if ($hasPanelAccess === false) {
            $status = Password::INVALID_USER;
        }

        if ($status === Password::PASSWORD_RESET) {
            Notification::make()
                ->title('Contraseña restablecida')
                ->body('Tu contraseña ha sido actualizada. Ya puedes iniciar sesión con tu CURP.')
                ->success()
                ->send();

            return app(PasswordResetResponse::class);
        }

        Notification::make()
            ->title('No se pudo restablecer la contraseña')
            ->body('El enlace de recuperación es inválido o ha expirado. Solicita uno nuevo.')
            ->danger()
            ->send();

        return null;
    }
}

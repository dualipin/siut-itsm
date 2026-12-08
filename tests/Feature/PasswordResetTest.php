<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('portal'));
    RateLimiter::clear('filament-reset-password');
});

test('login page renders the forgot password link', function (): void {
    $this->get(route('filament.portal.auth.login'))
        ->assertOk()
        ->assertSee('¿Olvidaste tu contraseña?')
        ->assertSee(route('filament.portal.auth.password-reset.request'), escape: false);
});

test('active users of any role can request a password reset by curp and see masked email', function (string $roleState): void {
    Mail::fake();
    Event::fake([PasswordResetLinkSent::class]);

    $user = User::factory()->{$roleState}()->active()->create([
        'curp' => 'MELC950515HDFRRN09',
        'email' => 'juan.perez@siut-itsm.edu.mx',
    ]);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => '  melc950515hdfrrn09  ',
        ])
        ->call('request')
        ->assertHasNoFormErrors()
        ->assertNotified('Enlace de recuperación enviado');

    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user): bool {
        return $mail->hasTo($user->email)
            && $mail->user->is($user)
            && str_contains($mail->resetUrl, '/portal/password-reset/reset')
            && $mail->expireMinutes === 60;
    });

    Event::assertDispatched(PasswordResetLinkSent::class, fn (PasswordResetLinkSent $event): bool => $event->user->is($user));

    $this->assertDatabaseHas('password_reset_tokens', [
        'email' => $user->email,
    ]);
})->with([
    'agremiado' => ['agremiado'],
    'lider' => ['lider'],
    'admin' => ['admin'],
]);

test('requesting password reset shows explicit error when curp does not exist', function (): void {
    Mail::fake();

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => 'XXXX000000XXXXXX00',
        ])
        ->call('request')
        ->assertNotified('CURP no encontrado');

    Mail::assertNothingSent();
});

test('requesting password reset blocks inactive accounts', function (): void {
    Mail::fake();

    $inactiveUser = User::factory()->agremiado()->inactive()->create([
        'curp' => 'INAC900101HDFRRN01',
        'email' => 'inactivo@siut-itsm.edu.mx',
    ]);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => $inactiveUser->curp,
        ])
        ->call('request')
        ->assertNotified('Cuenta inactiva');

    Mail::assertNothingSent();
    $this->assertDatabaseMissing('password_reset_tokens', [
        'email' => $inactiveUser->email,
    ]);
});

test('requesting password reset shows error when user has no registered email', function (): void {
    Mail::fake();

    $user = User::factory()->agremiado()->active()->create([
        'curp' => 'NOEM900101HDFRRN02',
        'email' => '',
    ]);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => $user->curp,
        ])
        ->call('request')
        ->assertNotified('Sin correo registrado');

    Mail::assertNothingSent();
});

test('requesting password reset validates required curp', function (): void {
    Mail::fake();

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => '',
        ])
        ->call('request')
        ->assertHasFormErrors(['curp' => 'required']);

    Mail::assertNothingSent();
});

test('requesting password reset handles smtp failures gracefully', function (): void {
    Log::shouldReceive('error')
        ->once()
        ->with('Failed to send password reset email.', Mockery::type('array'));

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP connection refused'));

    $user = User::factory()->agremiado()->active()->create([
        'curp' => 'SMTP900101HDFRRN03',
        'email' => 'smtp.test@siut-itsm.edu.mx',
    ]);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm([
            'curp' => $user->curp,
        ])
        ->call('request')
        ->assertNotified('Error al enviar el correo');
});

test('active user can reset password with a valid token and log in with password longer than 18 chars', function (): void {
    Event::fake([PasswordResetEvent::class]);

    $auditLogger = Mockery::mock();
    $auditLogger->shouldReceive('info')
        ->once()
        ->with('Audit: [self_reset_password]', Mockery::on(function (array $context): bool {
            return $context['action'] === 'self_reset_password'
                && is_int($context['actor_id'])
                && $context['actor_id'] === $context['target_id'];
        }));

    Log::shouldReceive('channel')
        ->with('audit')
        ->once()
        ->andReturn($auditLogger);

    $user = User::factory()->agremiado()->active()->create([
        'curp' => 'RSTP950515HDFRRN09',
        'email' => 'reset.user@siut-itsm.edu.mx',
        'remember_token' => 'initial-remember-token',
    ]);

    $token = Password::broker()->createToken($user);
    $newPassword = 'NuevaContrasenaSegura2026!';

    Livewire::test(ResetPassword::class, [
        'email' => $user->email,
        'token' => $token,
    ])
        ->fillForm([
            'password' => $newPassword,
            'passwordConfirmation' => $newPassword,
        ])
        ->call('resetPassword')
        ->assertHasNoFormErrors()
        ->assertNotified('Contraseña restablecida')
        ->assertRedirect(route('filament.portal.auth.login'));

    $user->refresh();

    expect(Hash::check($newPassword, $user->password))->toBeTrue();
    expect($user->remember_token)->not->toBe('initial-remember-token');

    Event::assertDispatched(PasswordResetEvent::class, fn (PasswordResetEvent $event): bool => $event->user->is($user));

    Livewire::test(Login::class)
        ->fillForm([
            'curp' => $user->curp,
            'password' => $newPassword,
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getUrl());

    $this->assertAuthenticatedAs($user);
});

test('resetting password fails with an invalid token', function (): void {
    $user = User::factory()->agremiado()->active()->create([
        'curp' => 'INVT950515HDFRRN04',
        'email' => 'invalid.token@siut-itsm.edu.mx',
    ]);

    $originalHash = $user->password;

    Livewire::test(ResetPassword::class, [
        'email' => $user->email,
        'token' => 'invalid-token-value',
    ])
        ->fillForm([
            'password' => 'OtraContrasenaValida123',
            'passwordConfirmation' => 'OtraContrasenaValida123',
        ])
        ->call('resetPassword')
        ->assertNotified('No se pudo restablecer la contraseña');

    expect($user->fresh()->password)->toBe($originalHash);
});

test('resetting password validates minimum length and confirmation', function (): void {
    $user = User::factory()->agremiado()->active()->create([
        'email' => 'val.reset@siut-itsm.edu.mx',
    ]);

    $token = Password::broker()->createToken($user);

    Livewire::test(ResetPassword::class, [
        'email' => $user->email,
        'token' => $token,
    ])
        ->fillForm([
            'password' => 'short',
            'passwordConfirmation' => 'different',
        ])
        ->call('resetPassword')
        ->assertHasFormErrors(['password']);
});

test('inactive user cannot complete password reset even with a valid token', function (): void {
    $user = User::factory()->agremiado()->inactive()->create([
        'curp' => 'INAR950515HDFRRN05',
        'email' => 'inactive.reset@siut-itsm.edu.mx',
    ]);

    $originalHash = $user->password;
    $token = Password::broker()->createToken($user);

    Livewire::test(ResetPassword::class, [
        'email' => $user->email,
        'token' => $token,
    ])
        ->fillForm([
            'password' => 'ContrasenaValida2026!',
            'passwordConfirmation' => 'ContrasenaValida2026!',
        ])
        ->call('resetPassword')
        ->assertNotified('No se pudo restablecer la contraseña');

    expect($user->fresh()->password)->toBe($originalHash);
});

test('maskEmail masks local part while keeping domain readable', function (): void {
    expect(RequestPasswordReset::maskEmail('juan.perez@siut-itsm.edu.mx'))->toBe('ju***@siut-itsm.edu.mx');
    expect(RequestPasswordReset::maskEmail('ab@example.com'))->toBe('a***@example.com');
    expect(RequestPasswordReset::maskEmail('a@example.com'))->toBe('*@example.com');
});

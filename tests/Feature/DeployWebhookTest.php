<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

test('deploy webhook returns 403 when token is missing', function () {
    Config::set('app.deploy_secret', 'secret-deploy-token-12345');

    $this->postJson('/api/deploy-webhook')
        ->assertStatus(403);
});

test('deploy webhook returns 403 when token is invalid', function () {
    Config::set('app.deploy_secret', 'secret-deploy-token-12345');

    $this->postJson('/api/deploy-webhook', [], [
        'X-Deploy-Token' => 'invalid-token',
    ])->assertStatus(403);
});

test('deploy webhook runs maintenance sequence and returns json when token is valid', function () {
    Config::set('app.deploy_secret', 'secret-deploy-token-12345');

    $response = $this->postJson('/api/deploy-webhook', [], [
        'X-Deploy-Token' => 'secret-deploy-token-12345',
    ]);

    $response->assertOk()
        ->assertJson([
            'success' => true,
        ])
        ->assertJsonStructure([
            'success',
            'duration_seconds',
            'opcache_reset',
            'results' => [
                'optimize:clear',
                'migrate',
                'optimize',
                'icons:cache',
            ],
        ]);

    expect($response->json('opcache_reset'))->toBeBool();
});

test('deploy webhook isolates command failures and still runs cache regeneration', function () {
    Config::set('app.deploy_secret', 'secret-deploy-token-12345');

    Artisan::shouldReceive('call')
        ->once()
        ->with('optimize:clear', [])
        ->andReturn(0);
    Artisan::shouldReceive('output')
        ->once()
        ->andReturn('Caches cleared.');

    Artisan::shouldReceive('call')
        ->once()
        ->with('migrate', ['--force' => true])
        ->andThrow(new RuntimeException('Simulated migration failure'));

    $response = $this->postJson('/api/deploy-webhook', [], [
        'X-Deploy-Token' => 'secret-deploy-token-12345',
    ]);

    $response->assertStatus(500)
        ->assertJson([
            'success' => false,
            'results' => [
                'optimize:clear' => [
                    'exit_code' => 0,
                ],
                'migrate' => [
                    'exit_code' => 1,
                    'output' => 'Simulated migration failure',
                ],
                'optimize' => [
                    'exit_code' => 0,
                ],
                'icons:cache' => [
                    'exit_code' => 0,
                ],
            ],
        ]);
});

test('fallback route returns json for api, json, and livewire requests and html for web navigation', function () {
    $this->getJson('/ruta-inexistente')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso no encontrado.']);

    $this->get('/api/ruta-inexistente')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso no encontrado.']);

    $this->get('/livewire-inexistente', ['X-Livewire' => 'true'])
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso no encontrado.']);

    $this->withoutVite()
        ->get('/ruta-inexistente')
        ->assertNotFound()
        ->assertSee('Página no encontrada');
});

test('guest cannot access browser maintenance clear fallback route', function () {
    $this->get('/portal/maintenance/clear')
        ->assertRedirect('/portal/login');
});

test('non admin cannot access browser maintenance clear fallback route', function () {
    $user = User::factory()->create([
        'role' => UserRole::Agremiado,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get('/portal/maintenance/clear')
        ->assertStatus(403);
});

test('admin can access browser maintenance clear fallback route and is redirected to portal', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get('/portal/maintenance/clear')
        ->assertRedirect('/portal')
        ->assertSessionHas('status', 'Caché optimizada limpiada correctamente.');
});

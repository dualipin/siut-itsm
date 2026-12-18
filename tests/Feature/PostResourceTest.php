<?php

use App\Enums\PostType;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('portal'));
});

test('admin can create a post with title blur populating slug', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $thumbnail = UploadedFile::fake()->image('posada.jpg', 800, 600);

    Livewire::test(CreatePost::class)
        ->set('data.title', '¡Así vivimos nuestra Posada Sindical SIUTITSM 2026!')
        ->fillForm([
            'type' => PostType::Aviso,
            'content' => '<p>Contenido de la posada sindical.</p>',
            'expires_at' => now()->addMonth()->toDateString(),
            'thumbnail' => $thumbnail,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $this->assertDatabaseHas(Post::class, [
        'title' => '¡Así vivimos nuestra Posada Sindical SIUTITSM 2026!',
        'slug' => 'asi-vivimos-nuestra-posada-sindical-siutitsm-2026',
    ]);
});

test('admin can create a post even when slug is not populated before submit', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $thumbnail = UploadedFile::fake()->image('prueba.jpg', 800, 600);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'type' => PostType::Aviso,
            'title' => 'Publicación de prueba',
            'content' => '<p>Esta es una publicación de prueba.</p>',
            'expires_at' => now()->addMonth()->toDateString(),
            'thumbnail' => $thumbnail,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $this->assertDatabaseHas(Post::class, [
        'title' => 'Publicación de prueba',
        'slug' => 'publicacion-de-prueba',
    ]);
});

test('post generates unique slugs for duplicate and symbol-only titles', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Aviso Importante',
        'slug' => 'aviso-importante',
    ]);

    $thumbnail = UploadedFile::fake()->image('duplicado.jpg', 800, 600);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'type' => PostType::Aviso,
            'title' => 'Aviso Importante',
            'content' => '<p>Segundo aviso con el mismo título.</p>',
            'thumbnail' => $thumbnail,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->assertDatabaseHas(Post::class, [
        'title' => 'Aviso Importante',
        'slug' => 'aviso-importante-1',
    ]);

    $firstSymbolPost = Post::create([
        'author_id' => $admin->id,
        'type' => PostType::Aviso,
        'title' => '!!! *** ---',
        'content' => '<p>Contenido sin caracteres alfanuméricos.</p>',
    ]);

    $secondSymbolPost = Post::create([
        'author_id' => $admin->id,
        'type' => PostType::Aviso,
        'title' => '### ??? ///',
        'content' => '<p>Otro contenido sin caracteres alfanuméricos.</p>',
    ]);

    expect($firstSymbolPost->slug)->toBe('publicacion')
        ->and($secondSymbolPost->slug)->toBe('publicacion-1');
});

test('editing a post preserves its existing slug', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $post = Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Título Original',
        'slug' => 'titulo-original',
    ]);
    $post->addMedia(UploadedFile::fake()->image('thumb.jpg', 800, 600))
        ->toMediaCollection('thumbnail');

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->set('data.title', 'Título Actualizado')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->assertDatabaseHas(Post::class, [
        'id' => $post->id,
        'title' => 'Título Actualizado',
        'slug' => 'titulo-original',
    ]);
});

test('validates required fields when creating a post', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'title' => null,
            'content' => null,
            'thumbnail' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'title' => 'required',
            'content',
            'thumbnail' => 'required',
        ]);

    $this->assertDatabaseCount(Post::class, 0);
});

test('guest is redirected to login and agremiado is forbidden from creating posts', function (): void {
    $this->get(PostResource::getUrl('create'))
        ->assertRedirect(route('filament.portal.auth.login'));

    $agremiado = User::factory()->agremiado()->create();
    $this->actingAs($agremiado);

    Livewire::test(CreatePost::class)
        ->assertForbidden();
});

test('creating a post stores thumbnail and attachments on public disk and serves thumbnail url', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $thumbnail = UploadedFile::fake()->image('portada.jpg', 800, 600);
    $attachment = UploadedFile::fake()->create('convocatoria.pdf', 120, 'application/pdf');

    Livewire::test(CreatePost::class)
        ->fillForm([
            'type' => PostType::Aviso,
            'title' => 'Publicación con medios públicos',
            'content' => '<p>Contenido con portada y adjunto.</p>',
            'thumbnail' => $thumbnail,
            'attachments' => [$attachment],
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $post = Post::query()->where('slug', 'publicacion-con-medios-publicos')->firstOrFail();
    $thumbnailMedia = $post->getFirstMedia('thumbnail');
    $attachmentMedia = $post->getFirstMedia('attachments');

    expect($thumbnailMedia)->not->toBeNull()
        ->and($thumbnailMedia->disk)->toBe('public')
        ->and($thumbnailMedia->conversions_disk)->toBe('public')
        ->and($attachmentMedia)->not->toBeNull()
        ->and($attachmentMedia->disk)->toBe('public')
        ->and($attachmentMedia->conversions_disk)->toBe('public');

    Storage::disk('public')->assertExists($thumbnailMedia->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($attachmentMedia->getPathRelativeToRoot());
    Storage::disk('local')->assertMissing($thumbnailMedia->getPathRelativeToRoot());
    Storage::disk('local')->assertMissing($attachmentMedia->getPathRelativeToRoot());

    $thumbnailPath = parse_url($post->thumbnail_url, PHP_URL_PATH);
    expect($thumbnailPath)->toStartWith('/storage/');

    $this->get($thumbnailPath)->assertOk();
});

test('posts table and edit page work with public thumbnail and attachments', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $post = Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Publicación visible en tabla',
        'slug' => 'publicacion-visible-en-tabla',
    ]);
    $post->addMedia(UploadedFile::fake()->image('miniatura.jpg', 640, 480))
        ->toMediaCollection('thumbnail');
    $post->addMedia(UploadedFile::fake()->create('anexo.pdf', 80, 'application/pdf'))
        ->toMediaCollection('attachments');

    Livewire::test(ListPosts::class)
        ->assertCanSeeTableRecords([$post]);

    $thumbnailPath = parse_url($post->fresh()->thumbnail_url, PHP_URL_PATH);
    $this->get($thumbnailPath)->assertOk();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertOk();
});

test('migration moves post media from local disk to public disk without touching private user media', function (): void {
    $admin = User::factory()->admin()->create();
    $post = Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Publicación con medios en disco local',
        'slug' => 'publicacion-con-medios-en-disco-local',
    ]);

    $thumbnailMedia = $post->addMedia(UploadedFile::fake()->image('legacy-thumb.jpg', 800, 600))
        ->toMediaCollection('thumbnail', 'local');
    $attachmentMedia = $post->addMedia(UploadedFile::fake()->create('legacy-doc.pdf', 100, 'application/pdf'))
        ->toMediaCollection('attachments', 'local');

    $user = User::factory()->agremiado()->create();
    $privateUserMedia = $user->addMedia(UploadedFile::fake()->image('ine-back.jpg', 600, 400))
        ->toMediaCollection(User::INE_BACK_COLLECTION, 'local');

    $thumbnailPath = parse_url($post->fresh()->thumbnail_url, PHP_URL_PATH);
    $this->withoutVite()
        ->get($thumbnailPath)
        ->assertNotFound();

    $migration = require database_path('migrations/2026_12_18_173211_migrate_post_media_from_local_to_public_disk.php');
    $migration->up();

    $thumbnailMedia->refresh();
    $attachmentMedia->refresh();
    $privateUserMedia->refresh();

    expect($thumbnailMedia->disk)->toBe('public')
        ->and($thumbnailMedia->conversions_disk)->toBe('public')
        ->and($attachmentMedia->disk)->toBe('public')
        ->and($attachmentMedia->conversions_disk)->toBe('public')
        ->and($privateUserMedia->disk)->toBe('local');

    Storage::disk('public')->assertExists($thumbnailMedia->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($attachmentMedia->getPathRelativeToRoot());
    Storage::disk('local')->assertMissing($thumbnailMedia->getPathRelativeToRoot());
    Storage::disk('local')->assertMissing($attachmentMedia->getPathRelativeToRoot());

    Storage::disk('local')->assertExists($privateUserMedia->getPathRelativeToRoot());
    Storage::disk('public')->assertMissing($privateUserMedia->getPathRelativeToRoot());

    $this->get($thumbnailPath)->assertOk();
});

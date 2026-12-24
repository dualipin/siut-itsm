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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('portal'));
});

test('admin can create a post without slug', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $thumbnail = UploadedFile::fake()->image('posada.jpg', 800, 600);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'type' => PostType::Aviso,
            'title' => '¡Así vivimos nuestra Posada Sindical SIUTITSM 2026!',
            'content' => '<p>Contenido de la posada sindical.</p>',
            'expires_at' => today()->addMonth()->toDateString(),
            'thumbnail' => $thumbnail,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $this->assertDatabaseHas(Post::class, [
        'title' => '¡Así vivimos nuestra Posada Sindical SIUTITSM 2026!',
        'slug' => null,
    ]);
});

test('admin can edit a post even when expires_at is in the past or today', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $post = Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Aviso con fecha vencida',
        'expires_at' => today()->subDays(5),
    ]);
    $post->addMedia(UploadedFile::fake()->image('thumb.jpg', 800, 600))
        ->toMediaCollection('thumbnail');

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->set('data.title', 'Aviso vencido actualizado')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->assertDatabaseHas(Post::class, [
        'id' => $post->id,
        'title' => 'Aviso vencido actualizado',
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

    $post = Post::query()->where('title', 'Publicación con medios públicos')->firstOrFail();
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
        ->assertOk()
        ->tap(function ($test): void {
            $form = $test->instance()->form;
            $thumbnailField = $form->getFlatFields()['thumbnail'];
            $attachmentsField = $form->getFlatFields()['attachments'];

            $thumbnailFiles = $thumbnailField->getUploadedFiles();
            $attachmentFiles = $attachmentsField->getUploadedFiles();

            expect($thumbnailFiles)->toHaveCount(1)
                ->and(collect($thumbnailFiles)->first()['url'])->toStartWith('/storage/')
                ->and($attachmentFiles)->toHaveCount(1)
                ->and(collect($attachmentFiles)->first()['url'])->toStartWith('/storage/');
        });
});

test('migration moves post media from local disk to public disk without touching private user media', function (): void {
    $admin = User::factory()->admin()->create();
    $post = Post::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Publicación con medios en disco local',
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

test('posts table drops legacy thumbnail column and upload config matches 20mb limits', function (): void {
    $post = Post::factory()->create();

    expect(Schema::hasColumn('posts', 'thumbnail'))->toBeFalse()
        ->and($post->thumbnail_url)->toBe(asset('assets/images/about_2-min.jpg'))
        ->and(config('livewire.temporary_file_upload.rules'))->toBe(['required', 'file', 'max:20480'])
        ->and(config('media-library.max_file_size'))->toBe(20 * 1024 * 1024);
});

test('post form rejects svg thumbnail, disables rich editor attachments, and configures thumbnail resize', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $svg = UploadedFile::fake()->create('vector.svg', 10, 'image/svg+xml');

    Livewire::test(CreatePost::class)
        ->fillForm([
            'type' => PostType::Aviso,
            'title' => 'Publicación con SVG inválido',
            'content' => '<p>Contenido de prueba.</p>',
            'thumbnail' => $svg,
        ])
        ->call('create')
        ->assertHasFormErrors(['thumbnail'])
        ->tap(function ($test): void {
            $fields = $test->instance()->form->getFlatFields();
            $contentField = $fields['content'];
            $thumbnailField = $fields['thumbnail'];

            expect($contentField->hasFileAttachments())->toBeFalse()
                ->and($thumbnailField->getAutomaticallyResizeImagesMode())->toBe('contain')
                ->and($thumbnailField->getAutomaticallyResizeImagesWidth())->toBe('1600')
                ->and($thumbnailField->shouldAutomaticallyUpscaleImagesWhenResizing())->toBeFalse();
        });
});

test('post resource eager loads media and author to avoid n+1 in table', function (): void {
    $eagerLoads = PostResource::getEloquentQuery()->getEagerLoads();

    expect($eagerLoads)->toHaveKeys(['media', 'author']);
});

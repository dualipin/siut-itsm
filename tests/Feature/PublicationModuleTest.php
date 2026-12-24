<?php

use App\Enums\PostType;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

test('public index page renders successfully', function () {
    $post = Post::factory()->create([
        'type' => PostType::Noticia,
        'title' => 'Noticia de Prueba Sindical',
    ]);

    $response = $this->get('/publicaciones');

    $response->assertStatus(200);
    $response->assertSee('Publicaciones Sindicales');
    $response->assertSee('Noticia de Prueba Sindical');
});

test('each post type public page renders successfully with 200 ok', function (PostType $type) {
    $author = User::factory()->create(['name' => 'Autor Sindical']);
    $post = Post::factory()->create([
        'author_id' => $author->id,
        'type' => $type,
        'title' => 'Publicación Especial de '.$type->getLabel(),
        'content' => 'Contenido detallado para '.$type->getLabel(),
    ]);

    $response = $this->get('/publicaciones/'.$type->getSlug());

    $response->assertStatus(200);
    $response->assertSee($type->getPluralLabel());
    $response->assertSee('Publicación Especial de '.$type->getLabel());
})->with([
    'noticias' => PostType::Noticia,
    'avisos' => PostType::Aviso,
    'gestiones' => PostType::Gestion,
    'contratos' => PostType::Contratos,
    'formatos' => PostType::Formato,
    'acervo' => PostType::Acervo,
]);

test('search filter works on publications page', function () {
    $uniquePost = Post::factory()->create([
        'type' => PostType::Aviso,
        'title' => 'Convocatoria Extraordinaria 2026',
        'content' => 'Se convoca a todos los agremiados al salón sindical.',
    ]);

    $otherPost = Post::factory()->create([
        'type' => PostType::Aviso,
        'title' => 'Aviso ordinario semanal',
        'content' => 'Información de rutina.',
    ]);

    $response = $this->get('/publicaciones?search=Convocatoria+Extraordinaria');

    $response->assertStatus(200);
    $response->assertSee('Convocatoria Extraordinaria 2026');
    $response->assertDontSee('Aviso ordinario semanal');
});

test('publication detail page renders correctly', function () {
    $author = User::factory()->create(['name' => 'Secretario General']);
    $post = Post::factory()->create([
        'author_id' => $author->id,
        'type' => PostType::Gestion,
        'title' => 'Firma del Nuevo Convenio 2026',
        'content' => '<p>Se logró un acuerdo histórico para todos los trabajadores.</p>',
    ]);

    $response = $this->get('/publicaciones/gestiones/'.$post->id);

    $response->assertStatus(200);
    $response->assertSee('Firma del Nuevo Convenio 2026');
    $response->assertSee('Se logró un acuerdo histórico');
    $response->assertSee('Secretario General');
    $response->assertSee('Gestiones');
});

test('publication detail page returns 404 for wrong type or expired post', function () {
    $noticia = Post::factory()->create([
        'type' => PostType::Noticia,
        'expires_at' => null,
    ]);

    $expiredAviso = Post::factory()->create([
        'type' => PostType::Aviso,
        'expires_at' => today()->subDay(),
    ]);

    $this->get('/publicaciones/avisos/'.$noticia->id)->assertNotFound();
    $this->get('/publicaciones/avisos/'.$expiredAviso->id)->assertNotFound();
});

test('publication detail page sanitizes dangerous html in content', function () {
    $post = Post::factory()->create([
        'type' => PostType::Noticia,
        'title' => 'Comunicado Sanitizado',
        'content' => '<p>Texto seguro</p><script>alert("xss")</script>',
    ]);

    $response = $this->get('/publicaciones/noticias/'.$post->id);

    $response->assertOk();
    $response->assertSee('Texto seguro');
    $response->assertDontSee('<script>alert("xss")</script>', false);
});

test('invalid post type slug returns 404', function () {
    $response = $this->get('/publicaciones/tipo-inexistente');

    $response->assertStatus(404);
});

test('guest can download post attachment', function () {
    $post = Post::factory()->create([
        'type' => PostType::Formato,
        'title' => 'Solicitud de Préstamo Formato PDF',
    ]);

    $file = UploadedFile::fake()->create('formato-prestamo.pdf', 150, 'application/pdf');
    $media = $post->addMedia($file)->toMediaCollection('attachments');

    $response = $this->get('/publicaciones/adjuntos/'.$media->id);

    $response->assertStatus(200);
    $response->assertDownload('formato-prestamo.pdf');
});

test('guest cannot download thumbnail, expired post attachment, or missing file', function () {
    $post = Post::factory()->create([
        'type' => PostType::Formato,
        'expires_at' => null,
    ]);

    $thumbnail = $post->addMedia(UploadedFile::fake()->image('portada.jpg', 800, 600))
        ->toMediaCollection('thumbnail');

    $expiredPost = Post::factory()->create([
        'type' => PostType::Aviso,
        'expires_at' => today()->subDay(),
    ]);

    $expiredAttachment = $expiredPost->addMedia(UploadedFile::fake()->create('expirado.pdf', 50, 'application/pdf'))
        ->toMediaCollection('attachments');

    $this->get('/publicaciones/adjuntos/'.$thumbnail->id)->assertNotFound();
    $this->get('/publicaciones/adjuntos/'.$expiredAttachment->id)->assertNotFound();
});

test('navbar and footer include valid links to publications', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
    $response->assertSee('/publicaciones/noticias');
    $response->assertSee('/publicaciones/avisos');
    $response->assertSee('/publicaciones/gestiones');
    $response->assertSee('/publicaciones/contratos');
    $response->assertSee('/publicaciones/formatos');
    $response->assertSee('/publicaciones/acervo');
    $response->assertSee('/transparencia/normativos');
});

test('legacy redirects point to new publication routes', function () {
    $this->get('/sindicato/recursos/formatos')
        ->assertRedirect('/publicaciones/formatos');

    $this->get('/sindicato/recursos/biblioteca')
        ->assertRedirect('/publicaciones/acervo');
});

test('publication with only image attachments renders unified gallery and hides documents section', function () {
    $post = Post::factory()->create([
        'type' => PostType::Noticia,
        'title' => 'Galería Fotográfica del Evento',
    ]);

    $firstImage = $post->addMedia(UploadedFile::fake()->image('foto-uno.jpg', 800, 1200))
        ->toMediaCollection('attachments');
    $secondImage = $post->addMedia(UploadedFile::fake()->image('foto-dos.png', 1200, 800))
        ->toMediaCollection('attachments');

    $response = $this->get('/publicaciones/noticias/'.$post->id);

    $response->assertStatus(200);
    $response->assertSee('data-media-gallery', false);
    $response->assertDontSee('data-vue="publications/media-gallery"', false);
    $response->assertSee('Galería Multimedia');
    $response->assertSee('foto-uno.jpg');
    $response->assertSee('foto-dos.png');
    $response->assertSee($firstImage->getUrl(), false);
    $response->assertSee($secondImage->getUrl(), false);
    $response->assertSee(route('publications.attachment.download', $firstImage->id), false);
    $response->assertDontSee('Archivos Adjuntos y Documentación');
});

test('publication with only video attachments renders video gallery and hides documents section', function () {
    $post = Post::factory()->create([
        'type' => PostType::Aviso,
        'title' => 'Video Informativo Sindical',
    ]);

    $video = $post->addMedia(UploadedFile::fake()->create('mensaje-corto.mp4', 512, 'video/mp4'))
        ->toMediaCollection('attachments');

    $response = $this->get('/publicaciones/avisos/'.$post->id);

    $response->assertStatus(200);
    $response->assertSee('data-media-gallery', false);
    $response->assertDontSee('data-vue="publications/media-gallery"', false);
    $response->assertSee('<video', false);
    $response->assertSee($video->getUrl().'#t=0.001', false);
    $response->assertSee(route('publications.attachment.download', $video->id), false);
    $response->assertDontSee('Archivos Adjuntos y Documentación');
});

test('publication of any type separates multimedia gallery from document attachments and preserves order', function (PostType $type) {
    $post = Post::factory()->create([
        'type' => $type,
        'title' => 'Publicación Mixta '.$type->getLabel(),
    ]);

    $image = $post->addMedia(UploadedFile::fake()->image('primera.webp', 900, 1200))
        ->toMediaCollection('attachments');
    $pdf = $post->addMedia(UploadedFile::fake()->create('documento-oficial.pdf', 200, 'application/pdf'))
        ->toMediaCollection('attachments');
    $video = $post->addMedia(UploadedFile::fake()->create('clip-segundo.webm', 400, 'video/webm'))
        ->toMediaCollection('attachments');

    $response = $this->get('/publicaciones/'.$type->getSlug().'/'.$post->id);

    $response->assertStatus(200);
    $response->assertSee('data-media-gallery', false);
    $response->assertDontSee('data-vue="publications/media-gallery"', false);
    $response->assertSee('Galería Multimedia');
    $response->assertSee('Archivos Adjuntos y Documentación');
    $response->assertSeeInOrder([
        $image->getUrl(),
        $video->getUrl(),
        'Archivos Adjuntos y Documentación',
        'documento-oficial.pdf',
    ], false);

    $this->get('/publicaciones/adjuntos/'.$image->id)
        ->assertStatus(200)
        ->assertDownload('primera.webp');

    $this->get('/publicaciones/adjuntos/'.$video->id)
        ->assertStatus(200)
        ->assertDownload('clip-segundo.webm');
})->with([
    'noticia' => PostType::Noticia,
    'aviso' => PostType::Aviso,
    'gestion' => PostType::Gestion,
    'acervo' => PostType::Acervo,
]);

test('publication with only pdf attachment does not render multimedia gallery', function () {
    $post = Post::factory()->create([
        'type' => PostType::Contratos,
        'title' => 'Contrato Colectivo PDF',
    ]);

    $post->addMedia(UploadedFile::fake()->create('contrato-2026.pdf', 300, 'application/pdf'))
        ->toMediaCollection('attachments');

    $response = $this->get('/publicaciones/contratos/'.$post->id);

    $response->assertStatus(200);
    $response->assertDontSee('data-media-gallery', false);
    $response->assertDontSee('data-vue="publications/media-gallery"', false);
    $response->assertDontSee('Galería Multimedia');
    $response->assertSee('Archivos Adjuntos y Documentación');
    $response->assertSee('contrato-2026.pdf');
});

test('publication excerpts decode html entities cleanly in listing and home carousel', function () {
    Post::query()->delete();

    Post::factory()->create([
        'type' => PostType::Noticia,
        'title' => 'Aviso con entidades HTML',
        'content' => '<p>Reuni&oacute;n&nbsp;sindical&nbsp;pr&oacute;xima.</p>',
        'expires_at' => null,
    ]);

    $indexResponse = $this->get('/publicaciones');
    $indexResponse->assertOk()
        ->assertSee('Reunión sindical próxima.')
        ->assertDontSee('&oacute;', false)
        ->assertDontSee('&nbsp;', false);

    $homeResponse = $this->get('/');
    $homeResponse->assertOk()
        ->assertSee('Reunión sindical próxima.')
        ->assertDontSee('&oacute;', false)
        ->assertDontSee('&nbsp;', false);
});

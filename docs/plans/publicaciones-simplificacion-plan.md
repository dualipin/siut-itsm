# Plan: Simplificación del Módulo de Publicaciones y Unificación de Galería Multimedia

Fecha: 2026-12-24  
Referencia: [publicaciones-auditoria-deuda-tecnica.md](../publicaciones-auditoria-deuda-tecnica.md)

---

## 1. Objetivo y Alcance

Simplificar y sanear el módulo de publicaciones eliminando la galería multimedia triplicada, retirando el concepto de `slug`, borrando las rutas redundantes y corrigiendo los bugs, riesgos de seguridad y fricciones de subida documentados en la auditoría técnica.

---

## 2. Decisiones de Diseño (D1–D10)

| ID | Decisión | Justificación |
| --- | --- | --- |
| D1 | Galería multimedia única (`x-post-media-gallery`) en Blade puro con utilidades Tailwind, SVG inline y lightbox nativo `<dialog>` | Reemplaza las 3 implementaciones actuales (`media-gallery.vue`, fallback en `show.blade.php` y galería Alpine en `announcement-modal.blade.php`). Al usar solo Tailwind puro (cero clases DaisyUI) y JS vanilla idempotente (`window.__siutMediaGalleryInit`), funciona tanto en Landing sin Alpine como en modales Livewire/Filament sin Vue, cumpliendo las fronteras de diseño. |
| D2 | Simplificación funcional de la galería (YAGNI) | Se eliminan los filtros cliente (`Todos / Imágenes / Videos`) y el cálculo de duración con `loadedmetadata`. Se conservan columnas masonry (`variant="landing"` 1/2/3 col., `variant="compact"` 1/2 col.), imágenes, videos (`#t=0.001`), visor `<dialog>` con navegación anterior/siguiente y descarga directa. En `AgremiadoAnnouncementsWidget`, se memoriza `partitionForPost()` por ID de post para no calcularlo dos veces (`modalContent` y `modalWidth`). |
| D3 | Eliminación del `slug` y URL por ID (`GET /publicaciones/{type}/{post}`) | El alcance del portal es interno para trabajadores del instituto. Se conserva `{type}` para mantener breadcrumbs y contexto de categoría, validando `$post->type === $postType` (404 si no coincide) y usando `whereNumber('post')`. Se elimina `slug` de `PostForm` (junto con `live(onBlur: true)` en `title`), `Post::$fillable`, `Post::booted()`, `Post::generateUniqueSlug()` y `PostFactory`. |
| D4 | Migración Expand & Contract para `posts.slug` y `posts.thumbnail` | En producción con despliegue FTP no atómico está prohibido eliminar columnas directamente. **Fase A (este plan)**: migración reversible que elimina `posts_slug_unique` y vuelve `slug` `nullable()`, retirando `'thumbnail'` de `Post::$fillable` y `PostFactory`. **Fase B (despliegue posterior)**: `dropColumn(['slug', 'thumbnail'])` tras validar Fase A en producción. |
| D5 | Eliminación de rutas redundantes y corrección del footer | Se eliminan las 6 rutas closure sin uso en `routes/landing.php:70-75`. Se añade `PostType::slugs(): array` para validar `{type}` con `whereIn('type', PostType::slugs())`. Se mantienen los 2 redirects legacy (`/sindicato/recursos/formatos` y `/sindicato/recursos/biblioteca`). Se corrigen los 3 enlaces rotos en `footer.blade.php:63-68`. |
| D6 | Sanitización XSS unificada en `Post::renderedContent()` | Centraliza `Str::sanitizeHtml()` (y conversión de saltos de párrafo en texto plano) para `show.blade.php` y `announcement-modal.blade.php`, cerrando la salida sin sanitizar `{!! $post->content !!}` en `show.blade.php`. |
| D7 | Vigencia/expiración única y corrección de `expires_at` al editar | Criterio único: vigente durante todo el día de `expires_at`, expirado a partir de `today()` superado (`lt(today())`). Se unifica `Post::isExpired()`, `LandingHomeCarousel` (`Post::active()`), `PublicationController::show()` (404 si expiró) y `PostForm` (`minDate(today())` solo en `create`). |
| D8 | Cotas de subida en `PostForm` alineadas con Spatie (10 MB) | Alinea `thumbnail` y `attachments` a `maxSize(10240)`, añade `maxFiles(15)`, `maxParallelUploads(2)` y `acceptedFileTypes(...)` explícito en `attachments`, evitando desfase con `config/media-library.php` y contención de `SESSION_DRIVER=database`. |
| D9 | Limpieza de fallback externo, N+1, descargas y `/storage/{path}` sin sesión | Reemplaza URLs externas de `img.daisyui.com` por `asset('assets/images/about_2-min.jpg')`. Agrega `->with('media')` en `LandingHomeCarousel` y `$relatedPosts`. Endurece `downloadAttachment()` validando `collection_name === 'attachments'`, `! $post->isExpired()` e `is_file(...)`. Excluye cookies/sesión/CSRF en `GET /storage/{path}`. |
| D10 | Visibilidad de errores WAF/Apache y exclusiones | Agrega `ErrorDocument 403 default` y `ErrorDocument 406 default` en `public/.htaccess` para no disfrazar bloqueos de Apache/ModSecurity como `404` HTML del landing. Quedan **fuera de alcance**: refactor de `/api/deploy-webhook`, `registerMediaConversions()` síncronas en hosting compartido, y Fase B de drop físico de columnas. |

---

## 3. Fases de Ejecución

### Fase 1 — Migración (Fase A), Modelo y Enum
- **Nueva migración** `database/migrations/YYYY_MM_DD_HHMMSS_make_slug_nullable_on_posts_table.php` (generada con `php artisan make:migration`):
  - `up()`: eliminar índice único `posts_slug_unique` y modificar `slug` a `nullable()`.
  - `down()`: rellenar registros con `slug` nulo como `publicacion-{id}` antes de restaurar `NOT NULL` y `unique`.
- `app/Enums/PostType.php`: agregar `public static function slugs(): array`.
- `app/Models/Post.php`:
  - Quitar `'slug'` y `'thumbnail'` de `$fillable`.
  - Eliminar `booted()` y `generateUniqueSlug()`.
  - Corregir `isExpired()` a `$this->expires_at !== null && $this->expires_at->lt(today())`.
  - Agregar `renderedContent(): string` con sanitización `Str::sanitizeHtml()` y soporte para texto plano.
  - Reemplazar URL externa `img.daisyui.com` en `getThumbnailUrlAttribute()` por `asset('assets/images/about_2-min.jpg')`.
- `database/factories/PostFactory.php`: eliminar `'slug'` y `'thumbnail'` de `definition()`.

### Fase 2 — Rutas, Controlador, Carousel, `/storage` y `.htaccess`
- `routes/landing.php`:
  - Eliminar las 6 rutas closure redundantes (`publications.noticias`, `publications.avisos`, `publications.gestiones`, `publications.contratos`, `publications.formatos`, `publications.acervo`).
  - Aplicar `->whereIn('type', PostType::slugs())` a `publications.type`.
  - Cambiar `publications.show` a `GET /publicaciones/{type}/{post}` con `->whereIn('type', PostType::slugs())->whereNumber('post')`.
- `app/Http/Controllers/PublicationController.php`:
  - Actualizar `show(Request $request, string $type, Post $post)`: validar `$post->type === $postType` y `! $post->isExpired()` (si no, `abort(404)`), cargar `['author', 'media']`, y agregar `->with('media')` en `$relatedPosts`.
  - Endurecer `downloadAttachment()`: validar `$media->collection_name === 'attachments'`, `! $post->isExpired()` y `is_file($media->getPath())` antes de `response()->download(...)`.
- `app/View/Components/LandingHomeCarousel.php`: reemplazar consulta manual por `Post::query()->active()->with('media')->latest()->limit(5)->get()`.
- `routes/web.php`: añadir `->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])` en `GET /storage/{path}`.
- `public/.htaccess`: agregar `ErrorDocument 403 default` y `ErrorDocument 406 default`.

### Fase 3 — Panel Filament (`PostForm` y `AgremiadoAnnouncementsWidget`)
- `app/Filament/Resources/Posts/Schemas/PostForm.php`:
  - Quitar `->live(onBlur: true)` y `->afterStateUpdated(...)` de `title`.
  - Eliminar el campo `slug`.
  - Cambiar `expires_at` a `->minDate(fn (string $operation): ?Carbon => $operation === 'create' ? today() : null)`.
  - En `thumbnail`: agregar `->maxSize(10240)`.
  - En `attachments`: agregar `->maxSize(10240)`, `->maxFiles(15)`, `->maxParallelUploads(2)` y `->acceptedFileTypes([...])` (imágenes JPG/PNG/WebP/GIF/AVIF, videos MP4/WebM/MOV/OGV y documentos PDF/Word/Excel/PowerPoint/ZIP).
- `app/Filament/Widgets/AgremiadoAnnouncementsWidget.php`: memorizar el resultado de `PostAttachmentGalleryService::partitionForPost($post)` en `$resolvedPartitions` indexado por ID de post.

### Fase 4 — Galería Multimedia Unificada, Vistas y Limpieza de Vue Island
- **Nuevo componente** `resources/views/components/post-media-gallery.blade.php`:
  - Props: `items` (`array`), `variant` (`'landing' | 'compact'`), `title` (`string`).
  - Solo utilidades puras de Tailwind CSS (sin DaisyUI), iconos SVG inline y visor lightbox `<dialog>` nativo con JS vanilla idempotente (`window.__siutMediaGalleryInit`).
- **Eliminar** `resources/js/components/publications/media-gallery.vue`.
- `resources/views/landing/publications/show.blade.php`:
  - Reemplazar `{!! $post->content !!}` por `{!! $post->renderedContent() !!}`.
  - Reemplazar `<x-island component="publications/media-gallery">...</x-island>` por `<x-post-media-gallery :items="$galleryItems" variant="landing" />`.
  - Actualizar enlaces de publicaciones relacionadas a `['type' => $related->type_slug, 'post' => $related]`.
- `resources/views/filament/widgets/partials/announcement-modal.blade.php`:
  - Usar `{!! $post->renderedContent() !!}`.
  - Reemplazar todo el bloque Alpine de galería + lightbox por `<x-post-media-gallery :items="$galleryItems" variant="compact" />`.
- `resources/views/landing/publications/index.blade.php` y `resources/views/landing/components/home-carousel.blade.php`:
  - Actualizar llamadas a `route('publications.show', ...)` usando `'post' => $post`.
  - Reemplazar imagen externa de `img.daisyui.com` en `home-carousel.blade.php` por `asset('assets/images/about_2-min.jpg')`.
- `resources/views/landing/components/footer.blade.php`:
  - Corregir enlaces rápidos rotos: `/gestiones` -> `route('publications.type', 'gestiones')`, `/avisos` -> `route('publications.type', 'noticias')`, `/transparencia` -> `route('transparency.normatives')`.

### Fase 5 — Pruebas y Verificación
- Actualizar `tests/Feature/PostResourceTest.php` (eliminar pruebas de `slug`, agregar pruebas de creación sin `slug`, edición de post vencido o que vence hoy, y cotas de tamaño/tipo).
- Actualizar `tests/Feature/PublicationModuleTest.php` (URLs por ID `/publicaciones/{type}/{id}`, 404 para tipo incorrecto y post expirado, sanitización XSS de `<script>`, renderizado sin `data-vue="publications/media-gallery"`, descarga validando colección `attachments` y archivo faltante).
- Actualizar `tests/Feature/PostFactoryAndSeederTest.php` (retirar aserción de `$post->slug` y probar `isExpired()` con `today()` -> `false` y `subDay()` -> `true`).
- Verificar `tests/Feature/AgremiadoAnnouncementsWidgetTest.php` y `tests/Unit/PostAttachmentGalleryServiceTest.php`.
- Comandos finales de verificación al ejecutar la implementación:
  - `php artisan test --compact tests/Feature/PostResourceTest.php tests/Feature/PublicationModuleTest.php tests/Feature/PostFactoryAndSeederTest.php tests/Feature/AgremiadoAnnouncementsWidgetTest.php tests/Unit/PostAttachmentGalleryServiceTest.php`
  - `vendor/bin/pint --dirty --format agent`
  - `npm run build`

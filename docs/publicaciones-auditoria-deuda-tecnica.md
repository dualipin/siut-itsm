# Auditoría de Deuda Técnica y Complejidad en el Módulo de Publicaciones

Fecha de análisis: 2026-12-24  
Estado: Solo diagnóstico (sin cambios aplicados en código, configuración ni rutas).

---

## 1. Alcance Auditado

Se revisaron los componentes del módulo de publicaciones y las piezas de infraestructura que intervienen en la creación, edición, subida de archivos y consulta pública:

- **Modelo, enums y autorización**:
  - `app/Models/Post.php`
  - `app/Enums/PostType.php`
  - `app/Enums/PostAttachmentKind.php`
  - `app/Policies/PostPolicy.php`
- **Panel Filament**:
  - `app/Filament/Resources/Posts/PostResource.php`
  - `app/Filament/Resources/Posts/Schemas/PostForm.php`
  - `app/Filament/Resources/Posts/Tables/PostsTable.php`
  - `app/Filament/Resources/Posts/Pages/CreatePost.php`
  - `app/Filament/Resources/Posts/Pages/EditPost.php`
  - `app/Filament/Resources/Posts/Pages/ListPosts.php`
  - `app/Filament/Widgets/AgremiadoAnnouncementsWidget.php`
  - `resources/views/filament/widgets/agremiado-announcements-widget.blade.php`
  - `resources/views/filament/widgets/partials/announcement-modal.blade.php`
- **Portal público y galería**:
  - `app/Http/Controllers/PublicationController.php`
  - `app/Services/PostAttachmentGalleryService.php`
  - `app/View/Components/LandingHomeCarousel.php`
  - `resources/views/landing/publications/index.blade.php`
  - `resources/views/landing/publications/show.blade.php`
  - `resources/views/landing/components/home-carousel.blade.php`
  - `resources/views/landing/components/footer.blade.php`
  - `resources/js/components/publications/media-gallery.vue`
  - `routes/landing.php`
- **Datos y pruebas**:
  - `database/migrations/2026_08_28_203537_create_posts_table.php`
  - `database/migrations/2026_12_18_173211_migrate_post_media_from_local_to_public_disk.php`
  - `database/factories/PostFactory.php`
  - `database/seeders/PostSeeder.php`
  - `tests/Feature/PostResourceTest.php`
  - `tests/Feature/PublicationModuleTest.php`
- **Infraestructura, Livewire y despliegue**:
  - `app/Providers/AppServiceProvider.php`
  - `bootstrap/app.php`
  - `routes/web.php`
  - `public/.htaccess`
  - `config/media-library.php`
  - `config/filesystems.php`
  - `config/session.php`

---

## 2. Complejidad Excesiva y Duplicación Sin Razón Aparente

### 2.1 Galería multimedia y lightbox triplicados (~590 líneas)
La misma lógica de galería masonry y visor ampliado existe tres veces con tecnologías distintas:

1. `resources/js/components/publications/media-gallery.vue` (429 líneas): componente Vue con filtros (`Todos`, `Imágenes`, `Videos`), cálculo de duración de video y lightbox nativo `<dialog>`.
2. `resources/views/landing/publications/show.blade.php:80-124` (45 líneas): galería HTML estática duplicada como fallback dentro de `<x-island>`.
3. `resources/views/filament/widgets/partials/announcement-modal.blade.php:31-145` (115 líneas): tercera implementación de galería + lightbox modal escrita en Alpine.js para el dashboard del agremiado.

Adicionalmente, `app/Filament/Widgets/AgremiadoAnnouncementsWidget.php:58-74` invoca `PostAttachmentGalleryService::partitionForPost($post)` dos veces por cada apertura de modal (`modalContent()` y `modalWidth()`) sin memorizar el resultado.

### 2.2 Generación de `slug` duplicada en dos capas con `live(onBlur: true)` innecesario
- En `app/Filament/Resources/Posts/Schemas/PostForm.php:29-42`, `title` tiene `->live(onBlur: true)` y ejecuta `Post::generateUniqueSlug($state)` en el servidor al perder foco, únicamente para mostrar un preview en el campo `slug` que es `->disabled()` y que además requirió el parche `->dehydrated(fn (string $operation): bool => $operation === 'create')`.
- En `app/Models/Post.php:38-78`, el evento `static::creating(...)` ya garantiza la generación y unicidad del `slug` en servidor aunque el campo llegue vacío.
- Consecuencias prácticas:
  - En `EditPost`, `->live(onBlur: true)` sigue disparando peticiones `POST /livewire-.../update` cada vez que se sale de `title`, aunque el callback no hace nada fuera de `create`.
  - En `CreatePost`, cada blur de `title` obliga a Livewire a hidratar todos los `TemporaryUploadedFile` ya adjuntados (llamando a `tmpfile()` por archivo) y re-renderizar el formulario completo.

### 2.3 Rutas de publicaciones duplicadas y sin uso
En `routes/landing.php:70-75` se declaran 6 rutas mediante closures (`publications.noticias`, `publications.avisos`, `publications.gestiones`, `publications.contratos`, `publications.formatos`, `publications.acervo`) que no tienen ninguna referencia en `app/`, `resources/`, `config/` ni `tests/`, y duplican exactamente la ruta dinámica `Route::get('/publicaciones/{type}', [PublicationController::class, 'type'])->name('publications.type')` definida en la línea 78.

### 2.4 Triple implementación inconsistente de vigencia/expiración
La lógica para determinar si una publicación está vigente está fragmentada y se contradice entre sí:

- `Post::scopeActive()` (`app/Models/Post.php:111-117`): compara `expires_at >= now()->toDateString()`, por lo que una publicación que vence hoy sigue activa durante todo el día.
- `Post::isExpired()` (`app/Models/Post.php:91-94`): evalúa `$this->expires_at->isPast()`. Como `expires_at` está casteado a `date` (medianoche `00:00:00`), desde las `00:01` del día de vencimiento devuelve `true`, contradiciendo a `scopeActive()`.
- `LandingHomeCarousel::__construct()` (`app/View/Components/LandingHomeCarousel.php:23-27`): no usa `Post::active()`, sino una consulta manual `whereNull('expires_at')->orWhere('expires_at', '>', now())`, excluyendo el día actual.

### 2.5 Columna muerta `posts.thumbnail` y triple fallback enmascarador
- Aunque la gestión de imágenes migró a Spatie MediaLibrary (`b9a52e1`), la columna `posts.thumbnail` sigue existiendo en `database/migrations/2026_08_28_203537_create_posts_table.php:20`, en `Post::$fillable` (`app/Models/Post.php:25`) y en `database/factories/PostFactory.php:30` (generando URLs externas aleatorias).
- `Post::getThumbnailUrlAttribute()` (`app/Models/Post.php:121-137`) implementa tres niveles de fallback terminando en una URL externa fija de `img.daisyui.com`, lo que oculta fallos reales de disco o media faltante.
- En `PostForm.php:46`, `SpatieMediaLibraryFileUpload::make('thumbnail')` comparte exactamente el mismo nombre que la columna heredada `posts.thumbnail`, dependiendo implícitamente de `dehydrated(false)` para no intentar escribir en la columna.

---

## 3. Parches Rápidos Acumulados y Fricciones en Subidas / Livewire / Hosting Compartido

### 3.1 Desfase de límites de archivo (20 MB vs 10 MB) y `PostForm` sin cotas
- `app/Providers/AppServiceProvider.php:50-52` inyecta en tiempo de ejecución `livewire.temporary_file_upload.rules = ['required', 'file', 'max:20480']` (20 MB) sin tener publicado `config/livewire.php`.
- `config/media-library.php:49` mantiene `max_file_size` en `10 MB` (`1024 * 1024 * 10`).
- `app/Filament/Resources/Posts/Schemas/PostForm.php:46-75` no configura `->maxSize()` ni en `thumbnail` ni en `attachments`, y `attachments` tampoco define `->acceptedFileTypes()`, `->maxFiles()` ni `->maxParallelUploads()`.
- Efecto: un archivo entre 10 MB y 20 MB se sube temporalmente en verde en FilePond y falla recién al persistir con Spatie; además, subir múltiples archivos en paralelo contra `SESSION_DRIVER=database` (`config/session.php:21`) genera contención de bloqueos de sesión y saturación de workers en hosting compartido.
- `app/Models/Post.php` tampoco registra `registerMediaConversions()`, por lo que listados y galerías sirven las imágenes originales sin redimensionar ni optimizar.

### 3.2 Ruta fallback `/storage/{path}` ejecutando middleware `web` completo por cada imagen
En `routes/web.php:90-102`, la ruta `/storage/{path}` (necesaria en hosting compartido sin `symlink()`) está registrada bajo el grupo `web` por defecto. En una publicación con galería multimedia, cada imagen solicita el stack completo de sesión (`EncryptCookies`, `StartSession` con lecturas/escrituras en la tabla `sessions` y `ShareErrorsFromSession`), multiplicando la carga de base de datos en cada vista.

### 3.3 Parches de Livewire en `AppServiceProvider.php` y `bootstrap/app.php`
- `app/Providers/AppServiceProvider.php:54-78` intercepta el hook `on('request')` de Livewire para decodificar y re-codificar el JSON crudo de cada snapshot si falta `memo.children`, complementado con el manejador de `ErrorException` en `bootstrap/app.php:63-70`.
- `bootstrap/app.php:21-43` mantiene un polyfill global de `tmpfile()` (requerido porque producción deshabilita `tmpfile` en `php.ini`) cuyos archivos y descriptores se limpian únicamente vía `register_shutdown_function`, acumulando descriptores abiertos cuando un mismo request hidrata múltiples `TemporaryUploadedFile`.

### 3.4 Enmascaramiento de errores 403/406 de Apache/ModSecurity como falso 404 del landing
- `routes/web.php:156-158` (`Route::fallback`, que solo responde a `GET`/`HEAD`) renderiza `resources/views/errors/404-landing.blade.php` (con navbar y footer completos), distinto de `resources/views/errors/404.blade.php` (que extiende `base`).
- `public/.htaccess` reescribe cualquier ruta inexistente hacia `index.php` y no define `ErrorDocument 403 default` ni `ErrorDocument 406 default`. Cuando Apache o ModSecurity rechaza un `POST /livewire-.../update` con `403`/`406` y busca `/403.shtml` o `/406.shtml` de cPanel, la petición cae en `Route::fallback()` y devuelve una página `404` HTML completa del sitio público, ocultando el bloqueo real del WAF.

### 3.5 Fragilidad en `/api/deploy-webhook`
En `routes/web.php:113-154`, el webhook de despliegue:
- Ejecuta `migrate` antes de `optimize:clear` y sin `try/catch` individual por comando: si `migrate` falla o tarda, nunca llega a limpiar ni regenerar las cachés.
- No invoca `opcache_reset()` antes de reconstruir `bootstrap/cache/`.
- Ejecuta `view:cache` de forma redundante (`optimize` ya compila vistas) y omite `icons:cache` (a diferencia de `PostDeployMaintenance.php:186-202`).

---

## 4. Bugs Reales, Seguridad y Rendimiento en el Módulo de Publicaciones

### 4.1 Posible XSS en la vista pública de detalle
`resources/views/landing/publications/show.blade.php:76` imprime `{!! $post->content !!}` sin sanitizar, mientras `resources/views/filament/widgets/partials/announcement-modal.blade.php:19` sí aplica `Str::sanitizeHtml($rawContent)`.

### 4.2 Bloqueo al editar publicaciones vencidas o que vencen el día actual
`app/Filament/Resources/Posts/Schemas/PostForm.php:58-61` aplica `DatePicker::make('expires_at')->minDate(now())` tanto al crear como al editar (y usando `now()` con hora exacta en lugar de `today()`). Al editar una publicación cuya fecha de expiración ya pasó o es hoy, la validación falla y bloquea el guardado.

### 4.3 Publicaciones expiradas accesibles por URL directa
`PublicationController::show()` (`app/Http/Controllers/PublicationController.php:102-108`) no aplica el scope `->active()`, a diferencia de `index()`, `type()` y `AgremiadoAnnouncementsWidget`, permitiendo acceder a avisos expirados si se conoce su URL.

### 4.4 Consultas N+1 sobre la relación `media`
- `app/View/Components/LandingHomeCarousel.php:23-27` consulta los últimos 5 `Post` sin `->with('media')`.
- `app/Http/Controllers/PublicationController.php:111-116` consulta `$relatedPosts` sin `->with('media')`.
- En ambos casos, leer `$post->thumbnail_url` en la vista dispara una consulta adicional por cada registro.

### 4.5 Descarga de adjuntos sin validar colección ni existencia física
`PublicationController::downloadAttachment()` (`app/Http/Controllers/PublicationController.php:135-148`) únicamente verifica `$media->model_type === Post::class`: no valida que `$media->collection_name === 'attachments'` ni comprueba que el archivo exista físicamente antes de llamar a `response()->download($media->getPath(), $media->file_name)`.

### 4.6 Enlaces rotos hacia publicaciones en el footer
`resources/views/landing/components/footer.blade.php:63-68` define enlaces rápidos a `/gestiones`, `/transparencia` y `/avisos` (etiquetado como `Noticias`), rutas que no existen en `routes/landing.php` y devuelven `404`.

---

## 5. Resumen Priorizado de Acciones Sugeridas

| Prioridad | Hallazgo | Impacto | Simplificación / Corrección sugerida |
| --- | --- | --- | --- |
| Alta | `live(onBlur: true)` en `title` para previsualizar `slug` (`PostForm.php`) | Round-trips Livewire innecesarios al editar/crear y re-hidratación de `TemporaryUploadedFile` en cada blur | Eliminar `->live(onBlur: true)` de `title` y confiar en `Post::creating()` (o generar el slug solo al guardar/en JS sin round-trip) |
| Alta | `{!! $post->content !!}` sin sanitizar (`show.blade.php`) | Riesgo de XSS si entra HTML no confiable | Aplicar `Str::sanitizeHtml()` de forma uniforme con `announcement-modal.blade.php` |
| Alta | Enmascaramiento de `403`/`406` como `404` HTML (`public/.htaccess` + `routes/web.php`) | Oculta bloqueos de ModSecurity/WAF detrás de un `404` del landing | Configurar `ErrorDocument 403 default` / `406 default` en `.htaccess` y devolver JSON/404 ligero en peticiones no-HTML |
| Alta | Desfase 20 MB vs 10 MB y sin `maxParallelUploads` ni `maxSize` (`PostForm.php`) | Subidas fallidas tardías y contención de sesiones DB en hosting compartido | Alinear límites en `PostForm` con `config/media-library.php` y limitar `maxParallelUploads` |
| Media | `minDate(now())` en `expires_at` (`PostForm.php`) y `show()` sin `active()` | Impide editar posts vencidos y expone posts expirados por URL | Restringir `minDate(today())` solo a `create` y aplicar `->active()` en `PublicationController::show()` |
| Media | Ruta `/storage/{path}` con middleware `web` completo (`routes/web.php`) | Consultas a tabla `sessions` por cada imagen cargada | Servir `/storage/{path}` sin middleware de sesión (`withoutMiddleware(...)`) |
| Media | Galería triplicada (~590 líneas) y `partitionForPost` doble | Alto costo de mantenimiento y renderizado duplicado | Unificar la vista/componente de galería y memorizar el resultado en `AgremiadoAnnouncementsWidget` |
| Media | Vigencia contradictoria (`scopeActive` vs `isExpired` vs carrusel) y N+1 en `media` | Comportamiento inconsistente en fecha límite y consultas extra | Centralizar en `scopeActive()`/`isExpired()` consistentes y agregar `->with('media')` |
| Baja | Rutas redundantes (`routes/landing.php`), columna legacy `posts.thumbnail` y enlaces rotos en `footer.blade.php` | Ruido de mantenimiento y enlaces 404 en el pie de página | Eliminar closures sin uso, limpiar columna/fallback legacy y corregir URLs del footer |

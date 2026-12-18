<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import {
    ChevronLeft,
    ChevronRight,
    Download,
    Film,
    Image as ImageIcon,
    Images,
    Maximize2,
    Play,
    X,
} from '@lucide/vue'

interface GalleryMediaItem {
    id: number
    kind: 'image' | 'video'
    name: string
    file_name: string
    mime_type: string
    size: string
    url: string
    download_url: string
}

const props = defineProps<{
    items: GalleryMediaItem[]
}>()

const activeFilter = ref<'all' | 'image' | 'video'>('all')
const dialogRef = ref<HTMLDialogElement | null>(null)
const lightboxVideoRef = ref<HTMLVideoElement | null>(null)
const activeIndex = ref<number | null>(null)
const videoError = ref(false)
const videoDurations = ref<Record<number, string>>({})

const imageCount = computed(() => props.items.filter((item) => item.kind === 'image').length)
const videoCount = computed(() => props.items.filter((item) => item.kind === 'video').length)
const hasMixedTypes = computed(() => imageCount.value > 0 && videoCount.value > 0)

const summaryText = computed(() => {
    const parts: string[] = []
    if (imageCount.value > 0) {
        parts.push(`${imageCount.value} ${imageCount.value === 1 ? 'imagen' : 'imágenes'}`)
    }
    if (videoCount.value > 0) {
        parts.push(`${videoCount.value} ${videoCount.value === 1 ? 'video' : 'videos'}`)
    }
    return parts.join(' · ')
})

const filteredItems = computed(() => {
    if (activeFilter.value === 'all') {
        return props.items
    }
    return props.items.filter((item) => item.kind === activeFilter.value)
})

const columnClasses = computed(() => {
    const count = filteredItems.value.length
    if (count === 1) {
        return 'max-w-2xl mx-auto'
    }
    if (count === 2) {
        return 'columns-1 sm:columns-2 gap-4'
    }
    return 'columns-1 sm:columns-2 lg:columns-3 gap-4'
})

const activeItem = computed(() => {
    if (activeIndex.value === null) {
        return null
    }
    return filteredItems.value[activeIndex.value] ?? null
})

const formatDuration = (seconds: number): string => {
    if (!Number.isFinite(seconds) || seconds <= 0) {
        return ''
    }
    const totalSeconds = Math.floor(seconds)
    const minutes = Math.floor(totalSeconds / 60)
    const remainingSeconds = totalSeconds % 60
    return `${minutes}:${String(remainingSeconds).padStart(2, '0')}`
}

const onVideoMetadata = (id: number, event: Event) => {
    const target = event.target as HTMLVideoElement | null
    if (!target) {
        return
    }
    const formatted = formatDuration(target.duration)
    if (formatted) {
        videoDurations.value = {
            ...videoDurations.value,
            [id]: formatted,
        }
    }
}

const pauseLightboxVideo = () => {
    if (lightboxVideoRef.value) {
        lightboxVideoRef.value.pause()
    }
}

const setFilter = (filter: 'all' | 'image' | 'video') => {
    activeFilter.value = filter
}

const openLightbox = (index: number) => {
    videoError.value = false
    activeIndex.value = index
    if (dialogRef.value && !dialogRef.value.open) {
        dialogRef.value.showModal()
    }
}

const closeLightbox = () => {
    pauseLightboxVideo()
    if (dialogRef.value?.open) {
        dialogRef.value.close()
    } else {
        activeIndex.value = null
        videoError.value = false
    }
}

const handleDialogClose = () => {
    pauseLightboxVideo()
    activeIndex.value = null
    videoError.value = false
}

const prevItem = () => {
    if (activeIndex.value === null || filteredItems.value.length <= 1) {
        return
    }
    pauseLightboxVideo()
    videoError.value = false
    activeIndex.value =
        (activeIndex.value - 1 + filteredItems.value.length) % filteredItems.value.length
}

const nextItem = () => {
    if (activeIndex.value === null || filteredItems.value.length <= 1) {
        return
    }
    pauseLightboxVideo()
    videoError.value = false
    activeIndex.value = (activeIndex.value + 1) % filteredItems.value.length
}

const handleKeydown = (event: KeyboardEvent) => {
    if (activeIndex.value === null) {
        return
    }
    if (event.key === 'ArrowLeft') {
        event.preventDefault()
        prevItem()
    } else if (event.key === 'ArrowRight') {
        event.preventDefault()
        nextItem()
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
    <section
        aria-label="Galería multimedia de la publicación"
        class="mb-12 bg-base-200/40 rounded-3xl p-5 sm:p-8 border border-base-300/80 animate-fade-in-up"
    >
        <!-- Encabezado y filtros -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-primary/10 text-primary flex items-center justify-center shrink-0">
                    <Images class="size-5" aria-hidden="true" />
                </div>
                <div>
                    <h2 class="text-xl font-bold text-base-content">Galería Multimedia</h2>
                    <p class="text-xs text-base-content/65">
                        {{ summaryText }}
                    </p>
                </div>
            </div>

            <div
                v-if="hasMixedTypes"
                role="group"
                aria-label="Filtrar elementos de la galería"
                class="flex flex-wrap items-center gap-1.5"
            >
                <button
                    type="button"
                    @click="setFilter('all')"
                    :aria-pressed="activeFilter === 'all'"
                    class="btn btn-xs sm:btn-sm rounded-full font-semibold"
                    :class="activeFilter === 'all' ? 'btn-primary' : 'btn-ghost bg-base-100 border border-base-300'"
                >
                    Todos ({{ items.length }})
                </button>
                <button
                    type="button"
                    @click="setFilter('image')"
                    :aria-pressed="activeFilter === 'image'"
                    class="btn btn-xs sm:btn-sm rounded-full font-semibold gap-1.5"
                    :class="activeFilter === 'image' ? 'btn-primary' : 'btn-ghost bg-base-100 border border-base-300'"
                >
                    <ImageIcon class="size-3.5" aria-hidden="true" />
                    <span>Imágenes ({{ imageCount }})</span>
                </button>
                <button
                    type="button"
                    @click="setFilter('video')"
                    :aria-pressed="activeFilter === 'video'"
                    class="btn btn-xs sm:btn-sm rounded-full font-semibold gap-1.5"
                    :class="activeFilter === 'video' ? 'btn-primary' : 'btn-ghost bg-base-100 border border-base-300'"
                >
                    <Film class="size-3.5" aria-hidden="true" />
                    <span>Videos ({{ videoCount }})</span>
                </button>
            </div>
        </div>

        <!-- Masonry estilo Pinterest -->
        <div :class="columnClasses">
            <article
                v-for="(item, index) in filteredItems"
                :key="item.id"
                class="group relative break-inside-avoid mb-4 overflow-hidden rounded-2xl bg-base-100 border border-base-300/80 shadow-xs hover:shadow-md hover:border-primary/40 transition-all duration-200"
            >
                <button
                    type="button"
                    @click="openLightbox(index)"
                    class="relative block w-full text-left cursor-zoom-in focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-inset"
                    :aria-label="`Abrir ${item.kind === 'video' ? 'video' : 'imagen'}: ${item.name || item.file_name}`"
                >
                    <template v-if="item.kind === 'image'">
                        <img
                            :src="item.url"
                            :alt="item.name || item.file_name"
                            loading="lazy"
                            decoding="async"
                            class="w-full h-auto block transition-transform duration-300 group-hover:scale-[1.02]"
                        />

                        <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 via-black/30 to-transparent p-3.5 pt-8 opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 transition-opacity duration-200 flex items-end justify-between gap-2">
                            <div class="min-w-0 text-white">
                                <p class="text-xs font-semibold truncate">{{ item.file_name }}</p>
                                <p class="text-[11px] text-white/75">{{ item.size }}</p>
                            </div>
                            <span class="size-7 rounded-full bg-white/20 backdrop-blur-xs text-white flex items-center justify-center shrink-0">
                                <Maximize2 class="size-3.5" aria-hidden="true" />
                            </span>
                        </div>
                    </template>

                    <template v-else>
                        <video
                            :src="`${item.url}#t=0.001`"
                            preload="metadata"
                            muted
                            playsinline
                            @loadedmetadata="onVideoMetadata(item.id, $event)"
                            class="w-full h-auto block bg-neutral/90 min-h-40 object-cover"
                        ></video>

                        <span class="badge badge-sm bg-neutral/85 text-neutral-content border-0 backdrop-blur-xs gap-1 absolute top-3 left-3 font-semibold">
                            <Film class="size-3" aria-hidden="true" />
                            <span>Video</span>
                        </span>

                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <span class="size-12 rounded-full bg-base-100/90 text-primary shadow-md flex items-center justify-center transition-transform duration-200 group-hover:scale-110">
                                <Play class="size-5 fill-current ml-0.5" aria-hidden="true" />
                            </span>
                        </div>

                        <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 via-black/35 to-transparent p-3.5 pt-8 flex items-end justify-between gap-2 text-white">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold truncate">{{ item.file_name }}</p>
                                <p class="text-[11px] text-white/75">{{ item.size }}</p>
                            </div>
                            <span
                                v-if="videoDurations[item.id]"
                                class="px-2 py-0.5 rounded-md bg-black/60 text-[11px] font-semibold tabular-nums shrink-0"
                            >
                                {{ videoDurations[item.id] }}
                            </span>
                        </div>
                    </template>
                </button>

                <a
                    :href="item.download_url"
                    class="btn btn-xs btn-circle bg-base-100/90 hover:bg-primary hover:text-primary-content border border-base-300/60 shadow-xs absolute top-3 right-3 z-10 opacity-95 sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 transition-opacity"
                    :aria-label="`Descargar ${item.file_name}`"
                    :title="`Descargar ${item.file_name}`"
                >
                    <Download class="size-3.5" aria-hidden="true" />
                </a>
            </article>
        </div>

        <!-- Visor Lightbox Nativo (DaisyUI Modal) -->
        <dialog
            ref="dialogRef"
            class="modal"
            aria-label="Visor de galería multimedia"
            @close="handleDialogClose"
        >
            <div class="modal-box max-w-5xl w-11/12 p-0 overflow-hidden bg-base-100 border border-base-300 rounded-3xl shadow-2xl">
                <!-- Barra superior -->
                <div
                    v-if="activeItem"
                    class="flex items-center justify-between gap-3 px-4 sm:px-6 py-3.5 border-b border-base-200 bg-base-100"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="badge badge-sm badge-neutral font-semibold tabular-nums shrink-0">
                            {{ (activeIndex ?? 0) + 1 }} / {{ filteredItems.length }}
                        </span>
                        <span class="badge badge-sm badge-ghost shrink-0">
                            {{ activeItem.kind === 'video' ? 'Video' : 'Imagen' }}
                        </span>
                        <span class="text-xs sm:text-sm font-semibold text-base-content truncate" :title="activeItem.file_name">
                            {{ activeItem.file_name }}
                        </span>
                        <span class="hidden sm:inline text-xs text-base-content/55 shrink-0">
                            ({{ activeItem.size }})
                        </span>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <a
                            :href="activeItem.download_url"
                            class="btn btn-xs sm:btn-sm btn-primary rounded-xl gap-1.5"
                        >
                            <Download class="size-3.5" aria-hidden="true" />
                            <span class="hidden sm:inline">Descargar</span>
                        </a>
                        <button
                            type="button"
                            @click="closeLightbox"
                            class="btn btn-xs sm:btn-sm btn-circle btn-ghost"
                            aria-label="Cerrar visor"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Escenario multimedia -->
                <div
                    v-if="activeItem"
                    class="relative bg-neutral/95 flex items-center justify-center min-h-[45vh] max-h-[75vh] p-2 sm:p-4"
                >
                    <img
                        v-if="activeItem.kind === 'image'"
                        :key="`img-${activeItem.id}`"
                        :src="activeItem.url"
                        :alt="activeItem.name || activeItem.file_name"
                        class="max-h-[70vh] max-w-full w-auto h-auto object-contain rounded-xl"
                    />

                    <template v-else>
                        <video
                            v-if="!videoError"
                            ref="lightboxVideoRef"
                            :key="`vid-${activeItem.id}`"
                            :src="activeItem.url"
                            controls
                            playsinline
                            class="max-h-[70vh] max-w-full rounded-xl bg-black"
                            @error="videoError = true"
                        ></video>

                        <div
                            v-else
                            class="text-center text-neutral-content p-6 max-w-md space-y-3"
                        >
                            <p class="text-sm font-semibold">
                                Este navegador no puede reproducir el video directamente.
                            </p>
                            <a
                                :href="activeItem.download_url"
                                class="btn btn-sm btn-primary rounded-xl gap-1.5"
                            >
                                <Download class="size-4" aria-hidden="true" />
                                <span>Descargar video</span>
                            </a>
                        </div>
                    </template>

                    <button
                        v-if="filteredItems.length > 1"
                        type="button"
                        @click="prevItem"
                        class="btn btn-circle btn-sm sm:btn-md bg-base-100/85 hover:bg-base-100 border-0 shadow-md absolute left-3 top-1/2 -translate-y-1/2"
                        aria-label="Elemento anterior"
                    >
                        <ChevronLeft class="size-5" aria-hidden="true" />
                    </button>

                    <button
                        v-if="filteredItems.length > 1"
                        type="button"
                        @click="nextItem"
                        class="btn btn-circle btn-sm sm:btn-md bg-base-100/85 hover:bg-base-100 border-0 shadow-md absolute right-3 top-1/2 -translate-y-1/2"
                        aria-label="Elemento siguiente"
                    >
                        <ChevronRight class="size-5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <form method="dialog" class="modal-backdrop">
                <button aria-label="Cerrar galería">close</button>
            </form>
        </dialog>
    </section>
</template>

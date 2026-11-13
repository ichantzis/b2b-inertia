<template>
    <!-- Fills its parent; the stage inside keeps the mockup's aspect ratio (object-fit: contain). -->
    <div class="mockup-composite" :style="{ '--mockup-ratio': ratio }">
        <!-- Hidden until the room AND the artwork have loaded, so they always appear together. -->
        <div ref="stageRef" class="mockup-stage" :class="{ 'is-ready': isReady }">
            <img ref="mockupImgRef" :src="mockupSrc" class="mockup-layer" :alt="alt" :loading="loading"
                decoding="async" draggable="false" @load="mockupLoaded = true" @error="mockupLoaded = true" />
            <template v-if="artworkSrc">
                <img ref="artworkImgRef" :src="artworkSrc" class="mockup-artwork" :style="artworkStyle" alt=""
                    aria-hidden="true" :loading="loading" decoding="async" draggable="false"
                    @load="artworkLoaded = true" @error="artworkLoaded = true" />
                <!-- Same mockup multiplied over the artwork, clipped to the canvas: brings back the
                     canvas texture, edge shadow and room lighting so the print doesn't look pasted on. -->
                <img v-if="shade > 0" :src="mockupSrc" class="mockup-layer mockup-shade" :style="shadeStyle" alt=""
                    aria-hidden="true" decoding="async" draggable="false" />
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useElementSize } from '@vueuse/core';
import { DEFAULT_MOCKUP_SHADE } from '@/config/mockups';
import { quadToMatrix3d } from '@/utils/homography';

const props = defineProps({
    /** Entry from config/mockups.js */
    mockup: { type: Object, required: true },
    artworkSrc: { type: String, default: '' },
    alt: { type: String, default: '' },
    /** Use the small mockup file (thumbnail strip). */
    thumb: { type: Boolean, default: false },
    lazy: { type: Boolean, default: false },
});

const stageRef = ref(null);
const mockupImgRef = ref(null);
const artworkImgRef = ref(null);
const { width: stageWidth, height: stageHeight } = useElementSize(stageRef);

const ratio = computed(() => props.mockup.width / props.mockup.height);
const mockupSrc = computed(() => (props.thumb ? props.mockup.thumb : props.mockup.src));
const shade = computed(() => props.mockup.shade ?? DEFAULT_MOCKUP_SHADE);
const loading = computed(() => (props.lazy ? 'lazy' : 'eager'));

// --- Load tracking: reveal room + artwork at the same time ---
const mockupLoaded = ref(false);
const artworkLoaded = ref(false);

const isComplete = (img) => !!img && img.complete && img.naturalWidth > 0;

// Images already decoded from cache may have completed before the listeners mattered.
const syncLoadedState = () => {
    if (isComplete(mockupImgRef.value)) mockupLoaded.value = true;
    if (isComplete(artworkImgRef.value)) artworkLoaded.value = true;
};

onMounted(syncLoadedState);

watch(mockupSrc, () => {
    mockupLoaded.value = false;
});
watch(() => props.artworkSrc, () => {
    artworkLoaded.value = false;
});

const isReady = computed(() =>
    stageWidth.value > 0 && mockupLoaded.value && (!props.artworkSrc || artworkLoaded.value),
);

// --- Projection of the artwork onto the canvas corners ---
const distance = ([ax, ay], [bx, by]) => Math.hypot(bx - ax, by - ay);

const artworkStyle = computed(() => {
    if (!stageWidth.value || !stageHeight.value) return {};

    const quad = props.mockup.corners.map(([x, y]) => [x * stageWidth.value, y * stageHeight.value]);
    const [tl, tr, br, bl] = quad;
    // Render the artwork at roughly the canvas' own size, cropped to its ratio (object-fit: cover),
    // then project it onto the canvas corners.
    const width = (distance(tl, tr) + distance(bl, br)) / 2;
    const height = (distance(tl, bl) + distance(tr, br)) / 2;
    return {
        width: `${width}px`,
        height: `${height}px`,
        transform: quadToMatrix3d(width, height, quad),
    };
});

const shadeStyle = computed(() => ({
    opacity: shade.value,
    clipPath: `polygon(${props.mockup.corners.map(([x, y]) => `${x * 100}% ${y * 100}%`).join(', ')})`,
}));
</script>

<style scoped>
.mockup-composite {
    width: 100%;
    height: 100%;
    container-type: size;
    display: flex;
    align-items: center;
    justify-content: center;
}

.mockup-stage {
    position: relative;
    width: min(100cqw, 100cqh * var(--mockup-ratio));
    aspect-ratio: var(--mockup-ratio);
    overflow: hidden;
    isolation: isolate;
    opacity: 0;
    transition: opacity 0.2s ease;
}

.mockup-stage.is-ready {
    opacity: 1;
}

.mockup-layer {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: none;
    user-select: none;
}

.mockup-artwork {
    position: absolute;
    top: 0;
    left: 0;
    display: block;
    max-width: none;
    object-fit: cover;
    transform-origin: 0 0;
    backface-visibility: hidden;
    user-select: none;
}

.mockup-shade {
    mix-blend-mode: multiply;
    pointer-events: none;
}
</style>

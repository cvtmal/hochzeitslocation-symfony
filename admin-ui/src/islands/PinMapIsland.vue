<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { TILE_SIZE, project, tileUrl, unproject } from '../lib/webMercator.js';

// The address card's pin map (geo-auto, R-45, D-R2): swisstopo tiles, no library. The lat/lng inputs stay the form's
// fields (hidden for managers, number inputs for staff); the island writes them and follows them, so the form works
// without it. Props: the address card's template.
const props = defineProps({
    latInputId: { type: String, required: true },
    lngInputId: { type: String, required: true },
    lat: { type: Number, default: null },
    lng: { type: Number, default: null },
    fromTown: { type: Boolean, default: false },
    labels: { type: Object, required: true }, // map, pin, zoomIn, zoomOut, attribution
});

const HEIGHT = 320;
const FALLBACK_WIDTH = 640; // Before layout (and in jsdom) the viewport has no width yet.
const MIN_ZOOM = 8;
const MAX_ZOOM = 19;
const SWITZERLAND = { lat: 46.8, lng: 8.23 };
const DRAG_THRESHOLD = 4; // px: below this a press is a click, above it a pan.
const KEY_STEP = 10;
const FINE_KEY_STEP = 1;
const ARROWS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

const viewport = ref(null);
const pinButton = ref(null);
const width = ref(FALLBACK_WIDTH);
const pin = ref(null); // {lat, lng}, or null until the user places it
const center = ref(SWITZERLAND);
const zoom = ref(MIN_ZOOM);
const dragging = ref(false);

let latInput;
let lngInput;
let writing = false; // true while the island dispatches its own input events
let drag = null;
let suppressClick = false;
let resizeObserver = null;

// The inputs sit in the page before the island mounts, so the first render already shows the start position.
latInput = document.getElementById(props.latInputId);
lngInput = document.getElementById(props.lngInputId);
const start = validPosition(props.lat, props.lng) ?? validPosition(parse(latInput?.value), parse(lngInput?.value));
if (start) {
    pin.value = start;
    center.value = start;
    zoom.value = props.fromTown ? 14 : 17;
}

function parse(value) {
    const number = Number.parseFloat(String(value ?? '').replace(',', '.'));

    return Number.isFinite(number) ? number : null;
}

function validPosition(lat, lng) {
    return lat !== null && lng !== null && Math.abs(lat) <= 85 && Math.abs(lng) <= 180 ? { lat, lng } : null;
}

// The world pixel at the viewport's top left corner, whole pixels so the tiles stay crisp.
const origin = computed(() => {
    const { x, y } = project(center.value.lat, center.value.lng, zoom.value);

    return { x: Math.round(x - width.value / 2), y: Math.round(y - HEIGHT / 2) };
});

const tiles = computed(() => {
    const z = zoom.value;
    const last = 2 ** z - 1;
    const { x: left, y: top } = origin.value;
    const fromX = Math.max(0, Math.floor(left / TILE_SIZE));
    const toX = Math.min(last, Math.floor((left + width.value - 1) / TILE_SIZE));
    const fromY = Math.max(0, Math.floor(top / TILE_SIZE));
    const toY = Math.min(last, Math.floor((top + HEIGHT - 1) / TILE_SIZE));
    const list = [];
    for (let x = fromX; x <= toX; x++) {
        for (let y = fromY; y <= toY; y++) {
            list.push({
                key: `${z}/${x}/${y}`,
                src: tileUrl(z, x, y),
                style: { transform: `translate(${x * TILE_SIZE - left}px, ${y * TILE_SIZE - top}px)` },
            });
        }
    }

    return list;
});

// The pin's tip in viewport pixels.
const pinPoint = computed(() => {
    if (!pin.value) {
        return null;
    }
    const { x, y } = project(pin.value.lat, pin.value.lng, zoom.value);

    return { x: Math.round(x - origin.value.x), y: Math.round(y - origin.value.y) };
});

const pinStyle = computed(() => (pinPoint.value ? { transform: `translate(${pinPoint.value.x}px, ${pinPoint.value.y}px)` } : {}));

function writeInputs() {
    if (!latInput || !lngInput) {
        return;
    }
    writing = true;
    try {
        for (const [input, value] of [[latInput, pin.value.lat], [lngInput, pin.value.lng]]) {
            input.value = value.toFixed(6);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    } finally {
        writing = false;
    }
}

function movePinTo(viewportX, viewportY) {
    pin.value = unproject(origin.value.x + viewportX, origin.value.y + viewportY, zoom.value);
    writeInputs();
}

function onInputChanged() {
    if (writing) {
        return;
    }
    const position = validPosition(parse(latInput?.value), parse(lngInput?.value));
    if (position) {
        pin.value = position;
        center.value = position;
    }
}

function setZoom(next) {
    zoom.value = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, next));
}

function onPointerDown(event) {
    suppressClick = false; // A drag whose click never came must not swallow this press's click.
    if ((event.button ?? 0) !== 0 || event.target.closest?.('button')) {
        return;
    }
    const start = project(center.value.lat, center.value.lng, zoom.value);
    drag = { id: event.pointerId, startX: event.clientX, startY: event.clientY, start, moved: false };
}

function onPointerMove(event) {
    if (!drag || event.pointerId !== drag.id) {
        return;
    }
    const dx = event.clientX - drag.startX;
    const dy = event.clientY - drag.startY;
    if (!drag.moved) {
        if (Math.hypot(dx, dy) < DRAG_THRESHOLD) {
            return;
        }
        drag.moved = true;
        dragging.value = true;
        viewport.value?.setPointerCapture?.(event.pointerId);
    }
    center.value = unproject(drag.start.x - dx, drag.start.y - dy, zoom.value);
}

function onPointerUp(event) {
    if (!drag || event.pointerId !== drag.id) {
        return;
    }
    suppressClick = drag.moved;
    drag = null;
    dragging.value = false;
}

function onClick(event) {
    if (suppressClick) {
        suppressClick = false;

        return;
    }
    if (event.target.closest?.('button, .pin-map__attribution')) {
        return;
    }
    const rect = viewport.value.getBoundingClientRect();
    movePinTo(event.clientX - rect.left, event.clientY - rect.top);
}

async function onPinKey(event) {
    const direction = ARROWS[event.key];
    if (!direction || !pinPoint.value) {
        return;
    }
    event.preventDefault();
    const step = event.shiftKey ? FINE_KEY_STEP : KEY_STEP;
    const x = pinPoint.value.x + direction[0] * step;
    const y = pinPoint.value.y + direction[1] * step;
    const { x: worldX, y: worldY } = project(pin.value.lat, pin.value.lng, zoom.value);
    pin.value = unproject(worldX + direction[0] * step, worldY + direction[1] * step, zoom.value);
    writeInputs();
    if (x < 0 || y < 0 || x > width.value || y > HEIGHT) {
        center.value = pin.value; // Keep the pin the keyboard moves in view.
        await nextTick();
        pinButton.value?.focus();
    }
}

function measure() {
    width.value = viewport.value?.clientWidth || FALLBACK_WIDTH;
}

onMounted(() => {
    for (const input of [latInput, lngInput]) {
        input?.addEventListener('input', onInputChanged);
        input?.addEventListener('change', onInputChanged);
    }
    measure();
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(measure);
        resizeObserver.observe(viewport.value);
    }
});

onBeforeUnmount(() => {
    for (const input of [latInput, lngInput]) {
        input?.removeEventListener('input', onInputChanged);
        input?.removeEventListener('change', onInputChanged);
    }
    resizeObserver?.disconnect();
});
</script>

<template>
  <div
    ref="viewport"
    class="pin-map"
    :class="{ 'pin-map--dragging': dragging }"
    role="group"
    :aria-label="labels.map"
    @pointerdown="onPointerDown"
    @pointermove="onPointerMove"
    @pointerup="onPointerUp"
    @pointercancel="onPointerUp"
    @click="onClick"
  >
    <img
      v-for="tile in tiles"
      :key="tile.key"
      class="pin-map__tile"
      :src="tile.src"
      :style="tile.style"
      alt=""
      width="256"
      height="256"
      draggable="false"
      decoding="async"
    >
    <button
      v-if="pin"
      ref="pinButton"
      type="button"
      class="pin-map__pin"
      :style="pinStyle"
      :aria-label="labels.pin"
      @keydown="onPinKey"
    >
      <svg
        class="pin-map__marker"
        viewBox="0 0 28 36"
        width="28"
        height="36"
        aria-hidden="true"
        focusable="false"
      >
        <path d="M14 35C14 35 26 21.6 26 13.5 26 6.6 20.6 1 14 1S2 6.6 2 13.5C2 21.6 14 35 14 35Z" />
        <circle
          cx="14"
          cy="13.5"
          r="4.5"
        />
      </svg>
    </button>
    <div class="pin-map__zoom">
      <button
        type="button"
        class="btn btn--icon btn--sm"
        :aria-label="labels.zoomIn"
        :disabled="zoom >= MAX_ZOOM"
        @click="setZoom(zoom + 1)"
      >
        +
      </button>
      <button
        type="button"
        class="btn btn--icon btn--sm"
        :aria-label="labels.zoomOut"
        :disabled="zoom <= MIN_ZOOM"
        @click="setZoom(zoom - 1)"
      >
        −
      </button>
    </div>
    <p class="pin-map__attribution">
      {{ labels.attribution }}
    </p>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { adminFetch } from '../api.js';
import TimelineComposer from '../crm/TimelineComposer.vue';
import TimelineList from '../crm/TimelineList.vue';
import { isNewer } from '../crm/entries.js';
import { failureOf } from '../crm/failure.js';

// The middle column of a company or deal record (CRM-3, CRM-4, D12): composer, filter select, list. The
// first page comes with the props (P6), so opening a record costs no request. `kind` and `recordId` name the record
// (the lead's D1). Props: `Crm\TimelineProps`.
const props = defineProps({
    kind: { type: String, required: true },
    recordId: { type: String, required: true },
    page: { type: Object, required: true }, // {entries, next}
    types: { type: Array, required: true }, // [{code, label, tab}]
    composer: { type: Array, required: true }, // [{code, label, placeholder, submit}]
    assignees: { type: Array, required: true }, // [{id, name}]
    viewerId: { type: String, required: true },
    urls: { type: Object, required: true }, // {activities, timeline, tasks}
    labels: { type: Object, required: true },
    locale: { type: String, required: true },
    email: { type: Object, default: null }, // {recipients, templates, urls}; null on a deal
    nextStep: { type: Object, default: null }, // {types, title}; null on a company
});

const entries = ref(props.page.entries);
const next = ref(props.page.next);
// The list on screen: set only when its page arrives.
const filter = ref(null);
// What the select shows: the choice at once, and after a failed load again the list on screen.
const chosen = ref(null);
const loading = ref(false);
const failure = ref(null);
const reloadHref = window.location.href.split('#')[0];

const filters = [{ code: null, tab: props.labels.all }, ...props.types];

let running = null;

async function load(type, before) {
    running?.abort();
    const controller = new AbortController();
    running = controller;
    loading.value = true;
    failure.value = null;

    const query = new URLSearchParams();
    if (type !== null) {
        query.set('type', type);
    }
    if (before !== null) {
        query.set('before', before);
    }
    const search = query.toString();

    try {
        const answer = await adminFetch(search === '' ? props.urls.timeline : `${props.urls.timeline}?${search}`, { signal: controller.signal });
        const known = new Set(before === null ? [] : entries.value.map((entry) => entry.id));
        entries.value = [...(before === null ? [] : entries.value), ...answer.entries.filter((entry) => !known.has(entry.id))];
        next.value = answer.next;
        filter.value = type;
    } catch (error) {
        if (error.name !== 'AbortError') {
            failure.value = failureOf(error, props.labels);
            chosen.value = filter.value;
        }
    } finally {
        if (running === controller) {
            running = null;
            loading.value = false;
        }
    }
}

function loadMore() {
    if (!loading.value) {
        load(filter.value, next.value);
    }
}

// A written entry goes where the server would put it. Behind the last loaded one it stays out while there are
// more pages: "Mehr laden" brings it, and the keyset would otherwise bring it a second time.
function place(entry) {
    const others = entries.value.filter((other) => other.id !== entry.id);
    const last = others.at(-1);
    const shown = (filter.value === null || filter.value === entry.type)
        && (next.value === null || last === undefined || isNewer(entry, last));

    entries.value = shown ? [...others, entry].sort((a, b) => (isNewer(a, b) ? -1 : 1)) : others;
}

function remove(id) {
    entries.value = entries.value.filter((entry) => entry.id !== id);
}

onBeforeUnmount(() => running?.abort());
</script>

<template>
  <section
    class="crm-timeline"
    :aria-label="labels.section"
  >
    <TimelineComposer
      :kind="kind"
      :record-id="recordId"
      :tabs="composer"
      :assignees="assignees"
      :viewer-id="viewerId"
      :urls="urls"
      :labels="labels"
      :email="email"
      :next-step="nextStep"
      @logged="place"
    />

    <div>
      <label
        class="visually-hidden"
        for="timeline-filter"
      >{{ labels.filters }}</label>
      <!-- Every change loads, the type on screen too: going back to it has to abort the load of the other one. -->
      <select
        id="timeline-filter"
        v-model="chosen"
        class="filter-bar__control"
        @change="load(chosen, null)"
      >
        <option
          v-for="item in filters"
          :key="item.code ?? 'all'"
          :value="item.code"
        >
          {{ item.tab }}
        </option>
      </select>
    </div>

    <p
      v-if="failure"
      class="field__error"
      role="alert"
    >
      {{ failure.message }}
      <a
        v-if="failure.reload"
        :href="reloadHref"
      >{{ labels.reload }}</a>
    </p>

    <TimelineList
      :entries="entries"
      :has-more="next !== null"
      :loading="loading"
      :filtered="filter !== null"
      :types="types"
      :activities-url="urls.activities"
      :inquiries-url="urls.inquiries"
      :labels="labels"
      :locale="locale"
      @changed="place"
      @removed="remove"
      @more="loadMore"
    />
  </section>
</template>

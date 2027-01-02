<script setup>
import { ref } from 'vue';
import PropertyRow from '../crm/PropertyRow.vue';

// The property card of a company or deal record (D10): one row per field, each saving on its own. A save
// also dispatches `crm:property-saved` ({name, value, display, draft}) from the card, so the page can follow a rename.
// `followed` is the name a deal took with its package: it goes to the name's row and to the page like a save of its own.
const props = defineProps({
    url: { type: String, required: true },
    fields: { type: Array, required: true },
    labels: { type: Object, required: true },
    idPrefix: { type: String, default: 'property' },
});

const root = ref(null);
const rows = ref(props.fields);

function announce({ followed, ...detail }) {
    root.value?.dispatchEvent(new CustomEvent('crm:property-saved', { bubbles: true, detail }));
    if (followed) {
        rows.value = rows.value.map((field) => (field.name === 'name' ? { ...field, value: followed } : field));
        announce({ name: 'name', value: followed, display: followed, draft: followed });
    }
}
</script>

<template>
  <div
    ref="root"
    class="record-properties"
  >
    <PropertyRow
      v-for="field in rows"
      :key="field.name"
      :url="url"
      :field="field"
      :labels="labels"
      :id-prefix="idPrefix"
      @saved="announce"
    />
  </div>
</template>

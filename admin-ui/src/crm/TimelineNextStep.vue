<script setup>
import { onMounted, ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import { addDays, nowInZurich } from './entries.js';

// «Nächster Schritt?» in the composer, after a logged contact on a deal: a day creates a task, skipping writes
// nothing. Nothing sits at the right of the last row: the save button was there, and the second press of a double
// click would hit it.
defineProps({
    labels: { type: Object, required: true },
    saving: { type: Boolean, required: true },
});

const emit = defineEmits(['choose', 'skip']);

// Counted at the press: a page can stay open past midnight.
const inDays = (count) => addDays(nowInZurich().slice(0, 10), count);

const ownDate = ref(inDays(1));
const heading = ref(null);

// The pressed button is gone, and after the reload the person goes on here.
onMounted(() => heading.value.focus());
</script>

<template>
  <section
    class="crm-composer__panel"
    aria-labelledby="composer-next-step"
    :aria-busy="saving ? 'true' : undefined"
  >
    <h2
      id="composer-next-step"
      ref="heading"
      class="crm-composer__question"
      tabindex="-1"
    >
      {{ labels.nextQuestion }}
    </h2>
    <p class="field__help">
      {{ labels.nextHelp }}
    </p>
    <div class="crm-composer__fields">
      <UiButton
        :label="labels.nextTomorrow"
        size="sm"
        @click="emit('choose', inDays(1))"
      />
      <UiButton
        :label="labels.nextInThreeDays"
        size="sm"
        @click="emit('choose', inDays(3))"
      />
      <UiButton
        :label="labels.nextWeek"
        size="sm"
        @click="emit('choose', inDays(7))"
      />
      <UiButton
        :label="labels.nextSkip"
        variant="ghost"
        size="sm"
        @click="emit('skip')"
      />
    </div>
    <div class="crm-composer__fields">
      <div class="crm-composer__field">
        <label for="composer-next-date">{{ labels.nextOwnDate }}</label>
        <input
          id="composer-next-date"
          v-model="ownDate"
          class="field__input"
          type="date"
        >
      </div>
      <UiButton
        :label="labels.nextCreate"
        size="sm"
        @click="emit('choose', ownDate)"
      />
    </div>
  </section>
</template>

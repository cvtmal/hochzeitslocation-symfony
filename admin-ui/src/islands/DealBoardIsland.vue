<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { adminFetch } from '../api.js';
import UiButton from '../components/UiButton.vue';
import UiModal from '../components/UiModal.vue';
import DealColumn from '../crm/DealColumn.vue';
import { failureOf, formFailure } from '../crm/failure.js';
import { formatChf, groupDigits } from '../crm/money.js';

// The pipeline (CRM-7, ADM-7, D12–D14). Drag, "Weiter →" and "Verschieben nach" share one move: optimistic, rolled back
// on failure, `expected` the stage the card showed, so the first mover wins and the second gets a reload link (D17-b).
// Moving to a lost stage asks for the reason first. Won asks for package and price and has its own address (S39); that
// one is not optimistic: the card moves when the server has answered, so a cancel has nothing to put back. Heads start
// from the server's totals, because a capped column cannot be summed from its cards, and each move adds to them (N6).
// Props: `Crm\DealBoardProps`; what is past and how long a card is in its stage are the server's words.
const props = defineProps({
    columns: { type: Array, required: true }, // [{code, label, isWon, isLost, count, sumRappen, moreHref, cards}], sumRappen null for a Mitarbeiter (S33)
    lostReasons: { type: Array, required: true }, // [{value, label}]
    packages: { type: Array, required: true }, // [{value, label}], what a deal can sell
    labels: { type: Object, required: true },
});

const columns = ref(props.columns);
const announcement = ref('');
const failure = ref(null);
const dragged = ref(null);
const lostPrompt = ref(null);
const lostReason = ref('');
const lostFailure = ref('');
const lostField = ref(null);
const winPrompt = ref(null); // {card, from, keyboard}
const winPackage = ref('');
const winAmount = ref('');
const winFailure = ref({ fields: {}, message: null });
const winBusy = ref(false);
const winPackageField = ref(null);
const winAmountField = ref(null);
const board = ref(null);
const reloadHref = window.location.href.split('#')[0];

// A second move of a card before the first has answered would send a stale `expected`.
const inFlight = new Set();

const lostColumn = computed(() => columns.value.find(({ isLost }) => isLost));
const lostText = computed(() => props.labels.lostText.replace('%deal', lostPrompt.value?.card.company ?? ''));

const openFigure = computed(() => {
    const open = columns.value.filter(({ isWon, isLost }) => !isWon && !isLost);
    const count = open.reduce((total, column) => total + column.count, 0);
    const sum = open.reduce((total, column) => total + column.sumRappen, 0);
    // No open deal has a price yet: the sum is unknown, not zero.
    const [one, other] = sum === 0 && count > 0 ? ['openCountOne', 'openCountOther'] : ['openOne', 'openOther'];
    const label = props.labels[count === 1 ? one : other];

    return label.replace('%sum', formatChf(sum)).replace('%n', groupDigits(count));
});

// The head sits in the page, outside the island.
watch(openFigure, (text) => {
    const figure = document.querySelector('[data-deal-open]');
    if (figure) {
        figure.textContent = text;
    }
});

// So do the filters, which have no button (R-132).
const filters = document.querySelector('.deal-header__filters');
const applyFilters = () => filters.requestSubmit();
onMounted(() => filters?.addEventListener('change', applyFilters));
onBeforeUnmount(() => filters?.removeEventListener('change', applyFilters));

const columnOf = (code) => columns.value.find((column) => column.code === code);

// The next stage, capped at won, and none from won or lost (`Pipeline.dc.html`).
function nextOf(column) {
    if (column.isWon || column.isLost) {
        return null;
    }

    return columns.value.slice(columns.value.indexOf(column) + 1).find(({ isLost }) => !isLost) ?? null;
}

const targetsOf = (column) => columns.value.filter(({ code }) => code !== column.code);

function place(card, from, to, index) {
    from.cards.splice(from.cards.indexOf(card), 1);
    to.cards.splice(index, 0, card);
    from.count -= 1;
    to.count += 1;
    if (from.sumRappen !== null) {
        from.sumRappen -= card.amountRappen ?? 0;
        to.sumRappen += card.amountRappen ?? 0;
    }
}

// A keyed move takes the focused button out of the document.
async function refocus(card) {
    await nextTick();
    board.value?.querySelector(`[data-deal="${card.id}"] [data-deal-focus]`)?.focus();
}

function ask(card, from) {
    lostReason.value = '';
    lostFailure.value = '';
    lostPrompt.value = { card, from };
}

function askWin(card, from, keyboard) {
    winPackage.value = card.package?.code ?? '';
    winAmount.value = card.amountRappen === null ? '' : formatChf(card.amountRappen);
    winFailure.value = { fields: {}, message: null };
    winPrompt.value = { card, from, keyboard };
}

function announceMove(card, to) {
    announcement.value = props.labels.moved.replace('%deal', card.company).replace('%stage', to.label);
}

async function move(card, fromCode, toCode, { reason = null, keyboard = true } = {}) {
    const from = columnOf(fromCode);
    const to = columnOf(toCode);
    if (from === to || inFlight.has(card.id)) {
        return;
    }
    if (to.isLost && reason === null) {
        ask(card, from.code);

        return;
    }
    if (to.isWon) {
        askWin(card, from.code, keyboard);

        return;
    }

    const index = from.cards.indexOf(card);
    inFlight.add(card.id);
    failure.value = null;
    announcement.value = '';
    place(card, from, to, 0);
    if (keyboard) {
        refocus(card);
    }

    try {
        const answer = await adminFetch(card.stageUrl, {
            method: 'PATCH',
            body: { stage: to.code, expected: from.code, lostReason: reason },
        });
        card.closedOn = answer.closedOn;
        card.since = props.labels.sinceToday;
        card.lostReason = reason;
        announceMove(card, to);
    } catch (error) {
        place(card, to, from, index);
        failure.value = failureOf(error, props.labels);
        announcement.value = props.labels.movedBack.replace('%deal', card.company).replace('%stage', from.label);
        if (keyboard) {
            refocus(card);
        }
    } finally {
        inFlight.delete(card.id);
    }
}

function onDrop(target) {
    if (dragged.value !== null) {
        move(dragged.value.card, dragged.value.from, target.code, { keyboard: false });
    }
    dragged.value = null;
}

function closePrompt() {
    lostPrompt.value = null;
}

async function confirmLost() {
    if (lostReason.value === '') {
        lostFailure.value = props.labels.lostRequired;
        await nextTick();
        lostField.value?.focus();

        return;
    }

    const { card, from } = lostPrompt.value;
    closePrompt();
    move(card, from, lostColumn.value.code, { reason: lostReason.value });
}

// UiModal comes back from a close while it is busy, so busy ends before the prompt does.
function closeWin() {
    winBusy.value = false;
    winPrompt.value = null;
}

async function confirmWin() {
    if (winBusy.value) {
        return;
    }

    const { card, from: fromCode, keyboard } = winPrompt.value;
    const from = columnOf(fromCode);
    const to = columns.value.find(({ isWon }) => isWon);
    winBusy.value = true;
    winFailure.value = { fields: {}, message: null };
    inFlight.add(card.id);
    failure.value = null;
    announcement.value = '';

    try {
        const answer = await adminFetch(card.winUrl, {
            method: 'POST',
            body: { package: winPackage.value, amount: winAmount.value, expected: from.code },
        });
        // First with the old amount, which is the one the column it leaves holds.
        place(card, from, to, 0);
        if (to.sumRappen !== null) {
            to.sumRappen += (answer.amountRappen ?? 0) - (card.amountRappen ?? 0);
        }
        Object.assign(card, { package: answer.package, amountRappen: answer.amountRappen, closedOn: answer.closedOn, lostReason: null });
        announceMove(card, to);
        closeWin();
        if (keyboard) {
            refocus(card);
        }
    } catch (error) {
        const refused = formFailure(error, props.labels, ['package', 'amount']);
        if (refused.reload) {
            closeWin();
            failure.value = refused;

            return;
        }
        winBusy.value = false;
        winFailure.value = refused;
        await nextTick();
        if (refused.fields.package) {
            winPackageField.value?.focus();
        } else if (refused.fields.amount) {
            winAmountField.value?.focus();
        }
    } finally {
        inFlight.delete(card.id);
    }
}
</script>

<template>
  <div
    ref="board"
    class="deal-board"
  >
    <p
      v-if="failure"
      class="form-error"
      role="alert"
    >
      {{ failure.message }}
      <a
        v-if="failure.reload"
        :href="reloadHref"
      >{{ labels.reload }}</a>
    </p>
    <div class="kanban">
      <DealColumn
        v-for="column in columns"
        :key="column.code"
        :column="column"
        :next="nextOf(column)"
        :targets="targetsOf(column)"
        :lost-reasons="lostReasons"
        :labels="labels"
        :dragged-id="dragged?.card.id ?? null"
        @move="(card, code) => move(card, column.code, code)"
        @drop="onDrop(column)"
        @dragstart="dragged = { card: $event, from: column.code }"
        @dragend="dragged = null"
      />
    </div>
    <p
      class="visually-hidden"
      role="status"
    >
      {{ announcement }}
    </p>
    <UiModal
      id="deal-lost"
      :title="labels.lostTitle"
      :close-label="labels.lostClose"
      :open="lostPrompt !== null"
      @close="closePrompt"
    >
      <form
        id="deal-lost-form"
        class="form"
        novalidate
        @submit.prevent="confirmLost"
      >
        <p>{{ lostText }}</p>
        <div class="field">
          <label for="deal-lost-reason">{{ labels.lostReason }}</label>
          <select
            id="deal-lost-reason"
            ref="lostField"
            v-model="lostReason"
            class="field__input"
            autofocus
            :aria-invalid="lostFailure ? 'true' : undefined"
            :aria-describedby="lostFailure ? 'deal-lost-error' : undefined"
            @change="lostFailure = ''"
          >
            <option value="">
              {{ labels.lostChoose }}
            </option>
            <option
              v-for="reason in lostReasons"
              :key="reason.value"
              :value="reason.value"
            >
              {{ reason.label }}
            </option>
          </select>
          <p
            v-if="lostFailure"
            id="deal-lost-error"
            class="field__error"
            role="alert"
          >
            {{ lostFailure }}
          </p>
        </div>
      </form>
      <template #footer>
        <UiButton
          :label="labels.lostCancel"
          variant="ghost"
          @click="closePrompt"
        />
        <UiButton
          :label="labels.lostConfirm"
          variant="primary"
          type="submit"
          form="deal-lost-form"
        />
      </template>
    </UiModal>
    <UiModal
      id="deal-win"
      :title="labels.winTitle"
      :close-label="labels.winClose"
      :open="winPrompt !== null"
      :busy="winBusy"
      @close="closeWin"
    >
      <form
        id="deal-win-form"
        class="form"
        novalidate
        @submit.prevent="confirmWin"
      >
        <p
          v-if="winFailure.message"
          class="form-error"
          role="alert"
        >
          {{ winFailure.message }}
        </p>
        <p>{{ labels.winText }}</p>
        <p class="form-hint">
          {{ labels.winRequired }}
        </p>
        <div class="field">
          <label for="deal-win-package">{{ labels.winPackage }}<span
            class="field__required"
            aria-hidden="true"
          >*</span></label>
          <select
            id="deal-win-package"
            ref="winPackageField"
            v-model="winPackage"
            class="field__input"
            required
            autofocus
            :aria-invalid="winFailure.fields.package ? 'true' : undefined"
            :aria-describedby="winFailure.fields.package ? 'deal-win-package-error' : undefined"
          >
            <option value="">
              {{ labels.winChoose }}
            </option>
            <option
              v-for="sold in packages"
              :key="sold.value"
              :value="sold.value"
            >
              {{ sold.label }}
            </option>
          </select>
          <p
            v-if="winFailure.fields.package"
            id="deal-win-package-error"
            class="field__error"
            role="alert"
          >
            {{ winFailure.fields.package }}
          </p>
        </div>
        <div class="field">
          <label for="deal-win-amount">{{ labels.winAmount }}<span
            class="field__required"
            aria-hidden="true"
          >*</span></label>
          <input
            id="deal-win-amount"
            ref="winAmountField"
            v-model="winAmount"
            class="field__input"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            required
            :aria-invalid="winFailure.fields.amount ? 'true' : undefined"
            :aria-describedby="winFailure.fields.amount ? 'deal-win-amount-error' : undefined"
          >
          <p
            v-if="winFailure.fields.amount"
            id="deal-win-amount-error"
            class="field__error"
            role="alert"
          >
            {{ winFailure.fields.amount }}
          </p>
        </div>
      </form>
      <template #footer>
        <UiButton
          :label="labels.winCancel"
          variant="ghost"
          :aria-disabled="winBusy ? 'true' : undefined"
          @click="winBusy || closeWin()"
        />
        <UiButton
          :label="labels.winConfirm"
          variant="primary"
          type="submit"
          form="deal-win-form"
          :aria-disabled="winBusy ? 'true' : undefined"
        />
      </template>
    </UiModal>
  </div>
</template>

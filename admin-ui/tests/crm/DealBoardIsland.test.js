import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DealBoardIsland from '../../src/islands/DealBoardIsland.vue';

const labels = {
    openOne: 'Offen: CHF %sum · 1 Deal',
    openOther: 'Offen: CHF %sum · %n Deals',
    openCountOne: 'Offen: 1 Deal',
    openCountOther: 'Offen: %n Deals',
    sum: 'CHF %sum',
    more: '+ %n weitere',
    next: 'Weiter →',
    nextTo: '%deal nach %stage verschieben',
    moveOf: '%deal verschieben nach',
    moved: '%deal ist jetzt in %stage.',
    movedBack: '%deal bleibt in %stage.',
    closesOn: 'Abschluss %date',
    closeOverdue: 'Abschluss überfällig',
    noTask: 'Kein nächster Schritt',
    taskDue: 'Fällig %date',
    taskOverdue: 'Überfällig, %date',
    sinceToday: 'In dieser Phase seit heute',
    wonOn: 'Gewonnen %date',
    lostBecause: 'Verloren: %reason',
    owner: 'Zuständig: %name',
    noOwner: 'Ohne Zuständige',
    lostTitle: 'Deal verloren',
    lostText: '%deal wandert nach Verloren. Warum?',
    lostReason: 'Grund',
    lostChoose: 'Bitte wählen',
    lostRequired: 'Bitte einen Grund wählen.',
    lostConfirm: 'Verschieben',
    lostCancel: 'Abbrechen',
    lostClose: 'Schliessen',
    winTitle: 'Deal gewonnen',
    winText: 'Stimmen Paket und Preis?',
    winRequired: 'Felder mit * sind Pflichtfelder.',
    winPackage: 'Paket',
    winChoose: 'Bitte wählen',
    winAmount: 'Preis ohne MWST',
    winConfirm: 'Als gewonnen speichern',
    winCancel: 'Abbrechen',
    winClose: 'Schliessen',
    stale: 'Dieser Deal wurde inzwischen verschoben.',
    notFound: 'Dieser Deal existiert nicht mehr.',
    reload: 'Seite neu laden',
    sessionGone: 'Sitzung abgelaufen.',
    forbidden: 'Sitzung abgelaufen.',
    error: 'Verschieben nicht möglich.',
};

function card(id, overrides = {}) {
    return {
        id,
        company: `Location ${id}`,
        href: `/admin/crm/deals/${id}`,
        stageUrl: `/admin/api/crm/deals/${id}/stage`,
        winUrl: `/admin/api/crm/deals/${id}/win`,
        package: null,
        amountRappen: 100000,
        expectedCloseOn: '2026-11-15',
        closeOverdue: false,
        closedOn: null,
        lostReason: null,
        ownerName: 'Andrea Keller',
        ownerInitials: 'AK',
        task: null,
        since: 'In dieser Phase seit 3 Tagen',
        ...overrides,
    };
}

function column(code, label, cards = [], overrides = {}) {
    return {
        code,
        label,
        isWon: false,
        isLost: false,
        count: cards.length,
        sumRappen: cards.reduce((sum, { amountRappen }) => sum + (amountRappen ?? 0), 0),
        moreHref: `/admin/crm/deals?ansicht=liste&stage=${code}`,
        cards,
        ...overrides,
    };
}

function board(overrides = {}) {
    return [
        column('new', 'Neu', [card('a'), card('b', { amountRappen: null })], overrides.new),
        column('offer', 'Angebot', [], overrides.offer),
        column('won', 'Gewonnen', [card('w', { closedOn: '2026-10-21' })], { isWon: true, ...overrides.won }),
        column('lost', 'Verloren', [card('l', { lostReason: 'budget' })], { isLost: true, ...overrides.lost }),
    ];
}

const lostReasons = [{ value: 'budget', label: 'Budget' }, { value: 'other', label: 'Anderer Grund' }];
const packages = [{ value: 'standard', label: 'Standard' }, { value: 'premium', label: 'Premium' }];

function json(body, status = 200) {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function island(overrides) {
    return mount(DealBoardIsland, { props: { columns: board(overrides), lostReasons, packages, labels }, attachTo: document.body });
}

const columnOf = (wrapper, code) => wrapper.get(`[data-column="${code}"]`);
const cardOf = (wrapper, id) => wrapper.get(`[data-deal="${id}"]`);
const cardsIn = (wrapper, code) => columnOf(wrapper, code).findAll('[data-deal]').map((element) => element.attributes('data-deal'));
const status = (wrapper) => wrapper.get('[role="status"]').text();
const next = (wrapper, id) => cardOf(wrapper, id).get('[data-deal-focus]');

async function drag(wrapper, id, target) {
    const setData = vi.fn();
    await cardOf(wrapper, id).trigger('dragstart', { dataTransfer: { setData } });
    await columnOf(wrapper, target).trigger('dragenter');
    await columnOf(wrapper, target).trigger('drop');

    return setData;
}

function stubFetch(answer) {
    const fetch = vi.fn(answer);
    vi.stubGlobal('fetch', fetch);

    return fetch;
}

const sent = (fetch, call = 0) => JSON.parse(fetch.mock.calls[call][1].body);

const wonWith = (amountRappen) => ({ stage: 'won', closedOn: '2026-11-01', package: { code: 'premium', label: 'Premium' }, amountRappen });
const winIsOpen = (wrapper) => wrapper.get('#deal-win').attributes('open') !== undefined;
const winValues = (wrapper) => [wrapper.get('#deal-win-package').element.value, wrapper.get('#deal-win-amount').element.value];

async function win(wrapper, { package: sold, amount }) {
    await wrapper.get('#deal-win-package').setValue(sold);
    await wrapper.get('#deal-win-amount').setValue(amount);
    await wrapper.get('#deal-win-form').trigger('submit');
    await flushPromises();
}

describe('DealBoardIsland', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.unstubAllGlobals();
    });

    it('shows the columns with their server totals and the cards', () => {
        const wrapper = island({ new: { count: 150, sumRappen: 123450 } });

        expect(columnOf(wrapper, 'new').get('h2').text()).toBe('Neu');
        expect(columnOf(wrapper, 'new').get('.pill').text()).toBe('150');
        expect(columnOf(wrapper, 'new').get('.deal-column__sum').text()).toBe("CHF 1'234.50");
        expect(cardOf(wrapper, 'a').get('.kanban-card__title').text()).toBe('Location a');
        expect(cardOf(wrapper, 'a').text()).toContain("CHF 1'000");
        expect(cardOf(wrapper, 'a').text()).toContain('Abschluss 15.11.2026');
        expect(cardOf(wrapper, 'w').text()).toContain('Gewonnen 21.10.2026');
        expect(cardOf(wrapper, 'l').text()).toContain('Verloren: Budget');
    });

    it('says on a card that nobody has the deal', () => {
        const wrapper = mount(DealBoardIsland, {
            props: { columns: [column('new', 'Neu', [card('a'), card('b', { ownerName: null, ownerInitials: null })])], lostReasons, packages, labels },
        });

        expect(cardOf(wrapper, 'a').text()).not.toContain('Ohne Zuständige');
        expect(cardOf(wrapper, 'b').text()).toContain('Ohne Zuständige');
    });

    it('shows the next task with its due day, and the days in the phase', () => {
        const wrapper = mount(DealBoardIsland, {
            props: {
                columns: [column('new', 'Neu', [
                    card('a', { task: { title: 'Nachfassen', dueOn: '2027-01-04', overdue: false } }),
                    card('b', { task: { title: 'Anrufen', dueOn: '2026-12-31', overdue: true }, closeOverdue: true }),
                    card('c'),
                ])],
                lostReasons,
                packages,
                labels,
            },
        });

        expect(cardOf(wrapper, 'a').get('.deal-card__task').text()).toContain('Nachfassen');
        expect(cardOf(wrapper, 'a').get('.deal-card__task .pill').text()).toBe('Fällig 04.01.2027');
        expect(cardOf(wrapper, 'a').find('.pill--amber').exists()).toBe(false);
        expect(cardOf(wrapper, 'a').text()).toContain('In dieser Phase seit 3 Tagen');
        expect(cardOf(wrapper, 'b').findAll('.pill--amber').map((pill) => pill.text())).toEqual(['Überfällig, 31.12.2026', 'Abschluss überfällig']);
        expect(cardOf(wrapper, 'c').text()).toContain('Kein nächster Schritt');
    });

    it('shows no next step on a closed card', () => {
        const closed = { task: { title: 'Nachfassen', dueOn: '2026-12-31', overdue: true }, closeOverdue: true };
        const wrapper = island({ won: { cards: [card('w', closed)] }, lost: { cards: [card('l', closed)] } });

        for (const id of ['w', 'l']) {
            expect(cardOf(wrapper, id).find('.deal-card__task, .deal-card__note, .deal-card__overdue').exists()).toBe(false);
        }
    });

    it('starts the days in the phase again after a move, not after a failed one', async () => {
        const answers = [json({ stage: 'offer', closedOn: null }), json({}, 500)];
        stubFetch(async () => answers.shift());
        const wrapper = island();

        await next(wrapper, 'a').trigger('click');
        await flushPromises();
        expect(cardOf(wrapper, 'a').text()).toContain('In dieser Phase seit heute');

        await next(wrapper, 'b').trigger('click');
        await flushPromises();
        expect(cardsIn(wrapper, 'new')).toEqual(['b']);
        expect(cardOf(wrapper, 'b').text()).toContain('In dieser Phase seit 3 Tagen');
    });

    it('submits the filters of the page head when one changes', () => {
        document.body.innerHTML = '<form class="deal-header__filters"><select><option>Meine Deals</option></select></form>';
        const form = document.querySelector('form');
        form.requestSubmit = vi.fn();
        const change = () => form.querySelector('select').dispatchEvent(new Event('change', { bubbles: true }));
        const wrapper = island();

        change();
        expect(form.requestSubmit).toHaveBeenCalledTimes(1);

        wrapper.unmount();
        change();
        expect(form.requestSubmit).toHaveBeenCalledTimes(1);
    });

    it('links a capped column to the list', () => {
        const wrapper = island({ new: { count: 102 } });

        expect(columnOf(wrapper, 'new').get('.deal-column__more').text()).toBe('+ 100 weitere');
        expect(columnOf(wrapper, 'new').get('.deal-column__more').attributes('href')).toBe('/admin/crm/deals?ansicht=liste&stage=new');
        expect(columnOf(wrapper, 'offer').find('.deal-column__more').exists()).toBe(false);
    });

    it('moves a dragged card and tells the browser what is dragged', async () => {
        const fetch = stubFetch(async () => json({ stage: 'offer', closedOn: null }));
        const wrapper = island();

        const setData = await drag(wrapper, 'a', 'offer');
        await flushPromises();

        expect(setData).toHaveBeenCalledWith('text/plain', 'a');
        expect(cardsIn(wrapper, 'offer')).toEqual(['a']);
        expect(cardsIn(wrapper, 'new')).toEqual(['b']);
        expect(fetch.mock.calls[0][0]).toBe('/admin/api/crm/deals/a/stage');
        expect(fetch.mock.calls[0][1].method).toBe('PATCH');
        expect(sent(fetch)).toEqual({ stage: 'offer', expected: 'new', lostReason: null });
    });

    it('sends nothing for a drop on its own column', async () => {
        const fetch = stubFetch(async () => json({}));
        const wrapper = island();

        await drag(wrapper, 'a', 'new');
        await flushPromises();

        expect(fetch).not.toHaveBeenCalled();
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
    });

    it('ignores a drop that is no card of the board', async () => {
        const fetch = stubFetch(async () => json({}));
        const wrapper = island();

        await columnOf(wrapper, 'offer').trigger('drop');

        expect(fetch).not.toHaveBeenCalled();
    });

    it('moves a card a step with Weiter and keeps the focus on it', async () => {
        stubFetch(async () => json({ stage: 'offer', closedOn: null }));
        const wrapper = island();

        expect(next(wrapper, 'a').attributes('aria-label')).toBe('Location a nach Angebot verschieben');
        await next(wrapper, 'a').trigger('click');
        await flushPromises();

        expect(cardsIn(wrapper, 'offer')).toEqual(['a']);
        expect(document.activeElement).toBe(next(wrapper, 'a').element);
        expect(next(wrapper, 'a').attributes('aria-label')).toBe('Location a nach Gewonnen verschieben');
    });

    it('offers Weiter up to won, never to lost and never from won or lost', () => {
        const wrapper = island();

        expect(cardOf(wrapper, 'w').text()).not.toContain('Weiter');
        expect(cardOf(wrapper, 'l').text()).not.toContain('Weiter');
        expect(cardOf(wrapper, 'a').text()).toContain('Weiter');
    });

    it('moves a card through the menu, which is no role=menu', async () => {
        const fetch = stubFetch(async () => json(wonWith(240000)));
        const wrapper = island();

        const menu = cardOf(wrapper, 'a').get('.dropdown');
        expect(menu.attributes('popover')).toBeDefined();
        expect(menu.attributes('role')).toBeUndefined();
        expect(cardOf(wrapper, 'a').get('[popovertarget]').attributes('popovertarget')).toBe(menu.attributes('id'));
        expect(menu.findAll('[data-deal-target]').map((item) => item.text())).toEqual(['Angebot', 'Gewonnen', 'Verloren']);

        await menu.get('[data-deal-target="won"]').trigger('click');
        expect(winIsOpen(wrapper)).toBe(true);
        expect(fetch).not.toHaveBeenCalled();
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);

        await win(wrapper, { package: 'premium', amount: "2'400" });

        expect(fetch.mock.calls[0][0]).toBe('/admin/api/crm/deals/a/win');
        expect(fetch.mock.calls[0][1].method).toBe('POST');
        expect(sent(fetch)).toEqual({ package: 'premium', amount: "2'400", expected: 'new' });
        expect(winIsOpen(wrapper)).toBe(false);
        expect(cardsIn(wrapper, 'won')).toEqual(['a', 'w']);
        expect(cardOf(wrapper, 'a').text()).toContain('Premium');
        expect(cardOf(wrapper, 'a').text()).toContain("CHF 2'400");
        expect(status(wrapper)).toBe('Location a ist jetzt in Gewonnen.');
        expect(cardOf(wrapper, 'a').text()).toContain('Gewonnen 01.11.2026');
        expect(document.activeElement).toBe(cardOf(wrapper, 'a').get('[data-deal-focus]').element);
    });

    it('asks for the reason before it moves a card to lost', async () => {
        const fetch = stubFetch(async () => json({ stage: 'lost', closedOn: '2026-11-01' }));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="lost"]').trigger('click');

        expect(fetch).not.toHaveBeenCalled();
        expect(wrapper.get('dialog').attributes('open')).toBeDefined();
        expect(wrapper.get('dialog').text()).toContain('Location a wandert nach Verloren.');
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);

        await wrapper.get('#deal-lost-form').trigger('submit');
        expect(wrapper.get('#deal-lost-error').text()).toBe('Bitte einen Grund wählen.');
        expect(fetch).not.toHaveBeenCalled();

        await wrapper.get('#deal-lost-reason').setValue('budget');
        await wrapper.get('#deal-lost-form').trigger('submit');
        await flushPromises();

        expect(sent(fetch)).toEqual({ stage: 'lost', expected: 'new', lostReason: 'budget' });
        expect(cardsIn(wrapper, 'lost')).toEqual(['a', 'l']);
        expect(cardOf(wrapper, 'a').text()).toContain('Verloren: Budget');
        expect(wrapper.get('dialog').attributes('open')).toBeUndefined();
    });

    it('asks for the reason on a drag to lost too, and a cancel leaves the card', async () => {
        const fetch = stubFetch(async () => json({}));
        const wrapper = island();

        await drag(wrapper, 'a', 'lost');
        expect(wrapper.get('dialog').attributes('open')).toBeDefined();

        await wrapper.get('.modal__footer .btn--ghost').trigger('click');
        await flushPromises();

        expect(wrapper.get('dialog').attributes('open')).toBeUndefined();
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('sends the prompt from its button, which sits outside the form', async () => {
        const fetch = stubFetch(async () => json({ stage: 'lost', closedOn: '2026-11-01' }));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="lost"]').trigger('click');
        await wrapper.get('#deal-lost-reason').setValue('budget');

        const submit = wrapper.get('#deal-lost button[type="submit"]');
        expect(submit.attributes('form')).toBe('deal-lost-form');
        await submit.trigger('click');
        await flushPromises();

        expect(sent(fetch)).toEqual({ stage: 'lost', expected: 'new', lostReason: 'budget' });
    });

    it('opens the prompt on the reason and goes back to it after a refusal', async () => {
        stubFetch(async () => json({}));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="lost"]').trigger('click');
        const reason = wrapper.get('#deal-lost-reason');
        expect(reason.attributes('autofocus')).toBeDefined();

        await wrapper.get('#deal-lost-form').trigger('submit');
        await flushPromises();

        expect(document.activeElement).toBe(reason.element);
        expect(reason.attributes('aria-describedby')).toBe('deal-lost-error');
    });

    it('drops the prompt\'s error once a reason is picked', async () => {
        stubFetch(async () => json({}));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="lost"]').trigger('click');
        await wrapper.get('#deal-lost-form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('#deal-lost-error').exists()).toBe(true);

        await wrapper.get('#deal-lost-reason').setValue('budget');

        expect(wrapper.find('#deal-lost-error').exists()).toBe(false);
        expect(wrapper.get('#deal-lost-reason').attributes('aria-invalid')).toBeUndefined();
    });

    it('moves a won deal back to an open stage and forgets the close', async () => {
        const fetch = stubFetch(async () => json({ stage: 'offer', closedOn: null }));
        const wrapper = island();

        await cardOf(wrapper, 'w').get('[data-deal-target="offer"]').trigger('click');
        await flushPromises();

        expect(sent(fetch)).toEqual({ stage: 'offer', expected: 'won', lostReason: null });
        expect(cardsIn(wrapper, 'offer')).toEqual(['w']);
        expect(cardOf(wrapper, 'w').text()).not.toContain('Gewonnen 21.10.2026');
        expect(cardOf(wrapper, 'w').text()).toContain('Abschluss 15.11.2026');
        expect(columnOf(wrapper, 'won').get('.pill').text()).toBe('0');
    });

    it('moves a lost deal back to an open stage without asking and forgets the reason', async () => {
        const fetch = stubFetch(async () => json({ stage: 'new', closedOn: null }));
        const wrapper = island();

        await cardOf(wrapper, 'l').get('[data-deal-target="new"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('#deal-lost').attributes('open')).toBeUndefined();
        expect(sent(fetch)).toEqual({ stage: 'new', expected: 'lost', lostReason: null });
        expect(cardsIn(wrapper, 'new')).toEqual(['l', 'a', 'b']);
        expect(cardOf(wrapper, 'l').text()).not.toContain('Verloren: Budget');
        expect(cardOf(wrapper, 'l').text()).toContain('Abschluss 15.11.2026');
    });

    it('rolls a failed move back to its place and says so', async () => {
        stubFetch(async () => new Response('', { status: 500 }));
        const wrapper = island({ lost: {} });

        await next(wrapper, 'b').trigger('click');
        await flushPromises();

        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
        expect(cardsIn(wrapper, 'offer')).toEqual([]);
        expect(columnOf(wrapper, 'new').get('.pill').text()).toBe('2');
        expect(wrapper.get('[role="alert"]').text()).toBe('Verschieben nicht möglich.');
        expect(status(wrapper)).toBe('Location b bleibt in Neu.');
        expect(document.activeElement).toBe(next(wrapper, 'b').element);
    });

    it('keeps a closed card\'s close and reason through a rollback', async () => {
        stubFetch(async () => new Response('', { status: 500 }));
        const wrapper = island();

        await cardOf(wrapper, 'w').get('[data-deal-target="offer"]').trigger('click');
        await cardOf(wrapper, 'l').get('[data-deal-target="offer"]').trigger('click');
        await flushPromises();

        expect(cardOf(wrapper, 'w').text()).toContain('Gewonnen 21.10.2026');
        expect(cardOf(wrapper, 'l').text()).toContain('Verloren: Budget');
    });

    it('puts the figure of the head back after a rollback', async () => {
        document.body.innerHTML = '<span data-deal-open>Offen: CHF 1\'000 · 2 Deals</span>';
        let finish;
        stubFetch(() => new Promise((resolve) => { finish = resolve; }));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="lost"]').trigger('click');
        await wrapper.get('#deal-lost-reason').setValue('budget');
        await wrapper.get('#deal-lost-form').trigger('submit');
        await flushPromises();
        expect(document.querySelector('[data-deal-open]').textContent).toBe('Offen: 1 Deal');

        finish(new Response('', { status: 500 }));
        await flushPromises();

        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
        expect(document.querySelector('[data-deal-open]').textContent).toBe('Offen: CHF 1\'000 · 2 Deals');
    });

    it('offers a reload link when another person moved the deal', async () => {
        stubFetch(async () => json({ errors: { '': ['stale'] } }, 409));
        const wrapper = island();

        await next(wrapper, 'a').trigger('click');
        await flushPromises();

        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
        expect(wrapper.get('[role="alert"]').text()).toContain('Dieser Deal wurde inzwischen verschoben.');
        expect(wrapper.get('[role="alert"] a').text()).toBe('Seite neu laden');
    });

    it('keeps the heads true through a move and its rollback', async () => {
        let answer = json({ stage: 'offer', closedOn: null });
        stubFetch(async () => answer);
        const wrapper = island({ new: { count: 50, sumRappen: 900000 } });

        await next(wrapper, 'a').trigger('click');
        await flushPromises();

        expect(columnOf(wrapper, 'new').get('.pill').text()).toBe('49');
        expect(columnOf(wrapper, 'new').get('.deal-column__sum').text()).toBe("CHF 8'000");
        expect(columnOf(wrapper, 'offer').get('.deal-column__sum').text()).toBe("CHF 1'000");

        answer = new Response('', { status: 500 });
        await cardOf(wrapper, 'a').get('[data-deal-target="new"]').trigger('click');
        await flushPromises();

        expect(columnOf(wrapper, 'offer').get('.deal-column__sum').text()).toBe("CHF 1'000");
        expect(columnOf(wrapper, 'new').get('.deal-column__sum').text()).toBe("CHF 8'000");
        expect(columnOf(wrapper, 'new').get('.pill').text()).toBe('49');
    });

    it('counts a deal without an amount as nothing', async () => {
        stubFetch(async () => json({ stage: 'offer', closedOn: null }));
        const wrapper = island();

        await next(wrapper, 'b').trigger('click');
        await flushPromises();

        expect(columnOf(wrapper, 'new').get('.deal-column__sum').text()).toBe("CHF 1'000");
        expect(columnOf(wrapper, 'offer').find('.deal-column__sum').exists()).toBe(false);
    });

    it('shows a sum of zero for an empty column and none for deals without a price', () => {
        const wrapper = island({ new: { cards: [card('b', { amountRappen: null })], count: 1, sumRappen: 0 } });

        expect(columnOf(wrapper, 'offer').get('.deal-column__sum').text()).toBe('CHF 0');
        expect(columnOf(wrapper, 'new').find('.deal-column__sum').exists()).toBe(false);
        expect(cardOf(wrapper, 'b').text()).not.toContain('CHF');
    });

    it('counts the open deals in the head while none has a price, and shows zero when none is open', async () => {
        document.body.innerHTML = '<span data-deal-open>Offen: 2 Deals</span>';
        stubFetch(async () => json(wonWith(240000)));
        const unpriced = ['a', 'b'].map((id) => card(id, { amountRappen: null }));
        const wrapper = island({ new: { cards: unpriced, count: 2, sumRappen: 0 } });
        const head = document.querySelector('[data-deal-open]');

        await next(wrapper, 'a').trigger('click');
        await flushPromises();
        expect(head.textContent).toBe('Offen: 2 Deals');

        for (const [id, figure] of [['a', 'Offen: 1 Deal'], ['b', 'Offen: CHF 0 · 0 Deals']]) {
            await cardOf(wrapper, id).get('[data-deal-target="won"]').trigger('click');
            await win(wrapper, { package: 'premium', amount: '2400' });
            expect(head.textContent).toBe(figure);
        }
    });

    it('moves the sums with the old price out and the new price in when a deal is won', async () => {
        document.body.innerHTML = '<span data-deal-open>Offen: CHF 1\'000 · 2 Deals</span>';
        stubFetch(async () => json(wonWith(240000)));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '2400' });

        expect(document.querySelector('[data-deal-open]').textContent).toBe('Offen: 1 Deal');
        expect(columnOf(wrapper, 'new').find('.deal-column__sum').exists()).toBe(false);
        expect(columnOf(wrapper, 'won').get('.deal-column__sum').text()).toBe("CHF 3'400");
    });

    it('shows no sum when the server sends none, also after a move and a rollback', async () => {
        document.body.innerHTML = '<span data-deal-open>Offen: 2 Deals</span>';
        let answer = json(wonWith(240000));
        stubFetch(async () => answer);
        const withoutSum = { sumRappen: null };
        const wrapper = mount(DealBoardIsland, {
            props: {
                columns: board({ new: withoutSum, offer: withoutSum, won: withoutSum, lost: withoutSum }),
                lostReasons,
                packages,
                labels: { ...labels, openOne: 'Offen: 1 Deal', openOther: 'Offen: %n Deals' },
            },
            attachTo: document.body,
        });

        expect(wrapper.find('.deal-column__sum').exists()).toBe(false);
        expect(cardOf(wrapper, 'a').text()).toContain("CHF 1'000");

        await cardOf(wrapper, 'a').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '2400' });

        expect(cardsIn(wrapper, 'won')).toEqual(['a', 'w']);
        expect(cardOf(wrapper, 'a').text()).toContain("CHF 2'400");

        expect(columnOf(wrapper, 'new').get('.pill').text()).toBe('1');
        expect(wrapper.find('.deal-column__sum').exists()).toBe(false);
        expect(document.querySelector('[data-deal-open]').textContent).toBe('Offen: 1 Deal');

        answer = new Response('', { status: 500 });
        await next(wrapper, 'b').trigger('click');
        await flushPromises();

        expect(cardsIn(wrapper, 'new')).toEqual(['b']);
        expect(wrapper.find('.deal-column__sum').exists()).toBe(false);
    });

    it('announces a move', async () => {
        stubFetch(async () => json({ stage: 'offer', closedOn: null }));
        const wrapper = island();

        await next(wrapper, 'a').trigger('click');
        await flushPromises();

        expect(status(wrapper)).toBe('Location a ist jetzt in Angebot.');
    });

    it.each([
        ['a drop', (wrapper) => drag(wrapper, 'o', 'won')],
        ['Weiter', (wrapper) => next(wrapper, 'o').trigger('click')],
        ['the menu', (wrapper) => cardOf(wrapper, 'o').get('[data-deal-target="won"]').trigger('click')],
    ])('asks for package and price through %s, filled with the deal\'s', async (_way, start) => {
        const fetch = stubFetch(async () => json({}));
        const offer = card('o', { package: { code: 'standard', label: 'Standard' } });
        const wrapper = island({ offer: { cards: [offer], count: 1 } });

        await start(wrapper);
        await flushPromises();

        expect(winIsOpen(wrapper)).toBe(true);
        expect(winValues(wrapper)).toEqual(['standard', "1'000"]);
        expect(wrapper.get('#deal-win-form .form-hint').text()).toBe('Felder mit * sind Pflichtfelder.');
        expect(wrapper.findAll('#deal-win-package option').map((option) => option.text())).toEqual(['Bitte wählen', 'Standard', 'Premium']);
        expect(fetch).not.toHaveBeenCalled();
        expect(cardsIn(wrapper, 'offer')).toEqual(['o']);
    });

    it('leaves the card where it is when the win is cancelled, and forgets what was typed', async () => {
        const fetch = stubFetch(async () => json({}));
        const wrapper = island();

        await cardOf(wrapper, 'b').get('[data-deal-target="won"]').trigger('click');
        expect(winValues(wrapper)).toEqual(['', '']);
        await wrapper.get('#deal-win-amount').setValue('900');
        await wrapper.get('#deal-win .modal__footer button').trigger('click');
        await flushPromises();

        expect(winIsOpen(wrapper)).toBe(false);
        expect(fetch).not.toHaveBeenCalled();
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);

        await cardOf(wrapper, 'b').get('[data-deal-target="won"]').trigger('click');
        expect(winValues(wrapper)).toEqual(['', '']);
    });

    it('shows a refused package and price at their fields and stays open', async () => {
        stubFetch(async () => json({ errors: { package: ['Bitte ein Paket wählen.'], amount: ['Bitte ausfüllen.'] } }, 422));
        const wrapper = island();

        await cardOf(wrapper, 'b').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: '', amount: '' });

        expect(winIsOpen(wrapper)).toBe(true);
        expect(wrapper.get('#deal-win-package-error').text()).toBe('Bitte ein Paket wählen.');
        expect(wrapper.get('#deal-win-amount-error').text()).toBe('Bitte ausfüllen.');
        expect(wrapper.get('#deal-win-amount').attributes('aria-describedby')).toBe('deal-win-amount-error');
        expect(document.activeElement).toBe(wrapper.get('#deal-win-package').element);
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
    });

    it('keeps the dialog and the card when the win fails', async () => {
        stubFetch(async () => new Response('', { status: 500 }));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '2400' });

        expect(winIsOpen(wrapper)).toBe(true);
        expect(wrapper.get('#deal-win .form-error').text()).toBe('Verschieben nicht möglich.');
        expect(winValues(wrapper)).toEqual(['premium', '2400']);
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
    });

    it('closes the win and offers a reload when another person moved the deal', async () => {
        stubFetch(async () => json({ errors: { '': ['stale'] } }, 409));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '2400' });

        expect(winIsOpen(wrapper)).toBe(false);
        expect(wrapper.get('[role="alert"]').text()).toContain('Dieser Deal wurde inzwischen verschoben.');
        expect(wrapper.get('[role="alert"] a').text()).toBe('Seite neu laden');
        expect(cardsIn(wrapper, 'new')).toEqual(['a', 'b']);
    });

    it('sends one win at a time and cannot be closed meanwhile', async () => {
        let finish;
        const fetch = stubFetch(() => new Promise((resolve) => { finish = resolve; }));
        const wrapper = island();

        await cardOf(wrapper, 'a').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '2400' });
        await wrapper.get('#deal-win-form').trigger('submit');
        await wrapper.get('#deal-win .modal__footer button').trigger('click');

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(winIsOpen(wrapper)).toBe(true);

        finish(json(wonWith(240000)));
        await flushPromises();

        expect(winIsOpen(wrapper)).toBe(false);
        expect(cardsIn(wrapper, 'won')).toEqual(['a', 'w']);
    });

    it('wins a lost deal, which loses its reason', async () => {
        const fetch = stubFetch(async () => json(wonWith(100000)));
        const wrapper = island();

        await cardOf(wrapper, 'l').get('[data-deal-target="won"]').trigger('click');
        await win(wrapper, { package: 'premium', amount: '1000' });

        expect(sent(fetch).expected).toBe('lost');
        expect(cardsIn(wrapper, 'won')).toEqual(['l', 'w']);
        expect(cardOf(wrapper, 'l').text()).not.toContain('Verloren: Budget');
        expect(columnOf(wrapper, 'lost').get('.deal-column__sum').text()).toBe('CHF 0');
    });

    it('sends one move per card at a time', async () => {
        let finish;
        const fetch = stubFetch(() => new Promise((resolve) => { finish = resolve; }));
        const wrapper = island();

        await next(wrapper, 'a').trigger('click');
        await next(wrapper, 'a').trigger('click');
        expect(fetch).toHaveBeenCalledTimes(1);

        finish(json({ stage: 'offer', closedOn: null }));
        await flushPromises();
        expect(cardsIn(wrapper, 'offer')).toEqual(['a']);
    });
});

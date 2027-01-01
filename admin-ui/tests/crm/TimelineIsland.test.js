import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { addDays, displayDate, fill, isNewer, monthLabel, nowInZurich } from '../../src/crm/entries.js';
import TimelineIsland from '../../src/islands/TimelineIsland.vue';

const labels = {
    section: 'Aktivitäten',
    filters: 'Aktivitäten filtern',
    all: 'Alle Aktivitäten',
    empty: 'Hier ist noch nichts passiert. Halte oben den ersten Kontakt oder eine Notiz fest.',
    emptyFiltered: 'Davon gibt es hier noch nichts.',
    more: 'Mehr laden',
    anonymised: 'Inhalt entfernt',
    composer: 'Neue Aktivität',
    composerTabs: 'Art',
    date: 'Datum',
    saved: 'Eintrag gespeichert.',
    dueOn: 'Fällig am',
    assignee: 'Zuständig',
    nextQuestion: 'Nächster Schritt?',
    nextHelp: 'Wann möchtest du wieder nachfassen?',
    nextTomorrow: 'Morgen',
    nextInThreeDays: 'In 3 Tagen',
    nextWeek: 'Nächste Woche',
    nextOwnDate: 'Eigenes Datum',
    nextCreate: 'Aufgabe anlegen',
    nextSkip: 'Überspringen',
    edit: 'Bearbeiten',
    editBody: 'Text des Eintrags',
    save: 'Speichern',
    cancel: 'Abbrechen',
    delete: 'Löschen',
    deleteTitle: 'Eintrag löschen?',
    deleteText: 'Der Eintrag ist danach endgültig weg.',
    deleteConfirm: 'Endgültig löschen',
    deleted: 'Eintrag gelöscht.',
    close: 'Schliessen',
    reload: 'Seite neu laden',
    sessionGone: 'Sitzung abgelaufen.',
    error: 'Das hat nicht geklappt.',
    notFound: 'Dieser Eintrag existiert nicht mehr.',
    forbidden: 'Diese Seite ist nicht mehr aktuell.',
    stale: 'Das hat nicht geklappt.',
    inquiryOpen: 'Anfrage öffnen',
    inquiryEntry: 'von __couple__ für __venue__',
    emailTo: 'An',
    emailCc: 'Cc',
    emailTemplate: 'Vorlage',
    emailNoTemplate: 'Leer',
    emailSubject: 'Betreff',
    emailBody: 'Nachricht',
    emailSend: 'Senden',
    emailSent: 'E-Mail gesendet.',
    emailStatusSent: 'Gesendet',
    emailStatusFailed: 'Nicht gesendet',
    emailTitleFailed: 'Nicht gesendete E-Mail',
    emailSendFailed: 'Die E-Mail wurde nicht gesendet.',
    emailHint: 'Geht in deinem Namen raus.',
    emailNoAddress: 'Hier fehlt noch eine E-Mail-Adresse. Du kannst die E-Mail trotzdem festhalten.',
    by: '__type__ von __actor__',
    system: {
        published: '«__venue__» publiziert',
        unpublished: '«__venue__» unpubliziert',
        package_changed: '«__venue__»: Paket geändert, neu __package__',
        deal_stage_changed: '__actor__ hat den Deal «__deal__» auf «__stage__» gesetzt',
    },
    packageChangedWithAward: '«__venue__»: Paket geändert, neu __package__ mit Auszeichnung __award__',
    dealStageChangedAnonymous: 'Der Deal «__deal__» steht jetzt auf «__stage__»',
    stages: { negotiation: 'Verhandlung' },
    packages: { premium: 'Premium', standard: 'Standard' },
    awards: { empfehlung: 'Experten-Tipp' },
};

const types = [
    { code: 'note', label: 'Notiz', tab: 'Notizen' },
    { code: 'email_logged', label: 'E-Mail', tab: 'Erfasste E-Mails' },
    { code: 'email_sent', label: 'E-Mail gesendet', tab: 'Gesendete E-Mails' },
    { code: 'call', label: 'Anruf', tab: 'Anrufe' },
    { code: 'meeting', label: 'Meeting', tab: 'Meetings' },
    { code: 'inquiry', label: 'Anfrage', tab: 'Anfragen' },
];

const composer = [
    { code: 'note', label: 'Notiz', placeholder: 'Notiz schreiben …', submit: 'Notiz speichern' },
    { code: 'email_logged', label: 'E-Mail', placeholder: 'Was stand in der E-Mail?', submit: 'E-Mail erfassen' },
    { code: 'call', label: 'Anruf', placeholder: 'Worum ging es im Anruf?', submit: 'Anruf erfassen' },
    { code: 'meeting', label: 'Meeting', placeholder: 'Worum ging es im Meeting?', submit: 'Meeting erfassen' },
    { code: 'task', label: 'Aufgabe', placeholder: 'Was ist zu tun?', submit: 'Aufgabe erstellen' },
];

const urls = { activities: '/admin/api/crm/activities', timeline: '/admin/api/crm/companies/c1/timeline', tasks: '/admin/api/crm/tasks', inquiries: '/admin/crm/anfragen' };

function entry(id, occurredAt, overrides = {}) {
    return {
        kind: 'activity',
        id,
        type: 'note',
        occurredAt,
        actorName: 'Andrea Keller',
        title: null,
        body: `Text ${id}`,
        anonymised: false,
        canEdit: false,
        venueNumber: null,
        venueName: null,
        package: null,
        award: null,
        ...overrides,
    };
}

function inquiry(overrides = {}) {
    return entry('e1', '2026-10-29T11:48', { type: 'inquiry', actorName: null, title: 'Schloss Seeblick', body: null, inquiryId: 'i1', inquiryCouple: 'Sina Huber', ...overrides });
}

function json(body, status = 200) {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

const mail = {
    recipients: [
        { contactId: null, name: 'Schloss Seeblick AG', email: 'info@seeblick.example' },
        { contactId: 'p1', name: 'Anna Meier', email: 'anna@seeblick.example' },
        { contactId: 'p2', name: 'Beat Frei', email: 'beat@seeblick.example' },
    ],
    templates: [{ id: 't1', name: 'Verlängerung Tier' }, { id: 't2', name: 'Fotos anfordern' }],
    urls: { send: '/admin/api/crm/emails', draft: '/admin/api/crm/email-draft' },
};

function sentMail(status, overrides = {}) {
    return entry('e9', '2026-10-30T09:00', {
        type: 'email_sent',
        title: 'Ihr Eintrag',
        body: 'Guten Tag',
        email: { to: 'anna@seeblick.example', cc: null, status },
        ...overrides,
    });
}

const onDeal = {
    kind: 'deal',
    recordId: 'd1',
    nextStep: { types: ['call', 'meeting', 'email_logged'], title: 'Bei Seeblick Events nachfassen' },
};

function island(page = { entries: [], next: null }, email = null, overrides = {}) {
    return mount(TimelineIsland, {
        props: {
            kind: 'company',
            recordId: 'c1',
            page,
            types,
            composer,
            assignees: [{ id: 'u1', name: 'Andrea Keller' }, { id: 'u2', name: 'Marc Widmer' }],
            viewerId: 'u2',
            urls,
            labels,
            locale: 'de',
            email,
            ...overrides,
        },
        attachTo: document.body,
    });
}

const tab =(wrapper, name) => wrapper.findAll('[role="tab"]').find((button) => button.text() === name);
const filterSelect = (wrapper) => wrapper.get('#timeline-filter');
const choose = (wrapper, name) => filterSelect(wrapper).findAll('option').find((option) => option.text() === name).setSelected();
const chosen = (wrapper) => filterSelect(wrapper).element.selectedOptions[0].text.trim();
const button = (wrapper, name) => wrapper.findAll('button').find((candidate) => candidate.text() === name);
const titles = (wrapper) => wrapper.findAll('.timeline-item__title').map((title) => title.text());
const bodies = (wrapper) => wrapper.findAll('.timeline-item__content .muted').map((body) => body.text());
const sent = (fetch, method) => fetch.mock.calls.filter(([, init]) => init.method === method);
const sentBody = (fetch, method) => JSON.parse(sent(fetch, method).at(-1)[1].body);
const mailField = (wrapper, name) => wrapper.get(`#composer-email-${name}`);
const mailValues = (wrapper) => ['template', 'subject', 'cc'].map((name) => mailField(wrapper, name).element.value).concat(wrapper.get('.crm-composer textarea').element.value);

async function mailTab(email = mail, page = undefined) {
    const mounted = island(page, email);
    await tab(mounted, 'E-Mail').trigger('click');

    return mounted;
}

async function pick(field, value) {
    await field.setValue(value);
    await flushPromises();
}

async function pickRecipient(wrapper, index) {
    await mailField(wrapper, 'contactId').findAll('option')[index].setSelected();
    await flushPromises();
}

function deferred() {
    let resolve;
    const promise = new Promise((done) => {
        resolve = done;
    });

    return { promise, resolve };
}

describe('TimelineIsland', () => {
    let wrapper;
    let fetch;

    beforeEach(() => {
        fetch = vi.fn();
        vi.stubGlobal('fetch', fetch);
    });

    afterEach(() => {
        wrapper?.unmount();
        vi.useRealTimers();
        vi.unstubAllGlobals();
        sessionStorage.clear();
        document.body.replaceChildren();
    });

    it('shows the first page by month, with no request', () => {
        wrapper = island({
            entries: [
                entry('e3', '2026-10-29T14:02', { type: 'call', body: 'Will verlängern' }),
                entry('e2', '2026-10-27T10:30', { kind: 'system', type: 'published', venueName: 'Schloss Seeblick', body: null }),
                entry('e1', '2026-09-30T09:00', { kind: 'system', type: 'package_changed', venueName: 'Schloss Seeblick', package: 'premium', actorName: null, body: null }),
            ],
            next: null,
        });

        expect(wrapper.findAll('.crm-timeline__month').map((heading) => heading.text())).toEqual(['Oktober 2026', 'September 2026']);
        expect(wrapper.get('.timeline-item__title').text()).toBe('Anruf von Andrea Keller');
        expect(wrapper.get('.timeline-item__meta').text()).toBe('29.10.2026, 14:02');
        expect(wrapper.get('.timeline-item__icon').classes()).toContain('timeline-item__icon--green');
        expect(wrapper.findAll('.timeline-item--system').map((item) => item.text())).toEqual([
            '«Schloss Seeblick» publiziert · Andrea Keller · 27.10.2026, 10:30',
            '«Schloss Seeblick»: Paket geändert, neu Premium · 30.09.2026, 09:00',
        ]);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('writes a package change with the labels of the package and of the award', () => {
        wrapper = island({
            entries: [
                entry('e3', '2026-10-28T10:30', { kind: 'system', type: 'package_changed', venueName: 'Schloss Seeblick', package: 'premium', award: 'empfehlung', body: null }),
                entry('e2', '2026-10-27T10:30', { kind: 'system', type: 'package_changed', venueName: 'Schloss Seeblick', package: 'standard', actorName: null, body: null }),
                entry('e1', '2026-10-26T09:00', { kind: 'system', type: 'package_changed', venueName: 'Schloss Seeblick', package: null, actorName: null, body: null }),
            ],
            next: null,
        });

        expect(wrapper.findAll('.timeline-item--system').map((item) => item.text())).toEqual([
            '«Schloss Seeblick»: Paket geändert, neu Premium mit Auszeichnung Experten-Tipp · Andrea Keller · 28.10.2026, 10:30',
            '«Schloss Seeblick»: Paket geändert, neu Standard · 27.10.2026, 10:30',
            // A stored value the server does not know arrives as null and reads as nothing, as in the fallback.
            '«Schloss Seeblick»: Paket geändert, neu  · 26.10.2026, 09:00',
        ]);
    });

    it('writes a stage change as the design\'s sentence, with or without an actor', () => {
        wrapper = island({
            entries: [
                entry('e2', '2026-10-27T10:30', { kind: 'system', type: 'deal_stage_changed', title: 'Verlängerung 2027', stage: 'negotiation', body: null }),
                entry('e1', '2026-10-26T09:00', { kind: 'system', type: 'deal_stage_changed', title: 'Premium', stage: 'negotiation', actorName: null, body: null }),
            ],
            next: null,
        });

        expect(wrapper.findAll('.timeline-item--system').map((item) => item.text())).toEqual([
            'Andrea Keller hat den Deal «Verlängerung 2027» auf «Verhandlung» gesetzt · 27.10.2026, 10:30',
            'Der Deal «Premium» steht jetzt auf «Verhandlung» · 26.10.2026, 09:00',
        ]);
    });

    it('draws a body as text, line breaks included', () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { body: '<img src=x onerror=alert(1)>\nzweite Zeile' })], next: null });

        const body = wrapper.get('.timeline-item__content .muted');
        expect(body.element.textContent).toBe('<img src=x onerror=alert(1)>\nzweite Zeile');
        expect(body.element.children).toHaveLength(0);
    });

    it('shows an anonymised entry without text and without actions', () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { body: null, anonymised: true })], next: null });

        expect(bodies(wrapper)).toEqual(['Inhalt entfernt']);
        expect(button(wrapper, 'Bearbeiten')).toBeUndefined();
    });

    it('writes an inquiry as the design\'s sentence, with a link to the inbox', () => {
        wrapper = island({ entries: [inquiry()], next: null });

        expect(titles(wrapper)).toEqual(['Anfrage']);
        expect(bodies(wrapper)).toEqual(['von Sina Huber für Schloss Seeblick']);
        expect(wrapper.get('.timeline-item__icon').classes()).toContain('timeline-item__icon--pink');
        const link = wrapper.get('.timeline-item a');
        expect(link.text()).toBe('Anfrage öffnen');
        expect(link.attributes('href')).toBe('/admin/crm/anfragen/i1');
        expect(button(wrapper, 'Bearbeiten')).toBeUndefined();
    });

    it('shows the venue alone and no link once the inquiry is purged', () => {
        wrapper = island({ entries: [inquiry({ inquiryId: null, inquiryCouple: null })], next: null });

        expect(bodies(wrapper)).toEqual(['Schloss Seeblick']);
        expect(wrapper.find('.timeline-item a').exists()).toBe(false);
    });

    it.each([
        ['as the server sends it', { title: null, inquiryId: null, inquiryCouple: null }],
        ['with its inquiry still attached', { title: null }],
    ])('shows an anonymised inquiry with the label alone, %s', (_, overrides) => {
        wrapper = island({ entries: [inquiry({ anonymised: true, ...overrides })], next: null });

        expect(bodies(wrapper)).toEqual(['Inhalt entfernt']);
        expect(wrapper.find('.timeline-item a').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Sina Huber');
    });

    it('offers edit and delete only on own entries', () => {
        wrapper = island({ entries: [entry('e2', '2026-10-29T14:02', { canEdit: true }), entry('e1', '2026-10-28T14:02')], next: null });

        expect(wrapper.findAll('.crm-timeline__actions')).toHaveLength(1);
        expect(wrapper.findAll('.timeline-item')[0].find('.crm-timeline__actions').exists()).toBe(true);
    });

    it('shows the empty state', () => {
        wrapper = island();

        expect(wrapper.get('.empty__title').text()).toBe('Hier ist noch nichts passiert. Halte oben den ersten Kontakt oder eine Notiz fest.');
    });

    it.each([
        ['Notiz', 'note', 'Notiz speichern', 'Notiz schreiben …'],
        ['E-Mail', 'email_logged', 'E-Mail erfassen', 'Was stand in der E-Mail?'],
        ['Anruf', 'call', 'Anruf erfassen', 'Worum ging es im Anruf?'],
        ['Meeting', 'meeting', 'Meeting erfassen', 'Worum ging es im Meeting?'],
    ])('logs from the %s tab', async (name, type, submit, placeholder) => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/firmen/c1', reload });
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-29T14:02', { type, body: 'Gesagt' }), stageChanged: false }, 201));

        await tab(wrapper, name).trigger('click');
        expect(tab(wrapper, name).attributes('aria-selected')).toBe('true');
        expect(wrapper.get('textarea').attributes('placeholder')).toBe(placeholder);
        expect(button(wrapper, submit).attributes('type')).toBe('submit');

        await wrapper.get('textarea').setValue('Gesagt');
        await wrapper.get('input[type="datetime-local"]').setValue('2026-10-29T14:02');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')[0][0]).toBe(urls.activities);
        expect(sentBody(fetch, 'POST')).toEqual({ kind: 'company', recordId: 'c1', type, body: 'Gesagt', occurredAt: '2026-10-29T14:02' });
        expect(bodies(wrapper)).toEqual(['Gesagt']);
        expect(wrapper.get('textarea').element.value).toBe('');
        expect(reload).not.toHaveBeenCalled();
    });

    it('logs the moment of the save while the date was not touched', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-10-31T13:05:00Z'));
        wrapper = island();
        expect(wrapper.get('input[type="datetime-local"]').element.value).toBe('2026-10-31T14:05');

        vi.setSystemTime(new Date('2026-10-31T16:30:00Z'));
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-31T17:30') }, 201));
        await wrapper.get('textarea').setValue('Später');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sentBody(fetch, 'POST').occurredAt).toBe('2026-10-31T17:30');
    });

    it('keeps the text through a tab change', async () => {
        wrapper = island();

        await wrapper.get('textarea').setValue('Halb geschrieben');
        await tab(wrapper, 'Anruf').trigger('click');

        expect(wrapper.get('textarea').element.value).toBe('Halb geschrieben');
    });

    it('shows a 422 under its input and keeps the text', async () => {
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ errors: { body: ['Bitte einen Text eingeben.'], occurredAt: ['Bitte ein gültiges Datum eingeben.'], recordId: ['Diesen Eintrag gibt es nicht.'] } }, 422));

        await wrapper.get('textarea').setValue('  ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('#composer-text-error').text()).toBe('Bitte einen Text eingeben.');
        expect(wrapper.get('textarea').attributes('aria-describedby')).toBe('composer-text-error');
        expect(wrapper.get('#composer-date-error').text()).toBe('Bitte ein gültiges Datum eingeben.');
        expect(wrapper.get('.crm-composer [role="alert"]').text()).toBe('Diesen Eintrag gibt es nicht.');
        expect(wrapper.get('textarea').element.value).toBe('  ');
        expect(titles(wrapper)).toEqual([]);
    });

    it('creates a task from the Aufgabe tab and reloads the page', async () => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/firmen/c1', reload });
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-10-31T13:05:00Z'));
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));

        await tab(wrapper, 'Aufgabe').trigger('click');
        expect(wrapper.get('#composer-due-on').element.value).toBe('2026-10-31');
        expect(wrapper.get('#composer-assignee').element.value).toBe('u2');
        expect(wrapper.find('#composer-date').exists()).toBe(false);

        await wrapper.get('input[type="text"]').setValue('Rückruf');
        await wrapper.get('#composer-due-on').setValue('2026-11-02');
        await wrapper.get('#composer-assignee').setValue('u1');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')[0][0]).toBe(urls.tasks);
        expect(sentBody(fetch, 'POST')).toEqual({ kind: 'company', recordId: 'c1', title: 'Rückruf', dueOn: '2026-11-02', assigneeId: 'u1' });
        expect(reload).toHaveBeenCalledOnce();
    });

    it('shows a refused task under its inputs and does not reload', async () => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/firmen/c1', reload });
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ errors: { title: ['Bitte einen Titel eingeben.'], assigneeId: ['Bitte eine Person wählen.'] } }, 422));

        await tab(wrapper, 'Aufgabe').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('#composer-text-error').text()).toBe('Bitte einen Titel eingeben.');
        expect(wrapper.get('#composer-assignee-error').text()).toBe('Bitte eine Person wählen.');
        expect(reload).not.toHaveBeenCalled();
    });

    it('keeps saving after a created task, so a second press in the reload gap sends nothing', async () => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/firmen/c1', reload });
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));

        await tab(wrapper, 'Aufgabe').trigger('click');
        await wrapper.get('input[type="text"]').setValue('Einmal');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(reload).toHaveBeenCalledOnce();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(1);
        expect(reload).toHaveBeenCalledOnce();
        expect(wrapper.get('button[type="submit"]').attributes('aria-busy')).toBe('true');
    });

    it('reloads the page when a contact moved the deal, and a second press in the gap sends nothing', async () => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/deals/d1', reload });
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-29T14:02', { type: 'call', body: 'Gesagt' }), stageChanged: true }, 201));

        await tab(wrapper, 'Anruf').trigger('click');
        await wrapper.get('textarea').setValue('Gesagt');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(reload).toHaveBeenCalledOnce();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(1);
        expect(reload).toHaveBeenCalledOnce();
        expect(wrapper.get('button[type="submit"]').attributes('aria-busy')).toBe('true');
    });

    it('lets a refused task be sent again', async () => {
        const reload = vi.fn();
        vi.stubGlobal('location', { href: 'http://localhost/admin/crm/firmen/c1', reload });
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ errors: { title: ['Bitte einen Titel eingeben.'] } }, 422));
        fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));

        await tab(wrapper, 'Aufgabe').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await wrapper.get('input[type="text"]').setValue('Rückruf');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(2);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('offers a reload when a new note or task meets a 403', async () => {
        wrapper = island();
        fetch.mockResolvedValue(new Response(null, { status: 403 }));

        await wrapper.get('textarea').setValue('Text');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('.crm-composer [role="alert"]').text()).toContain('Diese Seite ist nicht mehr aktuell.');
        expect(wrapper.get('.crm-composer [role="alert"] a').text()).toBe('Seite neu laden');

        await tab(wrapper, 'Aufgabe').trigger('click');
        await wrapper.get('input[type="text"]').setValue('Rückruf');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('.crm-composer [role="alert"]').text()).toContain('Diese Seite ist nicht mehr aktuell.');
        expect(wrapper.get('.crm-composer [role="alert"] a').text()).toBe('Seite neu laden');
    });

    it('ignores a second press on the emptied field after a saved note', async () => {
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-29T14:02') }, 201));
        fetch.mockResolvedValueOnce(json({ errors: { body: ['Bitte einen Wert eingeben.'] } }, 422));

        await wrapper.get('textarea').setValue('Einmal');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(1);
        expect(wrapper.find('#composer-text-error').exists()).toBe(false);

        await wrapper.get('textarea').trigger('input');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(2);
        expect(wrapper.get('#composer-text-error').text()).toBe('Bitte einen Wert eingeben.');
    });

    it('sends one entry for a double submit', async () => {
        wrapper = island();
        let answer;
        fetch.mockReturnValueOnce(new Promise((resolve) => { answer = resolve; }));

        await wrapper.get('textarea').setValue('Einmal');
        await wrapper.get('form').trigger('submit');
        await wrapper.get('form').trigger('submit');
        answer(json({ entry: entry('e1', '2026-10-29T14:02') }, 201));
        await flushPromises();

        expect(sent(fetch, 'POST')).toHaveLength(1);
    });

    it('edits an own entry with no version in the request', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { canEdit: true })], next: null });
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-29T15:00', { canEdit: true, body: 'Neu' }) }));

        await button(wrapper, 'Bearbeiten').trigger('click');
        const form = wrapper.get('.crm-timeline__edit');
        expect(document.activeElement).toBe(form.get('textarea').element);
        expect(form.get('textarea').element.value).toBe('Text e1');
        expect(form.get('input').element.value).toBe('2026-10-29T14:02');

        await form.get('textarea').setValue('Neu');
        await form.get('input').setValue('2026-10-29T15:00');
        await form.trigger('submit');
        await flushPromises();

        expect(sent(fetch, 'PATCH')[0][0]).toBe('/admin/api/crm/activities/e1');
        expect(sentBody(fetch, 'PATCH')).toEqual({ body: 'Neu', occurredAt: '2026-10-29T15:00' });
        expect(wrapper.find('.crm-timeline__edit').exists()).toBe(false);
        expect(bodies(wrapper)).toEqual(['Neu']);
        expect(document.activeElement).toBe(wrapper.get('#timeline-edit-e1').element);
    });

    it('cancels an edit with Esc', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { canEdit: true })], next: null });

        await button(wrapper, 'Bearbeiten').trigger('click');
        await wrapper.get('.crm-timeline__edit textarea').trigger('keydown', { key: 'Escape' });
        await flushPromises();

        expect(wrapper.find('.crm-timeline__edit').exists()).toBe(false);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('resorts an entry whose date changed', async () => {
        wrapper = island({ entries: [entry('e2', '2026-10-29T14:02', { canEdit: true }), entry('e1', '2026-10-28T14:02')], next: null });
        fetch.mockResolvedValueOnce(json({ entry: entry('e2', '2026-10-27T14:02', { canEdit: true }) }));

        await button(wrapper, 'Bearbeiten').trigger('click');
        await wrapper.get('.crm-timeline__edit').trigger('submit');
        await flushPromises();

        expect(bodies(wrapper)).toEqual(['Text e1', 'Text e2']);
    });

    it('shows a 422 and a refused edit in the form', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { canEdit: true })], next: null });
        fetch.mockResolvedValueOnce(json({ errors: { body: ['Bitte einen Text eingeben.'] } }, 422));
        fetch.mockResolvedValueOnce(new Response(null, { status: 403 }));

        await button(wrapper, 'Bearbeiten').trigger('click');
        await wrapper.get('.crm-timeline__edit').trigger('submit');
        await flushPromises();
        expect(wrapper.get('#timeline-edit-body-error').text()).toBe('Bitte einen Text eingeben.');

        await wrapper.get('.crm-timeline__edit').trigger('submit');
        await flushPromises();
        const alert = wrapper.get('.crm-timeline__edit [role="alert"]');
        expect(alert.text()).toContain('Diese Seite ist nicht mehr aktuell.');
        expect(alert.get('a').text()).toBe('Seite neu laden');
    });

    it('deletes an own entry after the confirmation', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { canEdit: true })], next: null });
        fetch.mockResolvedValueOnce(new Response(null, { status: 204 }));

        await button(wrapper, 'Löschen').trigger('click');
        expect(fetch).not.toHaveBeenCalled();
        await button(wrapper, 'Endgültig löschen').trigger('click');
        await flushPromises();

        expect(sent(fetch, 'DELETE')[0][0]).toBe('/admin/api/crm/activities/e1');
        expect(titles(wrapper)).toEqual([]);
        expect(document.activeElement).toBe(wrapper.get('.crm-timeline__list').element);
    });

    it('says when the entry to delete is gone, with a reload link', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02', { canEdit: true })], next: null });
        fetch.mockResolvedValueOnce(new Response(null, { status: 404 }));

        await button(wrapper, 'Löschen').trigger('click');
        await button(wrapper, 'Endgültig löschen').trigger('click');
        await flushPromises();

        expect(wrapper.get('#timeline-delete [role="alert"]').text()).toContain('Dieser Eintrag existiert nicht mehr.');
        expect(wrapper.find('#timeline-delete [role="alert"] a').exists()).toBe(true);
        expect(titles(wrapper)).toHaveLength(1);
    });

    it('filters through the endpoint and shows the choice', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02')], next: 'token' });
        expect(filterSelect(wrapper).findAll('option').map((option) => option.text())).toEqual(['Alle Aktivitäten', ...types.map((type) => type.tab)]);
        expect(chosen(wrapper)).toBe('Alle Aktivitäten');
        fetch.mockResolvedValueOnce(json({ entries: [entry('e2', '2026-10-28T14:02', { type: 'call' })], next: null }));

        await choose(wrapper, 'Anrufe');
        await flushPromises();

        expect(fetch.mock.calls[0][0]).toBe(`${urls.timeline}?type=call`);
        expect(chosen(wrapper)).toBe('Anrufe');
        expect(titles(wrapper)).toEqual(['Anruf von Andrea Keller']);
        expect(button(wrapper, 'Mehr laden')).toBeUndefined();

        fetch.mockResolvedValueOnce(json({ entries: [], next: null }));
        await choose(wrapper, 'Notizen');
        await flushPromises();
        expect(wrapper.get('.empty__title').text()).toBe('Davon gibt es hier noch nichts.');

        fetch.mockResolvedValueOnce(json({ entries: [entry('e1', '2026-10-29T14:02')], next: 'token' }));
        await choose(wrapper, 'Alle Aktivitäten');
        await flushPromises();
        expect(fetch.mock.calls[2][0]).toBe(urls.timeline);
    });

    it('keeps the list and its type in the select when a filter fails', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02')], next: null });
        fetch.mockResolvedValueOnce(new Response(null, { status: 500 }));

        await choose(wrapper, 'Anrufe');
        await flushPromises();

        expect(chosen(wrapper)).toBe('Alle Aktivitäten');
        expect(bodies(wrapper)).toEqual(['Text e1']);
        expect(wrapper.get('.crm-timeline > [role="alert"]').text()).toBe('Das hat nicht geklappt.');
    });

    it('lets a newer filter win over an older answer', async () => {
        wrapper = island();
        fetch.mockImplementationOnce((url, init) => new Promise((resolve, reject) => {
            init.signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
        }));
        fetch.mockResolvedValueOnce(json({ entries: [entry('e2', '2026-10-28T14:02', { type: 'meeting' })], next: null }));

        await choose(wrapper, 'Anrufe');
        await choose(wrapper, 'Meetings');
        await flushPromises();

        expect(chosen(wrapper)).toBe('Meetings');
        expect(titles(wrapper)).toEqual(['Meeting von Andrea Keller']);
        expect(wrapper.find('.crm-timeline > [role="alert"]').exists()).toBe(false);
    });

    it('goes back to the type on screen while another one loads', async () => {
        wrapper = island({ entries: [entry('e1', '2026-10-29T14:02')], next: null });
        fetch.mockImplementationOnce((url, init) => new Promise((resolve, reject) => {
            init.signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
        }));
        fetch.mockResolvedValueOnce(json({ entries: [entry('e1', '2026-10-29T14:02')], next: null }));

        await choose(wrapper, 'Anrufe');
        await choose(wrapper, 'Alle Aktivitäten');
        await flushPromises();

        expect(fetch.mock.calls.map(([url]) => url)).toEqual([`${urls.timeline}?type=call`, urls.timeline]);
        expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
        expect(chosen(wrapper)).toBe('Alle Aktivitäten');
        expect(bodies(wrapper)).toEqual(['Text e1']);
        expect(wrapper.find('.crm-timeline > [role="alert"]').exists()).toBe(false);
    });

    it('loads more with the cursor and the filter, and never repeats an entry', async () => {
        wrapper = island({ entries: [entry('e3', '2026-10-29T14:02'), entry('e2', '2026-10-28T14:02')], next: 'token 1' });
        fetch.mockResolvedValueOnce(json({ entries: [entry('e2', '2026-10-28T14:02'), entry('e1', '2026-09-01T14:02')], next: 'token 2' }));

        await button(wrapper, 'Mehr laden').trigger('click');
        await flushPromises();

        expect(fetch.mock.calls[0][0]).toBe(`${urls.timeline}?before=token+1`);
        expect(bodies(wrapper)).toEqual(['Text e3', 'Text e2', 'Text e1']);
        expect(wrapper.findAll('.crm-timeline__month')).toHaveLength(2);

        fetch.mockResolvedValueOnce(json({ entries: [], next: null }));
        button(wrapper, 'Mehr laden').element.focus();
        await button(wrapper, 'Mehr laden').trigger('click');
        await flushPromises();

        expect(fetch.mock.calls[1][0]).toBe(`${urls.timeline}?before=token+2`);
        expect(button(wrapper, 'Mehr laden')).toBeUndefined();
        expect(document.activeElement).toBe(wrapper.get('.crm-timeline__list').element);
    });

    it('leaves an entry older than the loaded ones to "Mehr laden"', async () => {
        wrapper = island({ entries: [entry('e3', '2026-10-29T14:02')], next: 'token' });
        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-01-01T14:02') }, 201));

        await wrapper.get('textarea').setValue('Alt');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(bodies(wrapper)).toEqual(['Text e3']);
    });

    it('keeps an entry of another type out of a filtered list', async () => {
        wrapper = island();
        fetch.mockResolvedValueOnce(json({ entries: [], next: null }));
        await choose(wrapper, 'Anrufe');
        await flushPromises();

        fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-29T14:02', { type: 'note' }) }, 201));
        await wrapper.get('textarea').setValue('Notiz');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(titles(wrapper)).toEqual([]);
    });

    describe('«Nächster Schritt?»', () => {
        const question = () => wrapper.find('#composer-next-step');
        const tasks = () => sent(fetch, 'POST').filter(([url]) => url === urls.tasks);
        let reload;

        beforeEach(() => {
            vi.useFakeTimers({ toFake: ['Date'] });
            vi.setSystemTime(new Date('2026-10-31T13:05:00Z'));
            reload = vi.fn();
            vi.stubGlobal('location', { href: 'http://localhost/admin/crm/deals/d1', reload });
        });

        async function log(name, type, overrides = onDeal, answer = {}) {
            wrapper = island(undefined, null, overrides);
            await tab(wrapper, name).trigger('click');
            await wrapper.get('textarea').setValue('Gesagt');
            fetch.mockResolvedValueOnce(json({ entry: entry('e1', '2026-10-31T14:05', { type, body: 'Gesagt' }), ...answer }, 201));
            await wrapper.get('form').trigger('submit');
            await flushPromises();
        }

        it.each([
            ['Morgen', '2026-11-01'],
            ['In 3 Tagen', '2026-11-03'],
            ['Nächste Woche', '2026-11-07'],
        ])('creates the task for «%s» after a saved call', async (choice, dueOn) => {
            await log('Anruf', 'call');

            expect(question().text()).toBe('Nächster Schritt?');
            expect(document.activeElement).toBe(question().element);
            expect(bodies(wrapper)).toEqual(['Gesagt']);
            expect(reload).not.toHaveBeenCalled();

            fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));
            await button(wrapper, choice).trigger('click');
            await flushPromises();

            expect(tasks()).toHaveLength(1);
            expect(sentBody(fetch, 'POST')).toEqual({ kind: 'deal', recordId: 'd1', title: 'Bei Seeblick Events nachfassen', dueOn, assigneeId: 'u2' });
            expect(reload).toHaveBeenCalledTimes(1);
        });

        it('creates the task for an own date', async () => {
            await log('Anruf', 'call');
            const date = wrapper.get('#composer-next-date');
            expect(date.element.value).toBe('2026-11-01');

            await date.setValue('2026-12-24');
            fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));
            await button(wrapper, 'Aufgabe anlegen').trigger('click');
            await flushPromises();

            expect(sentBody(fetch, 'POST').dueOn).toBe('2026-12-24');
        });

        it('writes nothing when it is skipped', async () => {
            await log('Anruf', 'call');

            await button(wrapper, 'Überspringen').trigger('click');
            await flushPromises();

            expect(sent(fetch, 'POST')).toHaveLength(1);
            expect(reload).not.toHaveBeenCalled();
            expect(question().exists()).toBe(false);
            expect(document.activeElement).toBe(wrapper.get('textarea').element);
        });

        it.each([
            ['Anruf', 'call', onDeal, true],
            ['Meeting', 'meeting', onDeal, true],
            ['E-Mail', 'email_logged', onDeal, true],
            ['Notiz', 'note', onDeal, false],
            ['Anruf', 'call', {}, false],
        ])('after «%s» (%s) with %o asks: %s', async (name, type, overrides, asks) => {
            await log(name, type, overrides);

            expect(bodies(wrapper)).toEqual(['Gesagt']);
            expect(question().exists()).toBe(asks);
        });

        it('asks after the reload that shows the new phase', async () => {
            await log('Anruf', 'call', onDeal, { stageChanged: true });

            expect(reload).toHaveBeenCalledTimes(1);
            expect(question().exists()).toBe(false);
            expect(sessionStorage.getItem('crm-next-step')).toBe('d1');

            wrapper.unmount();
            wrapper = island(undefined, null, onDeal);

            expect(question().exists()).toBe(true);
            expect(document.activeElement).toBe(question().element);
            expect(sessionStorage.getItem('crm-next-step')).toBeNull();
        });

        it('does not ask on another deal', () => {
            sessionStorage.setItem('crm-next-step', 'd1');
            wrapper = island(undefined, null, { ...onDeal, recordId: 'd2' });

            expect(question().exists()).toBe(false);
        });

        it('shows a refused task and takes another choice', async () => {
            await log('Anruf', 'call');

            fetch.mockResolvedValueOnce(json({ errors: { title: ['Der Titel ist zu lang.'] } }, 422));
            await button(wrapper, 'Morgen').trigger('click');
            await flushPromises();

            expect(wrapper.get('.crm-composer [role="alert"]').text()).toContain('Der Titel ist zu lang.');
            expect(question().exists()).toBe(true);
            expect(reload).not.toHaveBeenCalled();

            fetch.mockResolvedValueOnce(json({ id: 't1' }, 201));
            await button(wrapper, 'In 3 Tagen').trigger('click');
            await flushPromises();

            expect(tasks()).toHaveLength(2);
            expect(reload).toHaveBeenCalledTimes(1);
        });

        it('sends one task for two presses, and none for Enter in the date field', async () => {
            await log('Anruf', 'call');

            await wrapper.get('form').trigger('submit');
            expect(sent(fetch, 'POST')).toHaveLength(1);

            fetch.mockResolvedValue(json({ id: 't1' }, 201));
            button(wrapper, 'Morgen').trigger('click');
            button(wrapper, 'Morgen').trigger('click');
            await flushPromises();

            expect(tasks()).toHaveLength(1);
        });

        it('closes when a composer tab is chosen', async () => {
            await log('Anruf', 'call');

            await tab(wrapper, 'Notiz').trigger('click');

            expect(question().exists()).toBe(false);
            expect(wrapper.find('textarea').exists()).toBe(true);
            expect(sent(fetch, 'POST')).toHaveLength(1);
        });
    });

    it('asks for a reload when the session is gone', async () => {
        wrapper = island();
        fetch.mockResolvedValueOnce(new Response(null, { status: 401 }));

        await wrapper.get('textarea').setValue('Text');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        const alert = wrapper.get('.crm-composer [role="alert"]');
        expect(alert.text()).toContain('Sitzung abgelaufen.');
        expect(alert.find('a').exists()).toBe(true);
    });

    describe('the E-Mail tab', () => {
        beforeEach(() => {
            document.body.insertAdjacentHTML('beforeend', '<div class="toast-region"></div>');
        });

        it('shows the fields on a record with recipients', async () => {
            wrapper = await mailTab();

            expect(wrapper.findAll('.crm-composer__email label').map((label) => label.text())).toEqual(['An', 'Vorlage', 'Betreff', 'Cc']);
            expect(mailField(wrapper, 'contactId').findAll('option').map((option) => option.text())).toEqual([
                'Schloss Seeblick AG <info@seeblick.example>',
                'Anna Meier <anna@seeblick.example>',
                'Beat Frei <beat@seeblick.example>',
            ]);
            expect(mailField(wrapper, 'template').findAll('option').map((option) => option.text())).toEqual(['Leer', 'Verlängerung Tier', 'Fotos anfordern']);
            expect(wrapper.get('.crm-composer textarea').attributes('rows')).toBe('5');
            expect(wrapper.get('.crm-composer').text()).toContain('Geht in deinem Namen raus.');
            expect(button(wrapper, 'E-Mail erfassen').attributes('type')).toBe('button');
            expect(button(wrapper, 'Senden').attributes('type')).toBe('button');
        });

        it('shows a single recipient as text', async () => {
            wrapper = await mailTab({ ...mail, recipients: [mail.recipients[1]] });

            expect(mailField(wrapper, 'contactId').element.tagName).toBe('OUTPUT');
            expect(mailField(wrapper, 'contactId').text()).toBe('Anna Meier <anna@seeblick.example>');
        });

        it.each([
            ['a deal, with no email', null, false],
            ['a record with no recipients', { ...mail, recipients: [] }, true],
        ])('only logs on %s', async (_, email, says) => {
            wrapper = await mailTab(email);
            fetch.mockResolvedValueOnce(json({ entry: entry('e9', '2026-10-30T09:00', { type: 'email_logged', body: 'Text' }) }));

            expect(wrapper.find('.crm-composer__email').exists()).toBe(false);
            expect(button(wrapper, 'Senden')).toBeUndefined();
            expect(wrapper.get('.crm-composer').text().includes('Hier fehlt noch eine E-Mail-Adresse. Du kannst die E-Mail trotzdem festhalten.')).toBe(says);
            expect(wrapper.get('.crm-composer textarea').attributes('rows')).toBe('3');
            expect(button(wrapper, 'E-Mail erfassen').attributes('type')).toBe('submit');

            await wrapper.get('.crm-composer textarea').setValue('Text');
            await wrapper.get('.crm-composer').trigger('submit');
            await flushPromises();

            expect(fetch.mock.calls[0][0]).toBe('/admin/api/crm/activities');
            expect(sentBody(fetch, 'POST')).toMatchObject({ type: 'email_logged', body: 'Text' });
        });

        it('fills subject and body from a template, for the address in the An field', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));

            await pick(mailField(wrapper, 'template'), 't1');

            const url = new URL(fetch.mock.calls[0][0], 'https://example.test');
            expect(url.pathname).toBe('/admin/api/crm/email-draft');
            expect(Object.fromEntries(url.searchParams)).toEqual({ kind: 'company', recordId: 'c1', template: 't1', contact: '' });
            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag']);
        });

        it('fetches nothing for "Leer" and leaves the text alone', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');

            await pick(mailField(wrapper, 'template'), '');

            expect(fetch).toHaveBeenCalledTimes(1);
            expect(mailValues(wrapper)).toEqual(['', 'Ihr Eintrag', '', 'Guten Tag']);
        });

        it('merges again for a new recipient while the text is untouched', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag Anna' }));

            await pickRecipient(wrapper, 1);

            expect(new URL(fetch.mock.calls[1][0], 'https://example.test').searchParams.get('contact')).toBe('p1');
            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag Anna']);
        });

        it('merges again for a new recipient after a tab change, while the text is untouched', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            await tab(wrapper, 'Anruf').trigger('click');
            await tab(wrapper, 'E-Mail').trigger('click');
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag Anna' }));

            await pickRecipient(wrapper, 1);

            expect(new URL(fetch.mock.calls[1][0], 'https://example.test').searchParams.get('contact')).toBe('p1');
            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag Anna']);
        });

        it('keeps edited text when the recipient changes', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            await wrapper.get('.crm-composer textarea').setValue('Guten Tag, bearbeitet');

            await pickRecipient(wrapper, 1);

            expect(fetch).toHaveBeenCalledTimes(1);
            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag, bearbeitet']);
        });

        it('drops a late draft answer for a template no longer selected', async () => {
            wrapper = await mailTab();
            const first = deferred();
            const second = deferred();
            fetch.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);

            await pick(mailField(wrapper, 'template'), 't1');
            await pick(mailField(wrapper, 'template'), 't2');
            second.resolve(json({ subject: 'Fotos', body: 'Bitte Fotos senden' }));
            await flushPromises();
            first.resolve(json({ subject: 'Verlängerung', body: 'Bitte verlängern' }));
            await flushPromises();

            expect(mailValues(wrapper)).toEqual(['t2', 'Fotos', '', 'Bitte Fotos senden']);
        });

        it('drops a draft answer when the recipient changed while it was in flight', async () => {
            wrapper = await mailTab();
            const first = deferred();
            const second = deferred();
            fetch.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);

            await pick(mailField(wrapper, 'template'), 't1');
            await pickRecipient(wrapper, 1);
            second.resolve(json({ subject: 'Ihr Eintrag', body: 'Guten Tag Anna' }));
            await flushPromises();
            first.resolve(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await flushPromises();

            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag Anna']);
        });

        it('shows a failed draft and leaves the fields alone', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(new Response(null, { status: 500 }));

            await pick(mailField(wrapper, 'template'), 't1');

            expect(wrapper.get('.crm-composer [role="alert"]').text()).toBe('Das hat nicht geklappt.');
            expect(mailValues(wrapper)).toEqual(['t1', '', '', '']);
        });

        it('drops a failed draft for a template no longer selected', async () => {
            wrapper = await mailTab();
            const first = deferred();
            fetch.mockReturnValueOnce(first.promise).mockResolvedValueOnce(json({ subject: 'Fotos', body: 'Bitte Fotos senden' }));

            await pick(mailField(wrapper, 'template'), 't1');
            await pick(mailField(wrapper, 'template'), 't2');
            first.resolve(new Response(null, { status: 500 }));
            await flushPromises();

            expect(wrapper.find('.crm-composer [role="alert"]').exists()).toBe(false);
            expect(mailValues(wrapper)).toEqual(['t2', 'Fotos', '', 'Bitte Fotos senden']);
        });

        it('posts the payload once on a double press', async () => {
            wrapper = await mailTab();
            const answer = deferred();
            fetch.mockReturnValueOnce(answer.promise);
            await pickRecipient(wrapper, 2);
            await mailField(wrapper, 'subject').setValue('Ihr Eintrag');
            await mailField(wrapper, 'cc').setValue('kopie@seeblick.example');
            await wrapper.get('.crm-composer textarea').setValue('Guten Tag');

            await button(wrapper, 'Senden').trigger('click');
            await button(wrapper, 'Senden').trigger('click');
            expect(button(wrapper, 'Senden').attributes('aria-busy')).toBe('true');
            answer.resolve(json({ entry: sentMail('sent') }));
            await flushPromises();
            expect(button(wrapper, 'Senden').attributes('aria-busy')).toBeUndefined();
            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();

            expect(fetch).toHaveBeenCalledTimes(1);
            expect(fetch.mock.calls[0][0]).toBe('/admin/api/crm/emails');
            expect(sentBody(fetch, 'POST')).toEqual({ kind: 'company', recordId: 'c1', contactId: 'p2', cc: 'kopie@seeblick.example', subject: 'Ihr Eintrag', body: 'Guten Tag' });
        });

        it('posts nothing on Enter in Betreff', async () => {
            wrapper = await mailTab();
            await mailField(wrapper, 'subject').setValue('Ihr Eintrag');
            await wrapper.get('.crm-composer textarea').setValue('Guten Tag');

            await mailField(wrapper, 'subject').trigger('keydown.enter');
            await wrapper.get('.crm-composer').trigger('submit');
            await flushPromises();

            expect(wrapper.find('.crm-composer button[type="submit"]').exists()).toBe(false);
            expect(fetch).not.toHaveBeenCalled();
        });

        it('clears the form and places the entry when the mail went out', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            await mailField(wrapper, 'cc').setValue('kopie@seeblick.example');
            fetch.mockResolvedValueOnce(json({ entry: sentMail('sent') }));

            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();

            expect(mailValues(wrapper)).toEqual(['', '', '', '']);
            expect(titles(wrapper)).toEqual(['E-Mail gesendet von Andrea Keller']);
            expect(document.querySelector('.toast__message').textContent).toBe('E-Mail gesendet.');
            expect(wrapper.find('.crm-composer [role="alert"]').exists()).toBe(false);
        });

        it('keeps the text, shows the error and places the entry when the mail failed', async () => {
            wrapper = await mailTab();
            await mailField(wrapper, 'subject').setValue('Ihr Eintrag');
            await wrapper.get('.crm-composer textarea').setValue('Guten Tag');
            fetch.mockResolvedValueOnce(json({ entry: sentMail('failed') }));

            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();

            expect(mailValues(wrapper)).toEqual(['', 'Ihr Eintrag', '', 'Guten Tag']);
            expect(wrapper.get('.crm-composer [role="alert"]').text()).toBe('Die E-Mail wurde nicht gesendet.');
            expect(wrapper.get('.crm-timeline__pill').text()).toBe('Nicht gesendet');
            expect(titles(wrapper)).toEqual(['Nicht gesendete E-Mail von Andrea Keller']);
        });

        it('merges again for a new recipient after a failed send, while the text is untouched', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            fetch.mockResolvedValueOnce(json({ entry: sentMail('failed') }));
            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag Anna' }));

            await pickRecipient(wrapper, 1);

            expect(new URL(fetch.mock.calls[2][0], 'https://example.test').searchParams.get('contact')).toBe('p1');
            expect(mailValues(wrapper)).toEqual(['t1', 'Ihr Eintrag', '', 'Guten Tag Anna']);
        });

        it('shows a 422 under its field', async () => {
            wrapper = await mailTab();
            await mailField(wrapper, 'subject').setValue('x');
            await wrapper.get('.crm-composer textarea').setValue('y');
            fetch.mockResolvedValueOnce(json({ errors: {
                contactId: ['Bitte eine Adresse wählen.'],
                subject: ['Bitte einen Betreff eingeben.'],
                cc: ['Bitte eine gültige Adresse eingeben.'],
                body: ['Bitte einen Text eingeben.'],
            } }, 422));

            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();

            expect(wrapper.get('#composer-email-contactId-error').text()).toBe('Bitte eine Adresse wählen.');
            expect(mailField(wrapper, 'contactId').attributes('aria-describedby')).toBe('composer-email-contactId-error');
            expect(wrapper.get('#composer-email-subject-error').text()).toBe('Bitte einen Betreff eingeben.');
            expect(mailField(wrapper, 'subject').attributes('aria-invalid')).toBe('true');
            expect(wrapper.get('#composer-email-cc-error').text()).toBe('Bitte eine gültige Adresse eingeben.');
            expect(wrapper.get('#composer-text-error').text()).toBe('Bitte einen Text eingeben.');
            expect(wrapper.find('.crm-composer [role="alert"]').exists()).toBe(false);
            expect(mailValues(wrapper)).toEqual(['', 'x', '', 'y']);
        });

        it('shows a 422 on `value` in the form\'s message, not under a field', async () => {
            wrapper = await mailTab();
            await pickRecipient(wrapper, 1);
            fetch.mockResolvedValueOnce(json({ errors: { value: ['Dieser Kontakt gehört nicht zu dieser Firma.'] } }, 422));

            await button(wrapper, 'Senden').trigger('click');
            await flushPromises();

            expect(wrapper.get('.crm-composer [role="alert"]').text()).toBe('Dieser Kontakt gehört nicht zu dieser Firma.');
            expect(wrapper.find('#composer-email-contactId-error').exists()).toBe(false);
            expect(wrapper.find('.crm-composer__email .field__error').exists()).toBe(false);
        });

        it('still logs by hand, and clears subject, cc and template', async () => {
            wrapper = await mailTab();
            fetch.mockResolvedValueOnce(json({ subject: 'Ihr Eintrag', body: 'Guten Tag' }));
            await pick(mailField(wrapper, 'template'), 't1');
            await mailField(wrapper, 'cc').setValue('kopie@seeblick.example');
            fetch.mockResolvedValueOnce(json({ entry: entry('e9', '2026-10-30T09:00', { type: 'email_logged', body: 'Guten Tag' }) }));

            await button(wrapper, 'E-Mail erfassen').trigger('click');
            await flushPromises();

            expect(fetch.mock.calls[1][0]).toBe('/admin/api/crm/activities');
            expect(sentBody(fetch, 'POST')).toMatchObject({ kind: 'company', recordId: 'c1', type: 'email_logged', body: 'Guten Tag' });
            expect(mailValues(wrapper)).toEqual(['', '', '', '']);
            expect(document.querySelector('.toast__message').textContent).toBe('Eintrag gespeichert.');
        });

        it('keeps a logged mail\'s 422 on `occurredAt` under the date', async () => {
            wrapper = await mailTab();
            await wrapper.get('.crm-composer textarea').setValue('Guten Tag');
            fetch.mockResolvedValueOnce(json({ errors: { occurredAt: ['Bitte ein gültiges Datum eingeben.'] } }, 422));

            await button(wrapper, 'E-Mail erfassen').trigger('click');
            await flushPromises();

            expect(wrapper.get('#composer-date-error').text()).toBe('Bitte ein gültiges Datum eingeben.');
            expect(wrapper.get('#composer-date').attributes('aria-invalid')).toBe('true');
            expect(wrapper.find('.crm-composer [role="alert"]').exists()).toBe(false);
        });
    });

    describe('a sent mail in the list', () => {
        it.each([
            ['sent', 'Gesendet', 'green'],
            ['failed', 'Nicht gesendet', 'red'],
        ])('shows To, Cc, title, body and the pill of a %s mail', (status, pill, tone) => {
            wrapper = island({
                entries: [sentMail(status, { email: { to: 'anna@seeblick.example', cc: 'kopie@seeblick.example', status } })],
                next: null,
            });

            expect(wrapper.get('.timeline-item__content .muted').element.textContent).toBe('An: anna@seeblick.example\nCc: kopie@seeblick.example\nIhr Eintrag\n\nGuten Tag');
            expect(wrapper.get('.crm-timeline__pill').text()).toBe(pill);
            expect(wrapper.get('.crm-timeline__pill').classes()).toContain(`pill--${tone}`);
        });

        it('leaves out a missing Cc', () => {
            wrapper = island({ entries: [sentMail('sent')], next: null });

            expect(bodies(wrapper)).toEqual(['An: anna@seeblick.example\nIhr Eintrag\n\nGuten Tag']);
        });

        it('shows the anonymised label and no pill', () => {
            wrapper = island({ entries: [sentMail('sent', { title: null, body: null, anonymised: true, email: null })], next: null });

            expect(bodies(wrapper)).toEqual(['Inhalt entfernt']);
            expect(wrapper.find('.crm-timeline__pill').exists()).toBe(false);
        });
    });
});

describe('entries', () => {
    it('gives now in Zurich, whatever the browser', () => {
        expect(nowInZurich(new Date('2026-07-01T22:30:00Z'))).toBe('2026-07-02T00:30');
        expect(nowInZurich(new Date('2026-01-01T12:00:00Z'))).toBe('2026-01-01T13:00');
    });

    it.each([
        ['2026-12-31', '2027-01-01'],
        ['2027-03-27', '2027-03-28'],
        ['2026-10-24', '2026-10-25'],
        ['2028-02-28', '2028-02-29'],
    ])('counts the day after %s as %s', (day, next) => {
        expect(addDays(day, 1)).toBe(next);
    });

    it('formats a date and a month', () => {
        expect(displayDate('2026-03-05T09:07')).toBe('05.03.2026, 09:07');
        expect(monthLabel('2026-03', 'de')).toBe('März 2026');
    });

    it('orders by date, then id', () => {
        expect(isNewer({ occurredAt: '2026-03-05T09:07', id: 'a' }, { occurredAt: '2026-03-05T09:06', id: 'b' })).toBe(true);
        expect(isNewer({ occurredAt: '2026-03-05T09:07', id: 'a' }, { occurredAt: '2026-03-05T09:07', id: 'b' })).toBe(false);
    });

    it('fills tokens in one pass', () => {
        expect(fill('__type__ von __actor__', { type: '__actor__', actor: 'Andrea' })).toBe('__actor__ von Andrea');
    });
});

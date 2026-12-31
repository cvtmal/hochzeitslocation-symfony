import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A public-site script without exports: each test runs it as a script on a fresh page. The server is faked, the
// endpoints have their own tests in QuestionnaireVideosTest.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/questionnaire-videos.js`, 'utf8');

const PAGE = `
    <form action="/schritt/6">
        <button type="submit">Weiter</button>
        <div id="videos" data-url="/videos" data-piece-bytes="4" data-progress="Video %number% von %total%"
             data-done="Fertig." data-retry="Neuer Versuch" data-interrupted="Unterbrochen.">
            <div hidden><input type="file" multiple></div>
            <div data-video-bars></div>
            <div data-video-status role="status"></div>
            <div data-video-list>alte Liste</div>
        </div>
    </form>`;

const json = (body, status = 200) => new Response(JSON.stringify(body), { status });
const at = (received) => json({ id: 'v1', received });
const film = (name = 'Fest.mp4', bytes = '0123456789') => new File([bytes], name, { type: 'video/mp4' });
const input = () => document.querySelector('input');
const status = () => document.querySelector('[data-video-status]').textContent;
const list = () => document.querySelector('[data-video-list]').textContent;
const locked = () => [...document.querySelectorAll('button, input')].map((control) => control.disabled);

let answers;
let requests;

const choose = async (...files) => {
    Object.defineProperty(input(), 'files', { configurable: true, value: files });
    input().dispatchEvent(new Event('change'));
    await vi.advanceTimersByTimeAsync(0);
};

/** What was sent, in short: `announce name size` or `offset:bytes`. */
const sent = () => Promise.all(requests.map(async ({ address, body }) => (address === '/videos'
    ? `announce ${body.get('name')} ${body.get('size')}`
    : `${address} ${body.get('offset')}:${await body.get('piece').text()}`)));

beforeEach(() => {
    vi.useFakeTimers();
    answers = [];
    requests = [];
    vi.stubGlobal('fetch', vi.fn(async (address, options) => {
        if (!options) {
            return new Response('<div data-video-list>neue Liste</div>');
        }
        requests.push({ address, body: options.body });
        const answer = answers.shift();
        if (!answer) {
            throw new TypeError('Failed to fetch');
        }
        return answer;
    }));
    document.body.innerHTML = PAGE;
    new Function(SCRIPT)();
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('questionnaire videos', () => {
    it('shows the field', () => {
        expect(input().parentElement.hidden).toBe(false);
    });

    it('cuts a file into pieces and takes the new list', async () => {
        answers = [at(0), at(4), at(8), at(10)];
        await choose(film());

        expect(await sent()).toEqual(['announce Fest.mp4 10', '/videos/v1 0:0123', '/videos/v1 4:4567', '/videos/v1 8:89']);
        expect(status()).toBe('Fertig.');
        expect(list()).toBe('neue Liste');
        expect(document.querySelector('progress')).toBeNull();
    });

    it('starts where the server stands and follows its number after a wrong offset', async () => {
        answers = [at(2), at(8), at(10)];
        await choose(film());

        expect(await sent()).toEqual(['announce Fest.mp4 10', '/videos/v1 2:2345', '/videos/v1 8:89']);
    });

    it('sends nothing for a video that is already there', async () => {
        answers = [at(10)];
        await choose(film());

        expect(requests).toHaveLength(1);
        expect(status()).toBe('Fertig.');
    });

    it('waits after a dropped connection, announces again and goes on, with everything locked', async () => {
        answers = [at(0), at(4), null, at(4), at(8), at(10)];
        await choose(film());

        expect(status()).toBe('Neuer Versuch');
        expect(document.querySelector('progress').value).toBe(4);
        expect(document.querySelector('label').textContent).toBe('Fest.mp4');
        expect(locked()).toEqual([true, true]);
        await vi.advanceTimersByTimeAsync(1000);

        expect((await sent()).slice(3)).toEqual(['announce Fest.mp4 10', '/videos/v1 4:4567', '/videos/v1 8:89']);
        expect(status()).toBe('Fertig.');
        expect(locked()).toEqual([false, false]);
    });

    it('stops after five new tries without progress', async () => {
        await choose(film(), film('Zwei.mp4'));
        await vi.advanceTimersByTimeAsync(30_000);
        expect(requests).toHaveLength(5);
        await vi.advanceTimersByTimeAsync(1000);

        expect(requests).toHaveLength(6);
        expect(status()).toBe('Unterbrochen.');
        expect(locked()).toEqual([false, false]);
    });

    it('counts the tries anew after progress', async () => {
        const down = [json({}, 502), new Response('<html>'), null, null];
        answers = [at(0), ...down, at(0), at(4), ...down.map(() => null), at(4), at(8), at(10)];
        await choose(film());
        await vi.advanceTimersByTimeAsync(60_000);

        expect(status()).toBe('Fertig.');
    });

    it('shows a refusal with the name of the file and sends the next one', async () => {
        answers = [json({ error: 'Zu gross.' }, 422), at(10)];
        await choose(film('Eins.mp4'), film('Zwei.mp4'));

        expect(await sent()).toEqual(['announce Eins.mp4 10', 'announce Zwei.mp4 10']);
        expect(status()).toBe('Eins.mp4: Zu gross.');
    });

    it.each([
        ['a link that is gone', json({}, 404), 'Unterbrochen.'],
        ['too many requests', json({ error: 'Zu viele Versuche.' }, 429), 'Zu viele Versuche.'],
    ])('stops everything after %s', async (_, answer, sentence) => {
        answers = [answer];
        await choose(film('Eins.mp4'), film('Zwei.mp4'));
        await vi.advanceTimersByTimeAsync(60_000);

        expect(requests).toHaveLength(1);
        expect(status()).toBe(sentence);
    });
});

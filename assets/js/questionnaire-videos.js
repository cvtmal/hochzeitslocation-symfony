// Questionnaire (#105): sends chosen videos one after the other, each cut into pieces, and continues where the server
// stands. The server knows a video by its name and size, so choosing the same file again after a reload goes on too.
// Without JS the field stays hidden and the page points to the links. Self-contained: no imports, no globals.
(() => {
    const block = document.getElementById('videos');
    const input = block?.querySelector('input[type="file"]');
    if (!input) {
        return;
    }
    const { form } = input;
    const { url, progress, done, retry, interrupted } = block.dataset;
    const pieceBytes = Number(block.dataset.pieceBytes);
    const maxFailures = 5;
    const bars = block.querySelector('[data-video-bars]');
    const status = block.querySelector('[data-video-status]');
    input.parentElement.hidden = false;

    const wait = (milliseconds) => new Promise((resolve) => {
        setTimeout(resolve, milliseconds);
    });

    const lock = (locked) => form.querySelectorAll('[type="submit"], [type="file"]').forEach((control) => {
        control.disabled = locked;
    });

    const makeBar = (file) => {
        const label = document.createElement('label');
        const bar = document.createElement('progress');
        bar.className = 'questionnaire__progress';
        bar.max = file.size;
        bar.value = 0;
        label.append(file.name, bar);
        bars.append(label);
        return bar;
    };

    // Throws an error with `answered` for a no of the server; every other error is worth another try.
    const post = async (address, fields) => {
        const body = new FormData();
        Object.entries(fields).forEach(([name, value]) => body.append(name, value));
        const response = await fetch(address, { method: 'POST', body });
        if (response.status >= 500) {
            throw new Error('server');
        }
        const answer = await response.json();
        if (!response.ok) {
            throw Object.assign(new Error('refused'), { answered: true, goesOn: response.status === 422, sentence: answer.error });
        }
        return answer;
    };

    const send = async (file, bar, sentence) => {
        for (let failures = 0; ;) {
            try {
                let { id, received } = await post(url, { name: file.name, size: file.size });
                status.textContent = sentence;
                bar.value = received;
                while (received < file.size) {
                    const offset = received;
                    ({ received } = await post(`${url}/${id}`, { offset, piece: file.slice(offset, offset + pieceBytes) }));
                    bar.value = received;
                    if (received <= offset) {
                        throw new Error('no progress');
                    }
                    failures = 0;
                }
                return;
            } catch (error) {
                if (error.answered || failures === maxFailures) {
                    throw error;
                }
                status.textContent = retry;
                await wait(1000 * 2 ** failures);
                failures += 1;
            }
        }
    };

    const refreshList = async () => {
        const response = await fetch(form.action);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const list = page.querySelector('[data-video-list]');
        if (!response.ok || !list) {
            throw new Error('no list');
        }
        block.querySelector('[data-video-list]').replaceWith(list);
    };

    input.addEventListener('change', async () => {
        const files = [...input.files];
        if (!files.length) {
            return;
        }
        const problems = [];
        input.value = '';
        lock(true);
        const rows = files.map((file) => [file, makeBar(file)]);
        for (const [index, [file, bar]] of rows.entries()) {
            const sentence = progress.replace('%number%', index + 1).replace('%total%', files.length);
            status.textContent = sentence;
            try {
                await send(file, bar, sentence);
            } catch (error) {
                if (!error.goesOn) {
                    problems.push(error.sentence ?? interrupted);
                    break;
                }
                problems.push(`${file.name}: ${error.sentence}`);
            }
        }
        try {
            await refreshList();
        } catch {
            if (!problems.includes(interrupted)) {
                problems.push(interrupted);
            }
        }
        bars.replaceChildren();
        status.textContent = problems.length ? '' : done;
        status.append(...problems.map((problem) => {
            const line = document.createElement('p');
            line.className = 'inquiry-form__error';
            line.textContent = problem;
            return line;
        }));
        lock(false);
        if (document.activeElement === document.body) {
            input.focus({ preventScroll: true });
        }
    });
})();

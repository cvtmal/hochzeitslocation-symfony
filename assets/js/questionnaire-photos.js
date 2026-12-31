// Questionnaire (#102): sends chosen photos one by one through the step's own form and takes the new list from the answer.
// The whole form goes along each time, because a missing text field would be stored as empty. Without JS the button
// «Hochladen» does the same in one request. Self-contained: no imports, no globals.
(() => {
    const block = document.getElementById('dateien');
    const input = block?.querySelector('input[type="file"]');
    if (!input) {
        return;
    }
    const { form } = input;
    const status = block.querySelector('[data-upload-status]');
    const upload = block.querySelector('[name$="[upload]"]');
    upload.hidden = true;

    const lock = (locked) => form.querySelectorAll('[type="submit"], [type="file"]').forEach((control) => {
        control.disabled = locked;
    });

    const send = async (file) => {
        const body = new FormData(form);
        body.append(input.name, file);
        body.append(upload.name, '1');
        const response = await fetch(form.action, { method: 'POST', body });
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const list = page.querySelector('[data-uploads]');
        if (response.ok && list) {
            return { list };
        }
        const error = page.getElementById(`${input.id}_error`) ?? page.querySelector('.inquiry-form__summary');
        if (response.status !== 422 || !error) {
            throw new Error('interrupted');
        }
        const sentence = error.textContent.trim();
        return { refusal: sentence.includes(file.name) ? sentence : `${file.name}: ${sentence}` };
    };

    input.addEventListener('change', async () => {
        const files = [...input.files];
        const refusals = [];
        let list;
        input.value = '';
        input.removeAttribute('aria-invalid');
        document.getElementById(`${input.id}_error`)?.remove();
        lock(true);
        try {
            for (const [index, file] of files.entries()) {
                status.textContent = block.dataset.progress.replace('%number%', index + 1).replace('%total%', files.length);
                if (file.size > Number(block.dataset.maxBytes)) {
                    refusals.push(block.dataset.tooLarge.replace('%name%', () => file.name));
                    continue;
                }
                const answer = await send(file);
                list = answer.list ?? list;
                if (answer.refusal) {
                    refusals.push(answer.refusal);
                }
            }
        } catch {
            refusals.push(block.dataset.interrupted);
        } finally {
            if (list) {
                block.querySelector('[data-uploads]').replaceWith(list);
            }
            status.textContent = refusals.length ? '' : block.dataset.done;
            status.append(...refusals.map((refusal) => {
                const line = document.createElement('p');
                line.className = 'inquiry-form__error';
                line.textContent = refusal;
                return line;
            }));
            lock(false);
            if (document.activeElement === document.body) {
                input.focus({ preventScroll: true });
            }
        }
    });
})();

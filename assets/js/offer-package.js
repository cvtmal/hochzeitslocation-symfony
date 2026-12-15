// /fuer-locations: "Standard anfragen" and "Premium anfragen" also tick their package in the request form. Without JS
// the link still jumps to the form, which opens with Standard chosen. Self-contained: no imports, no globals.
(() => {
    document.querySelectorAll('[data-offer-package]').forEach((link) => {
        link.addEventListener('click', () => {
            const radio = document.querySelector(`#anfrage input[type="radio"][value="${link.dataset.offerPackage}"]`);
            if (radio) {
                radio.checked = true;
            }
        });
    });
})();

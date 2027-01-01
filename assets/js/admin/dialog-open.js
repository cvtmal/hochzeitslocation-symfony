// A refused form (422): the server marks the dialog that has to be open when the page arrives (option `open` of
// admin/components/_modal). Kept out of js/dialog.js, which the public venue page loads within its byte budget.
document.querySelector('dialog[data-dialog-open]')?.showModal();

let timer;
window.jaamToast = (message) => {
  const node = document.querySelector('#jaam-toast');
  node.textContent = message;
  node.hidden = false;
  clearTimeout(timer);
  timer = setTimeout(() => (node.hidden = true), 2250);
};
document.addEventListener('click', (event) => {
  const target = event.target,
    opener = target.closest('[data-dialog]');
  if (opener) document.getElementById(opener.dataset.dialog)?.showModal();
  if (target.matches('dialog.modal') || target.closest('[data-close]')) target.closest('dialog')?.close();
});

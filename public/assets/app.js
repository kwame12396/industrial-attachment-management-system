// Small conveniences only. Every page works without JavaScript.
document.addEventListener('submit', (event) => {
  const button = event.submitter;
  const question = button?.dataset.confirm;
  if (question && !window.confirm(question)) {
    event.preventDefault();
  }
});

const menuButton = document.querySelector('[data-menu]');
menuButton?.addEventListener('click', () => {
  const open = document.body.classList.toggle('menu-open');
  menuButton.setAttribute('aria-expanded', String(open));
});

// Warn before leaving a logbook with unsaved writing.
const guarded = document.querySelector('form[data-guard], [data-guard] form');
if (guarded) {
  let dirty = false;
  guarded.addEventListener('input', () => { dirty = true; });
  guarded.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', (event) => {
    if (dirty) {
      event.preventDefault();
    }
  });
}

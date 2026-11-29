(() => {
  const body = document.body;
  const choices = Array.from(document.querySelectorAll('[data-theme-choice]'));
  const allowed = new Set(['champagne', 'burgundy', 'botanical', 'pearl']);
  const storageKey = 'taha-cosmetic-palette';
  const applyTheme = (theme) => {
    const selected = allowed.has(theme) ? theme : 'botanical';
    body.dataset.palette = selected;
    choices.forEach((button) => {
      const active = button.dataset.themeChoice === selected;
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.setAttribute('content', getComputedStyle(body).getPropertyValue('--paper').trim());
  };
  let savedTheme = 'botanical';
  try { savedTheme = localStorage.getItem(storageKey) || 'botanical'; } catch (_) {}
  applyTheme(savedTheme);
  choices.forEach((button) => button.addEventListener('click', () => {
    const selected = button.dataset.themeChoice;
    applyTheme(selected);
    try { localStorage.setItem(storageKey, selected); } catch (_) {}
  }));

  const clock = document.getElementById('tehran-clock');
  if (!clock) return;
  const dateFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
    timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit'
  });
  const timeFormatter = new Intl.DateTimeFormat('fa-IR', {
    timeZone: 'Asia/Tehran', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
  });
  const updateClock = () => {
    const now = new Date();
    const date = dateFormatter.format(now).replace(/\u200f/g, '');
    const time = timeFormatter.format(now).replace(/\u200f/g, '');
    clock.dateTime = now.toISOString();
    clock.textContent = date + ' · ' + time;
  };
  updateClock();
  window.setInterval(updateClock, 15000);
})();
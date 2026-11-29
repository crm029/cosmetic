(() => {
  const body = document.body;
  const choices = Array.from(document.querySelectorAll('[data-theme-choice]'));
  const allowed = new Set(['champagne', 'burgundy', 'botanical', 'pearl']);
  const storageKey = 'taha-cosmetic-palette';
  const palettes = {
    champagne: { ink:'#39312b', muted:'#88796d', paper:'#f7f1e8', clay:'#b79a78', line:'rgba(57,49,43,.14)' },
    burgundy: { ink:'#38232d', muted:'#8d727c', paper:'#f5edf0', clay:'#873d55', line:'rgba(56,35,45,.15)' },
    botanical: { ink:'#23352c', muted:'#718077', paper:'#f2f5ef', clay:'#718b73', line:'rgba(35,53,44,.14)' },
    pearl: { ink:'#34383d', muted:'#858b91', paper:'#f4f5f6', clay:'#929da8', line:'rgba(52,56,61,.13)' }
  };
  const applyTheme = (theme) => {
    const selected = allowed.has(theme) ? theme : 'botanical';
    body.dataset.palette = selected;
    Object.entries(palettes[selected]).forEach(([name, value]) => body.style.setProperty('--' + name, value));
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
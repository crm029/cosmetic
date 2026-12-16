(() => {
  'use strict';

  const root = document.documentElement;
  const palette = document.querySelector('.taha-palettes');
  const buttons = palette ? Array.from(palette.querySelectorAll('button[data-theme]')) : [];
  const allowed = new Set([
    'champagne', 'burgundy', 'botanical', 'pearl',
    'soft-neutral', 'blush-lilac', 'pomegranate'
  ]);
  const storageKey = 'taha-theme';

  function applyTheme(name, persist = false) {
    const selected = allowed.has(name) ? name : 'champagne';
    root.dataset.theme = selected;

    buttons.forEach((button) => {
      const active = button.dataset.theme === selected;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });

    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) {
      const color = getComputedStyle(document.body).getPropertyValue('--taha-bg').trim();
      if (color) themeColor.setAttribute('content', color);
    }

    if (persist) {
      try { localStorage.setItem(storageKey, selected); } catch (_) {}
    }
  }

  let savedTheme = 'champagne';
  try { savedTheme = localStorage.getItem(storageKey) || 'champagne'; } catch (_) {}
  applyTheme(savedTheme);

  if (palette) {
    palette.addEventListener('click', (event) => {
      const button = event.target.closest('button[data-theme]');
      if (!button || !palette.contains(button)) return;
      event.preventDefault();
      applyTheme(button.dataset.theme, true);
    });
  }

  const clock = document.getElementById('tehran-clock');
  if (clock) {
    try {
      const dateFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit'
      });
      const timeFormatter = new Intl.DateTimeFormat('fa-IR', {
        timeZone: 'Asia/Tehran', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
      });
      const updateClock = () => {
        const now = new Date();
        clock.dateTime = now.toISOString();
        clock.textContent = dateFormatter.format(now) + ' · ' + timeFormatter.format(now);
      };
      updateClock();
      window.setInterval(updateClock, 15000);
    } catch (_) {
      clock.textContent = '';
      clock.hidden = true;
    }
  }

  const shippingMethod = document.querySelector('#shipping-method');
  if (shippingMethod) {
    shippingMethod.addEventListener('change', () => {
      const url = new URL(window.location.href);
      url.searchParams.set('shipping_method', shippingMethod.value === 'pickup' ? 'pickup' : 'post');
      window.location.assign(url.toString());
    });
  }

  document.querySelectorAll('.taha-marquee-track').forEach((track) => {
    if (track.scrollWidth < track.parentElement.clientWidth * 2) {
      track.setAttribute('aria-hidden', 'true');
    }
  });

  if (window.gsap && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const heroCopy = document.querySelector('.taha-hero-copy');
    const scene = document.querySelector('.taha-hero-art');
    if (heroCopy && heroCopy.children.length) {
      window.gsap.from([...heroCopy.children], {
        y: 24, opacity: 0, duration: .8, stagger: .1, ease: 'power2.out'
      });
    }
    if (scene) {
      window.gsap.from(scene, {
        opacity: 0, scale: .94, duration: 1.1, ease: 'power2.out', delay: .15
      });
    }
  }
})();

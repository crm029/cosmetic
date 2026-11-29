/* Whole-store depth, parallax and tactile 3D interactions. No fake product models are generated. */
(() => {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const coarse = window.matchMedia('(pointer: coarse)').matches;
  const finePointer = !coarse && !reduce;
  const $ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const revealTargets = $('.trust-strip,.section-block,.editorial,.featured-spotlight,.about-preview,.page-intro,.shop-layout,.detail-layout,.checkout-layout,.cart-layout,.site-footer');
  if (!reduce && 'IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach(entry => { if (!entry.isIntersecting) return; entry.target.classList.add('depth-reveal', 'is-visible'); observer.unobserve(entry.target); });
    }, { threshold: 0.08, rootMargin: '0px 0px -7% 0px' });
    revealTargets.forEach((element, index) => { if (index > 0) revealObserver.observe(element); else element.classList.add('is-visible'); });
  }
  if (finePointer) {
    const depthCards = $('.product-card,.category-card,.editorial-art,.detail-image,.shop-sidebar,.checkout-summary,.cart-summary');
    depthCards.forEach(card => {
      card.dataset.depthCard = 'true';
      card.addEventListener('pointermove', event => {
        const rect = card.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width;
        const y = (event.clientY - rect.top) / rect.height;
        const rotateY = (x - .5) * 9; const rotateX = (.5 - y) * 7;
        card.style.transform = 'perspective(1000px) rotateX(' + rotateX + 'deg) rotateY(' + rotateY + 'deg) translateZ(8px)';
        card.style.setProperty('--pointer-x', (x * 100) + '%'); card.style.setProperty('--pointer-y', (y * 100) + '%');
      });
      card.addEventListener('pointerleave', () => { card.style.transform = ''; });
    });
    const hero = $('.hero')[0]; const stage = $('.immersive-stage,.hero-art')[0];
    if (hero && stage) {
      hero.addEventListener('pointermove', event => {
        const rect = hero.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width - .5; const y = (event.clientY - rect.top) / rect.height - .5;
        stage.style.transform = 'perspective(1100px) rotateY(' + (x * 5) + 'deg) rotateX(' + (-y * 4) + 'deg)';
      });
      hero.addEventListener('pointerleave', () => { stage.style.transform = ''; });
    }
  }
  $('.product-image img,.detail-image > img').forEach(image => { image.addEventListener('load', () => image.classList.add('depth-image-ready'), { once: true }); });
  if (finePointer) $('.button,.bag-link,.header-actions > a').forEach(control => {
    control.addEventListener('pointerenter', () => control.style.transform = 'translateY(-2px) translateZ(8px)');
    control.addEventListener('pointerleave', () => control.style.transform = '');
  });
})();

<dialog class="review-lightbox-dialog" id="review-photo-dialog" aria-labelledby="review-lightbox-service">
  <div class="review-lightbox-shell">
    <div class="review-lightbox-stage">
      <img id="review-lightbox-img" src="" alt="">
      <button type="button" class="review-lightbox-nav review-lightbox-nav--prev" id="review-lightbox-prev" aria-label="Previous photograph" hidden>&lsaquo;</button>
      <button type="button" class="review-lightbox-nav review-lightbox-nav--next" id="review-lightbox-next" aria-label="Next photograph" hidden>&rsaquo;</button>
      <span class="review-lightbox-counter" id="review-lightbox-counter" hidden>1 / 1</span>
    </div>
    <div class="review-lightbox-info">
      <div class="satisfaction-stars" id="review-lightbox-stars" aria-label=""></div>
      <h3 id="review-lightbox-service" style="margin: 0; font-family: var(--font-display); font-size: 1.15rem;"></h3>
      <p id="review-lightbox-feedback" style="margin: 0; font-size: 0.92rem; color: var(--muted); line-height: 1.55;"></p>
      <div style="margin-block-start: auto; padding-block-start: 0.75rem; border-block-start: 1px solid var(--rule); font-size: 0.84rem;">
        <div id="review-lightbox-author" style="font-weight: 600; color: var(--ink);"></div>
        <div id="review-lightbox-date" style="color: var(--muted); font-size: 0.78rem; margin-top: 0.15rem;"></div>
      </div>
      <button type="button" class="btn btn-secondary" id="review-lightbox-close" style="width: 100%;">Close</button>
    </div>
  </div>
</dialog>

<script>
  (function () {
    const dialog = document.getElementById('review-photo-dialog');
    const imgEl = document.getElementById('review-lightbox-img');
    const prevBtn = document.getElementById('review-lightbox-prev');
    const nextBtn = document.getElementById('review-lightbox-next');
    const counterEl = document.getElementById('review-lightbox-counter');
    const starsEl = document.getElementById('review-lightbox-stars');
    const serviceEl = document.getElementById('review-lightbox-service');
    const feedbackEl = document.getElementById('review-lightbox-feedback');
    const authorEl = document.getElementById('review-lightbox-author');
    const dateEl = document.getElementById('review-lightbox-date');
    const closeBtn = document.getElementById('review-lightbox-close');

    let photos = [];
    let currentIndex = 0;

    function renderStarRow(rating) {
      if (!starsEl) return;
      const clamped = Math.max(0, Math.min(5, Number(rating || 0)));
      starsEl.setAttribute('aria-label', `${clamped} out of 5 stars`);
      starsEl.textContent = '';
      for (let i = 1; i <= 5; i += 1) {
        const span = document.createElement('span');
        span.textContent = i <= clamped ? '★' : '☆';
        span.style.fontSize = '1.05rem';
        span.setAttribute('aria-hidden', 'true');
        starsEl.appendChild(span);
      }
    }

    function updateSlide() {
      if (!imgEl || !photos.length) return;
      currentIndex = (currentIndex + photos.length) % photos.length;
      imgEl.src = photos[currentIndex];
      imgEl.alt = `${serviceEl?.textContent || 'Customer repair'} photo ${currentIndex + 1} of ${photos.length}`;

      const hasMulti = photos.length > 1;
      if (prevBtn) prevBtn.hidden = !hasMulti;
      if (nextBtn) nextBtn.hidden = !hasMulti;
      if (counterEl) {
        counterEl.hidden = !hasMulti;
        counterEl.textContent = `${currentIndex + 1} / ${photos.length}`;
      }
    }

    function closeLightbox() {
      document.body.classList.remove('is-lightbox-open');
      if (dialog && dialog.open) {
        dialog.close();
      }
    }

    function syncExpandButtons() {
      document.querySelectorAll('.satisfaction-card-feedback-wrap').forEach((wrap) => {
        const textEl = wrap.querySelector('[data-review-feedback-text]');
        const btn = wrap.querySelector('.satisfaction-expand-btn');
        if (!textEl || !btn) return;
        if (btn.getAttribute('aria-expanded') === 'true') {
          btn.hidden = false;
          return;
        }
        textEl.classList.add('is-collapsed');
        const overflows = textEl.scrollHeight > textEl.clientHeight + 2;
        btn.hidden = !overflows;
      });
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', syncExpandButtons, { once: true });
    } else {
      syncExpandButtons();
    }
    window.addEventListener('resize', syncExpandButtons, { passive: true });
    document.fonts?.ready?.then(syncExpandButtons);

    document.addEventListener('click', (e) => {
      const expandBtn = e.target.closest('.satisfaction-expand-btn');
      if (expandBtn) {
        const wrap = expandBtn.closest('.satisfaction-card-feedback-wrap');
        const textEl = wrap?.querySelector('[data-review-feedback-text]') || expandBtn.previousElementSibling;
        if (textEl) {
          const collapsed = textEl.classList.toggle('is-collapsed');
          expandBtn.textContent = collapsed ? 'Read more' : 'Show less';
          expandBtn.setAttribute('aria-expanded', String(!collapsed));
        }
        return;
      }

      const trigger = e.target.closest('[data-review-photos]');
      if (!trigger || !dialog) return;

      try {
        photos = JSON.parse(trigger.dataset.reviewPhotos || '[]');
      } catch {
        photos = [];
      }

      if (!photos.length) return;

      currentIndex = Number(trigger.dataset.reviewIndex || 0);
      renderStarRow(trigger.dataset.reviewRating || 5);

      if (serviceEl) serviceEl.textContent = trigger.dataset.reviewService || 'Device Repair';
      if (feedbackEl) {
        const fb = (trigger.dataset.reviewFeedback || '').trim();
        feedbackEl.textContent = fb ? `“${fb}”` : '';
        feedbackEl.hidden = fb === '';
      }
      if (authorEl) authorEl.textContent = `${trigger.dataset.reviewAuthor || 'Customer'} · Verified Customer`;
      if (dateEl) dateEl.textContent = trigger.dataset.reviewDate || '';

      updateSlide();
      document.body.classList.add('is-lightbox-open');
      dialog.showModal();
    });

    prevBtn?.addEventListener('click', () => {
      currentIndex -= 1;
      updateSlide();
    });

    nextBtn?.addEventListener('click', () => {
      currentIndex += 1;
      updateSlide();
    });

    closeBtn?.addEventListener('click', closeLightbox);

    dialog?.addEventListener('click', (e) => {
      if (e.target === dialog) closeLightbox();
    });

    dialog?.addEventListener('close', () => {
      document.body.classList.remove('is-lightbox-open');
    });

    dialog?.addEventListener('keydown', (e) => {
      if (photos.length <= 1) return;
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        currentIndex -= 1;
        updateSlide();
      } else if (e.key === 'ArrowRight') {
        e.preventDefault();
        currentIndex += 1;
        updateSlide();
      }
    });
  })();
</script>

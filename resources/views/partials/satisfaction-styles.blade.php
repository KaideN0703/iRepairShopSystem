<style>
  html:has(dialog[open]),
  body.is-lightbox-open {
    overflow: hidden;
  }

  /* Customer Satisfaction Unified Section */
  .satisfaction-band {
    padding-block: clamp(3.25rem, 6vw, 4.75rem);
    border-block-end: 1px solid var(--rule);
  }

  .satisfaction-header {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.35rem;
    margin-block-end: 2.25rem;
  }

  .satisfaction-header h2 {
    margin: 0;
  }

  .satisfaction-header .lead {
    margin: 0.35rem auto 0;
    max-inline-size: 56ch;
  }

  .satisfaction-summary {
    margin-block-start: 1.15rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.35rem;
  }

  .satisfaction-score-num {
    font-family: var(--font-display);
    font-weight: 700;
    font-size: clamp(2.5rem, 2rem + 1.8vw, 3.25rem);
    line-height: 1;
    color: var(--ink);
    font-variant-numeric: tabular-nums;
    letter-spacing: -0.02em;
  }

  .satisfaction-stars {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    color: light-dark(#b45309, #f5a614);
  }

  .satisfaction-stars svg {
    inline-size: 1.05rem;
    block-size: 1.05rem;
    flex-shrink: 0;
  }

  .satisfaction-star-empty {
    color: var(--rule);
  }

  .satisfaction-count-label {
    font-size: 0.9rem;
    color: var(--muted);
    font-variant-numeric: tabular-nums;
  }

  /* Responsive Card Grid: 1 col mobile, 2 cols tablet, 3 cols desktop */
  .satisfaction-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1.25rem;
  }

  @media (min-width: 640px) {
    .satisfaction-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }

  @media (min-width: 1024px) {
    .satisfaction-grid {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  /* Customer Review Card */
  .satisfaction-card {
    display: flex;
    flex-direction: column;
    background: var(--surface);
    border: 1px solid var(--rule);
    border-radius: var(--r-panel);
    overflow: hidden;
    transition: border-color 160ms ease-out;
  }

  .satisfaction-card:hover {
    border-color: var(--action);
  }

  .satisfaction-card-media {
    position: relative;
    background: var(--tray);
    border-block-end: 1px solid var(--rule);
  }

  .satisfaction-photo-trigger {
    display: block;
    width: 100%;
    padding: 0;
    border: 0;
    background: transparent;
    aspect-ratio: 4 / 3;
    overflow: hidden;
    cursor: zoom-in;
  }

  .satisfaction-photo-trigger img {
    inline-size: 100%;
    block-size: 100%;
    object-fit: cover;
    object-position: center 24%;
    display: block;
  }

  .satisfaction-photo-count {
    position: absolute;
    inset-block-end: 0.6rem;
    inset-inline-end: 0.6rem;
    padding: 0.2rem 0.55rem;
    border-radius: var(--r-pill);
    background: rgba(15, 18, 24, 0.78);
    color: #ffffff;
    font-size: 0.74rem;
    font-weight: 600;
    pointer-events: none;
  }

  .satisfaction-thumbs {
    display: flex;
    gap: 0.4rem;
    padding: 0.45rem 0.75rem;
    background: var(--tray);
    border-block-start: 1px solid var(--rule);
  }

  .satisfaction-thumb-btn {
    inline-size: 46px;
    block-size: 36px;
    padding: 0;
    border: 1px solid var(--rule);
    border-radius: var(--r-slip);
    overflow: hidden;
    background: var(--surface);
    cursor: zoom-in;
  }

  .satisfaction-thumb-btn:hover {
    border-color: var(--action-text);
  }

  .satisfaction-thumb-btn img {
    inline-size: 100%;
    block-size: 100%;
    object-fit: cover;
    display: block;
  }

  .satisfaction-card-body {
    padding: 1.25rem;
    display: flex;
    flex-direction: column;
    flex: 1;
    gap: 0.65rem;
  }

  .satisfaction-card-service {
    margin: 0;
    font-family: var(--font-display);
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.25;
    color: var(--ink);
  }

  .satisfaction-card-feedback-wrap {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.35rem;
  }

  .satisfaction-card-feedback {
    margin: 0;
    color: var(--muted);
    font-size: 0.9375rem;
    line-height: 1.55;
    max-inline-size: none;
    overflow-wrap: anywhere;
  }

  .satisfaction-card-feedback.is-collapsed {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .satisfaction-expand-btn {
    display: inline-flex;
    align-items: center;
    min-block-size: 36px;
    padding: 0.35rem 0;
    border: 0;
    background: transparent;
    color: var(--action-text);
    font: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    touch-action: manipulation;
  }

  .satisfaction-expand-btn[hidden] {
    display: none;
  }

  .satisfaction-expand-btn:hover {
    text-decoration: underline;
  }

  .satisfaction-card-footer {
    margin-block-start: auto;
    padding-block-start: 0.85rem;
    border-block-start: 1px solid var(--rule);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
  }

  .satisfaction-author-wrap {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
  }

  .satisfaction-avatar {
    flex: 0 0 36px;
    inline-size: 36px;
    block-size: 36px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-family: var(--font-display);
    font-size: 0.85rem;
    font-weight: 700;
    background: var(--tray);
    border: 1px solid var(--rule);
    color: var(--ink);
    user-select: none;
  }

  .satisfaction-author-meta {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    min-width: 0;
  }

  .satisfaction-author-name {
    font-weight: 600;
    font-size: 0.9375rem;
    color: var(--ink);
    line-height: 1.2;
  }

  .satisfaction-verified {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ok);
    line-height: 1.2;
  }

  .satisfaction-verified svg {
    inline-size: 0.85rem;
    block-size: 0.85rem;
    flex-shrink: 0;
  }

  .satisfaction-date {
    flex-shrink: 0;
    font-size: 0.78rem;
    color: var(--muted);
    font-variant-numeric: tabular-nums;
  }

  .satisfaction-footer-cta {
    margin-block-start: 2rem;
    display: flex;
    justify-content: center;
  }

  .satisfaction-empty {
    max-inline-size: 46ch;
    margin-inline: auto;
    padding: 1.5rem;
    border: 1px dashed var(--rule);
    border-radius: var(--r-panel);
    background: var(--surface);
    color: var(--muted);
    font-size: 0.95rem;
    text-align: center;
  }

  /* Lightbox Dialog */
  dialog.review-lightbox-dialog {
    margin: auto;
    padding: 0;
    max-inline-size: min(94dvw, 900px);
    max-block-size: 92dvh;
    background: var(--surface);
    color: var(--ink);
    border: 1px solid var(--rule);
    border-radius: var(--r-panel);
    overflow: hidden;
  }

  dialog.review-lightbox-dialog::backdrop {
    background-color: rgba(15, 18, 24, 0.8);
  }

  .review-lightbox-shell {
    display: grid;
    grid-template-columns: 1fr 290px;
    max-block-size: 92dvh;
  }

  @media (max-width: 720px) {
    .review-lightbox-shell {
      grid-template-columns: 1fr;
    }
  }

  .review-lightbox-stage {
    position: relative;
    background: var(--tray);
    display: flex;
    align-items: center;
    justify-content: center;
    min-block-size: 260px;
    max-block-size: 76dvh;
    overflow: hidden;
  }

  .review-lightbox-stage img {
    max-inline-size: 100%;
    max-block-size: 76dvh;
    inline-size: auto;
    block-size: auto;
    object-fit: contain;
    display: block;
  }

  .review-lightbox-nav {
    position: absolute;
    inset-block-start: 50%;
    transform: translateY(-50%);
    inline-size: 2.5rem;
    block-size: 2.5rem;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.25);
    background: rgba(15, 18, 24, 0.72);
    color: #ffffff;
    font-size: 1.15rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
  }

  .review-lightbox-nav:hover {
    background: rgba(15, 18, 24, 0.92);
  }

  .review-lightbox-nav--prev {
    inset-inline-start: 0.75rem;
  }

  .review-lightbox-nav--next {
    inset-inline-end: 0.75rem;
  }

  .review-lightbox-counter {
    position: absolute;
    inset-block-end: 0.75rem;
    inset-inline-start: 50%;
    transform: translateX(-50%);
    padding: 0.25rem 0.65rem;
    border-radius: var(--r-pill);
    background: rgba(15, 18, 24, 0.78);
    color: #ffffff;
    font-size: 0.78rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
  }

  .review-lightbox-info {
    padding: 1.4rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    border-inline-start: 1px solid var(--rule);
    overflow-y: auto;
  }

  @media (max-width: 720px) {
    .review-lightbox-info {
      border-inline-start: 0;
      border-block-start: 1px solid var(--rule);
    }
  }
</style>

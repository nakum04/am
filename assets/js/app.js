(() => {
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
  const apiShareUrl = document.documentElement.dataset.shareApi || './api/share-link.php';

  let currentShareData = null;

  async function requestShareLink(listingId, channel = 'copy', logEvent = true) {
    const res = await fetch(apiShareUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({
        listing_id: Number(listingId),
        channel,
        log_event: Boolean(logEvent),
        csrf_token: csrfToken
      })
    });

    const data = await res.json().catch(() => ({ ok: false, error: 'Invalid server response' }));
    return { status: res.status, data };
  }

  function updateShareModalUI(payload) {
    currentShareData = payload;
    const modalEl = document.getElementById('shareLinkModal');
    if (!modalEl) return;

    modalEl.querySelector('[data-share-title]').textContent = payload.listing_title || 'Platform Listing';
    modalEl.querySelector('[data-share-commission]').textContent = payload.commission_label || '';
    modalEl.querySelector('[data-share-count]').textContent = String(payload.share_count ?? 0);
    const input = modalEl.querySelector('[data-share-url-input]');
    if (input) input.value = payload.share_url || '';

    const testLink = modalEl.querySelector('[data-share-test-link]');
    if (testLink) testLink.href = payload.share_url || '#';

    const nativeBtn = modalEl.querySelector('[data-share-native]');
    if (nativeBtn) {
      nativeBtn.classList.toggle('d-none', typeof navigator.share !== 'function');
    }

    const statusEl = modalEl.querySelector('[data-share-feedback]');
    if (statusEl) statusEl.classList.add('d-none');

    // Also update card badge if present
    const cardCounter = document.querySelector(`[data-listing-share-count="${payload.listing_id}"]`);
    if (cardCounter) {
      cardCounter.textContent = `${payload.share_count} shares`;
    }
  }

  function showShareFeedback(msg, isError = false) {
    const modalEl = document.getElementById('shareLinkModal');
    if (!modalEl) return;
    const statusEl = modalEl.querySelector('[data-share-feedback]');
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.className = `alert py-2 px-3 small mt-3 mb-0 ${isError ? 'alert-danger' : 'alert-success'}`;
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-share-btn]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const listingId = btn.dataset.listingId;
        const isAgent = document.documentElement.dataset.agentLoggedIn === '1';

        if (!isAgent) {
          const authModal = document.getElementById('agentAuthPromptModal');
          if (authModal && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(authModal).show();
          } else {
            window.location.href = btn.dataset.loginUrl || './agent-login.php';
          }
          return;
        }

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generating...';

        try {
          // Generating/fetching the personalized share link records a share action
          const { status, data } = await requestShareLink(listingId, 'direct', true);
          if (status === 401) {
            const authModal = document.getElementById('agentAuthPromptModal');
            if (authModal && window.bootstrap) {
              bootstrap.Modal.getOrCreateInstance(authModal).show();
            }
            return;
          }
          if (!data.ok) {
            alert(data.error || 'Could not generate affiliate link.');
            return;
          }
          updateShareModalUI(data);
          const modalEl = document.getElementById('shareLinkModal');
          if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
          }
        } catch (err) {
          alert('Network error while generating share link.');
        } finally {
          btn.disabled = false;
          btn.innerHTML = originalHtml;
        }
      });
    });

    const copyBtn = document.querySelector('[data-share-copy]');
    if (copyBtn) {
      copyBtn.addEventListener('click', async () => {
        if (!currentShareData) return;
        const url = currentShareData.share_url;
        try {
          await navigator.clipboard.writeText(url);
          showShareFeedback(`Affiliate link copied! Share #${currentShareData.share_count} is active in your logs.`);
        } catch (_) {
          const input = document.querySelector('[data-share-url-input]');
          if (input) {
            input.select();
            document.execCommand('copy');
            showShareFeedback(`Affiliate link copied! Share #${currentShareData.share_count} is active in your logs.`);
          }
        }
      });
    }

    const nativeBtn = document.querySelector('[data-share-native]');
    if (nativeBtn) {
      nativeBtn.addEventListener('click', async () => {
        if (!currentShareData || typeof navigator.share !== 'function') return;
        try {
          await navigator.share({
            title: currentShareData.listing_title,
            text: `Check out ${currentShareData.listing_title} via my partner link:`,
            url: currentShareData.share_url
          });
          const { data } = await requestShareLink(currentShareData.listing_id, 'web_share', true);
          if (data && data.ok) updateShareModalUI(data);
          showShareFeedback('Shared successfully and logged.');
        } catch (_) {
          // User cancelled native share
        }
      });
    }

    document.querySelectorAll('[data-share-channel]').forEach((chBtn) => {
      chBtn.addEventListener('click', async () => {
        if (!currentShareData) return;
        const channel = chBtn.dataset.shareChannel;
        const encodedUrl = encodeURIComponent(currentShareData.share_url);
        const encodedText = encodeURIComponent(`Discover ${currentShareData.listing_title}: `);

        let target = '';
        if (channel === 'whatsapp') {
          target = `https://wa.me/?text=${encodedText}${encodedUrl}`;
        } else if (channel === 'twitter') {
          target = `https://twitter.com/intent/tweet?text=${encodedText}&url=${encodedUrl}`;
        } else if (channel === 'email') {
          target = `mailto:?subject=${encodeURIComponent(currentShareData.listing_title)}&body=${encodedText}${encodedUrl}`;
        }

        if (target) {
          window.open(target, '_blank', 'noopener,noreferrer');
          const { data } = await requestShareLink(currentShareData.listing_id, channel, true);
          if (data && data.ok) updateShareModalUI(data);
          showShareFeedback(`Shared via ${channel} and recorded in your share logs.`);
        }
      });
    });

    // Mobile bottom bar Search trigger
    const mobileSearchBtn = document.querySelector('[data-mobile-search-trigger]');
    if (mobileSearchBtn) {
      mobileSearchBtn.addEventListener('click', () => {
        const searchInput = document.getElementById('directorySearchInput');
        if (searchInput) {
          searchInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
          setTimeout(() => searchInput.focus(), 300);
        } else {
          window.location.href = mobileSearchBtn.dataset.homeUrl || './index.php#directorySearchInput';
        }
      });
    }

    // Contact Us form client-side validation
    const contactForm = document.getElementById('contactUsForm');
    if (contactForm) {
      const infoInput = document.getElementById('contactInfo');
      const validateContactInfo = () => {
        if (!infoInput) return true;
        const val = infoInput.value.trim();
        const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val);
        const digits = val.replace(/\D/g, '');
        const phoneOk = /^[0-9+\-\s().]{7,25}$/.test(val) && digits.length >= 7;
        if (!val || (!emailOk && !phoneOk)) {
          infoInput.setCustomValidity('Please enter a valid email address or phone number.');
          return false;
        }
        infoInput.setCustomValidity('');
        return true;
      };

      if (infoInput) {
        infoInput.addEventListener('input', validateContactInfo);
      }

      contactForm.addEventListener('submit', (event) => {
        validateContactInfo();
        if (!contactForm.checkValidity()) {
          event.preventDefault();
          event.stopPropagation();
        }
        contactForm.classList.add('was-validated');
      });
    }
  });
})();

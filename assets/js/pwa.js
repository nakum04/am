(() => {
  const swUrl = document.documentElement.dataset.swUrl || './sw.js';
  const swScope = document.documentElement.dataset.swScope || './';
  const storageKey = document.documentElement.dataset.pwaKey || 'affiliatehub_pwa_installed';

  if (typeof window.deferredPrompt === 'undefined') {
    window.deferredPrompt = null;
  }

  let hasRelatedInstalledApp = false;

  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) {
      return;
    }
    navigator.serviceWorker
      .register(swUrl, { scope: swScope, updateViaCache: 'none' })
      .then((reg) => {
        if (reg && typeof reg.update === 'function') {
          reg.update().catch(() => {});
        }
      })
      .catch((err) => {
        console.warn('Service worker registration failed:', err);
      });
  }

  if (document.readyState === 'complete') {
    registerServiceWorker();
  } else {
    window.addEventListener('load', registerServiceWorker);
  }

  function isRunningStandalone() {
    return (
      window.matchMedia('(display-mode: standalone)').matches ||
      window.matchMedia('(display-mode: minimal-ui)').matches ||
      window.navigator.standalone === true
    );
  }

  function setButtonInstalled(installed) {
    const buttons = document.querySelectorAll('[data-pwa-install-btn]');
    buttons.forEach((btn) => {
      const defaultLabel = btn.dataset.installLabel || 'Install App';
      const installedLabel = btn.dataset.installedLabel || 'App Installed';
      const iconEl = btn.querySelector('[data-pwa-icon]');
      const labelEl = btn.querySelector('[data-pwa-label]');

      if (installed) {
        btn.classList.remove('btn-primary', 'btn-install-cta');
        btn.classList.add('btn-success', 'is-installed');
        btn.setAttribute('aria-pressed', 'true');
        btn.title = 'Application is installed on your device';
        if (iconEl) iconEl.className = 'bi bi-check-circle-fill me-1';
        if (labelEl) labelEl.textContent = installedLabel;
        else btn.textContent = installedLabel;
      } else {
        btn.classList.remove('btn-success', 'is-installed');
        btn.classList.add('btn-install-cta');
        btn.setAttribute('aria-pressed', 'false');
        btn.title = 'Install this application on your home screen or desktop';
        if (iconEl) iconEl.className = 'bi bi-download me-1';
        if (labelEl) labelEl.textContent = defaultLabel;
        else btn.textContent = defaultLabel;
      }
    });
  }

  async function syncInstallState() {
    if (isRunningStandalone()) {
      localStorage.setItem(storageKey, '1');
      setButtonInstalled(true);
      return;
    }

    // If browser fired beforeinstallprompt, app is installable (not installed)
    if (window.deferredPrompt) {
      localStorage.removeItem(storageKey);
      setButtonInstalled(false);
      return;
    }

    // Check getInstalledRelatedApps if supported and declared in manifest
    if ('getInstalledRelatedApps' in navigator) {
      try {
        const related = await navigator.getInstalledRelatedApps();
        if (Array.isArray(related) && related.length > 0) {
          hasRelatedInstalledApp = true;
          localStorage.setItem(storageKey, '1');
          setButtonInstalled(true);
          return;
        }
      } catch (_) {
        // Ignore API restrictions
      }
    }

    const wasInstalled = localStorage.getItem(storageKey) === '1';
    setButtonInstalled(wasInstalled);
  }

  function showInstallHelpModal(isAlreadyInstalled) {
    const modalEl = document.getElementById('pwaInstallHelpModal');
    if (!modalEl || !window.bootstrap) {
      return;
    }

    const titleEl = modalEl.querySelector('[data-pwa-modal-title]');
    const titleTextEl = modalEl.querySelector('[data-pwa-modal-title-text]');
    const titleIconEl = modalEl.querySelector('[data-pwa-modal-icon]');
    const msgEl = modalEl.querySelector('[data-pwa-help-text]');
    const resetBtn = modalEl.querySelector('[data-pwa-reset-btn]');

    if (isAlreadyInstalled) {
      if (titleIconEl) {
        if (!titleIconEl.dataset.defaultStyle && titleIconEl.getAttribute('style')) {
          titleIconEl.dataset.defaultStyle = titleIconEl.getAttribute('style');
        }
        titleIconEl.className = 'bi bi-check-circle-fill me-2 text-success';
        titleIconEl.removeAttribute('style');
      }
      if (titleTextEl) {
        titleTextEl.textContent = 'Already Installed';
      } else if (titleEl) {
        titleEl.innerHTML = '<i class="bi bi-check-circle-fill me-2 text-success"></i>Already Installed';
      }
      if (msgEl) {
        msgEl.innerHTML = hasRelatedInstalledApp
          ? 'This application is <strong>already installed</strong> on your device. Launch it from your desktop, home screen, app launcher, or the <strong>Open in app</strong> icon in the address bar.'
          : 'This application appears to be <strong>already installed</strong> on your device. Open it from your home screen or app launcher. If you already uninstalled it, click <strong>Reset Install Status</strong> below to re-enable installation.';
      }
      if (resetBtn) {
        resetBtn.classList.toggle('d-none', hasRelatedInstalledApp);
      }
    } else {
      const defaultTitle = titleEl?.dataset.defaultTitle || 'Install App';
      if (titleIconEl) {
        titleIconEl.className = titleIconEl.dataset.defaultIcon || 'bi bi-phone me-2 text-primary';
        if (titleIconEl.dataset.defaultStyle) {
          titleIconEl.setAttribute('style', titleIconEl.dataset.defaultStyle);
        }
      }
      if (titleTextEl) {
        titleTextEl.textContent = defaultTitle;
      } else if (titleEl) {
        titleEl.innerHTML = `<i class="bi bi-phone me-2 text-primary"></i>${defaultTitle}`;
      }
      if (resetBtn) {
        resetBtn.classList.add('d-none');
      }
      if (msgEl) {
        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
        msgEl.innerHTML = isIOS
          ? 'On iOS Safari, tap the <strong>Share</strong> icon <i class="bi bi-box-arrow-up"></i> in the browser bar and choose <strong>Add to Home Screen</strong>.'
          : 'One-click browser install prompt is not available in this browser right now. Use your browser menu (<i class="bi bi-three-dots-vertical"></i>) or the install icon in the address bar and select <strong>Install App</strong> / <strong>Add to Home Screen</strong>.';
      }
    }

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }

  // Browser fires beforeinstallprompt when app is installable (and again if uninstalled)
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    window.deferredPrompt = e;
    hasRelatedInstalledApp = false;
    localStorage.removeItem(storageKey);
    setButtonInstalled(false);
  });

  window.addEventListener('appinstalled', () => {
    window.deferredPrompt = null;
    localStorage.setItem(storageKey, '1');
    setButtonInstalled(true);
  });

  const displayModeQuery = window.matchMedia('(display-mode: standalone)');
  if (displayModeQuery.addEventListener) {
    displayModeQuery.addEventListener('change', syncInstallState);
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
      syncInstallState();
    }
  });
  window.addEventListener('focus', syncInstallState);

  function initUI() {
    syncInstallState();

    document.querySelectorAll('[data-pwa-install-btn]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const promptEvent = window.deferredPrompt;
        if (promptEvent) {
          window.deferredPrompt = null;
          try {
            await promptEvent.prompt();
            const choice = await promptEvent.userChoice;
            if (choice && choice.outcome === 'accepted') {
              localStorage.setItem(storageKey, '1');
              setButtonInstalled(true);
            } else {
              localStorage.removeItem(storageKey);
              setButtonInstalled(false);
            }
          } catch (err) {
            console.warn('PWA install prompt failed:', err);
            setButtonInstalled(false);
          }
          return;
        }

        // Never show fallback install modal when already running in standalone mode
        if (isRunningStandalone()) {
          setButtonInstalled(true);
          return;
        }

        const isAlreadyInstalled =
          hasRelatedInstalledApp || localStorage.getItem(storageKey) === '1';
        showInstallHelpModal(isAlreadyInstalled);
      });
    });

    const resetBtn = document.querySelector('[data-pwa-reset-btn]');
    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        hasRelatedInstalledApp = false;
        localStorage.removeItem(storageKey);
        setButtonInstalled(false);
        const modalEl = document.getElementById('pwaInstallHelpModal');
        if (modalEl && window.bootstrap) {
          bootstrap.Modal.getInstance(modalEl)?.hide();
        }
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initUI);
  } else {
    initUI();
  }
})();

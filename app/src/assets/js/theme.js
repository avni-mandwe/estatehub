/**
 * EstateHub Global UI Helpers (theme.js)
 * - Dark mode persistence via localStorage ('estatehub_theme')
 * - Floating toast notifications (window.ehToast)
 * - Segmented controls & bedroom pill interactivity
 * - Automatic CSRF token injection for fetch()
 */
(function () {
  'use strict';

  const STORAGE_KEY = 'estatehub_theme';

  function getTheme() {
    return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  function applyTheme(theme) {
    const next = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch (e) {
      // Ignore storage failures in restricted contexts
    }
    syncThemeButtons(next);
    window.dispatchEvent(new CustomEvent('eh:themechange', { detail: { theme: next } }));
  }

  function syncThemeButtons(theme) {
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      const sun = btn.querySelector('[data-icon-sun]');
      const moon = btn.querySelector('[data-icon-moon]');
      if (sun && moon) {
        sun.style.display = theme === 'dark' ? 'inline-flex' : 'none';
        moon.style.display = theme === 'dark' ? 'none' : 'inline-flex';
      }
      btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
      btn.setAttribute('title', theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
    });

    document.querySelectorAll('[data-theme-switch]').forEach((input) => {
      input.checked = theme === 'dark';
    });
  }

  window.ehSetTheme = applyTheme;
  window.ehToggleTheme = function () {
    applyTheme(getTheme() === 'dark' ? 'light' : 'dark');
  };

  window.ehToast = function (message, type = 'info', timeoutMs = 4200) {
    let container = document.getElementById('eh-toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'eh-toast-container';
      container.className = 'eh-toast-container';
      document.body.appendChild(container);
    }

    const validTypes = ['success', 'danger', 'warning', 'info'];
    const tone = validTypes.includes(type) ? type : 'info';

    const toast = document.createElement('div');
    toast.className = `eh-toast eh-toast-${tone}`;
    toast.setAttribute('role', 'status');

    const textEl = document.createElement('div');
    textEl.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close btn-sm';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.addEventListener('click', () => toast.remove());

    toast.appendChild(textEl);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    if (timeoutMs > 0) {
      setTimeout(() => {
        if (toast.parentNode) {
          toast.remove();
        }
      }, timeoutMs);
    }
  };

  window.ehCsrfToken = function () {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  };

  document.addEventListener('DOMContentLoaded', function () {
    syncThemeButtons(getTheme());

    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.addEventListener('click', window.ehToggleTheme);
    });

    document.querySelectorAll('[data-theme-switch]').forEach((input) => {
      input.addEventListener('change', function () {
        applyTheme(input.checked ? 'dark' : 'light');
      });
    });

    // Interactive segmented controls & bedroom pills
    document.querySelectorAll('[data-eh-group]').forEach((group) => {
      group.addEventListener('click', function (ev) {
        const btn = ev.target.closest('button');
        if (!btn || !group.contains(btn)) return;
        group.querySelectorAll('button').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
      });
    });

    // Render any server-side flash messages queued in data-eh-flashes
    const flashHolder = document.getElementById('eh-server-flashes');
    if (flashHolder) {
      try {
        const flashes = JSON.parse(flashHolder.textContent || '[]');
        flashes.forEach((f) => window.ehToast(f.message, f.type));
      } catch (e) {
        // Ignore malformed flash payload
      }
    }
  });
})();

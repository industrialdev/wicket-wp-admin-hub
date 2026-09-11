/**
 * Wicket Admin Hub - Theme Switcher Module
 * Handles light/dark mode toggling, syncing with documentElement,
 * localStorage, and saving preference via AJAX.
 */
(function() {
  'use strict';

  window.WicketAdminHub = window.WicketAdminHub || {};

  window.WicketAdminHub.initThemeSwitcher = function() {
    const config = window.wicketAdminHubConfig || {};
    const toggleBtns = document.querySelectorAll('.wicket-theme-toggle-btn, [data-act="theme"]');

    function getCurrentTheme() {
      return document.documentElement.getAttribute('data-wk-theme') === 'light' ? 'light' : 'dark';
    }

    function updateToggleUI(theme) {
      toggleBtns.forEach(function(btn) {
        const nextTheme = theme === 'light' ? 'dark' : 'light';
        btn.setAttribute('aria-label', 'Switch to ' + nextTheme + ' mode');
        btn.setAttribute('title', 'Switch to ' + nextTheme + ' mode');
        btn.setAttribute('data-theme', theme);
      });
    }

    function applyTheme(theme, save) {
      if (theme === 'light') {
        document.documentElement.setAttribute('data-wk-theme', 'light');
      } else {
        document.documentElement.removeAttribute('data-wk-theme');
      }

      try {
        localStorage.setItem('wicket_admin_hub_theme', theme);
      } catch (e) {}

      updateToggleUI(theme);

      if (save && config.ajaxUrl && config.themeNonce) {
        const formData = new FormData();
        formData.append('action', 'wicket_admin_hub_set_theme');
        formData.append('theme', theme);
        formData.append('nonce', config.themeNonce);

        fetch(config.ajaxUrl, {
          method: 'POST',
          body: formData,
          credentials: 'same-origin',
        }).catch(function() {});
      }
    }

    // Initialize toggle UI state
    updateToggleUI(getCurrentTheme());

    // Click handler for toggle buttons
    document.addEventListener('click', function(e) {
      const target = e.target;
      if (!(target instanceof Element)) return;

      const btn = target.closest('.wicket-theme-toggle-btn, [data-act="theme"]');
      if (btn) {
        e.preventDefault();
        e.stopPropagation();
        const current = getCurrentTheme();
        const next = current === 'light' ? 'dark' : 'light';
        applyTheme(next, true);
      }
    });

    // Listen for system theme changes when user is in 'system' mode
    if (config.themePref === 'system' || (!config.themePref && config.siteDefaultTheme === 'system')) {
      const mediaQuery = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)');
      if (mediaQuery) {
        const handleMediaChange = function(e) {
          // Only auto-switch if user hasn't overridden explicitly in local storage
          const local = localStorage.getItem('wicket_admin_hub_theme');
          if (!local) {
            applyTheme(e.matches ? 'light' : 'dark', false);
          }
        };
        if (mediaQuery.addEventListener) {
          mediaQuery.addEventListener('change', handleMediaChange);
        } else if (mediaQuery.addListener) {
          mediaQuery.addListener(handleMediaChange);
        }
      }
    }
  };
})();

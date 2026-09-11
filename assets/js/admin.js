/**
 * Wicket Admin Hub - Admin Actions
 * Enhances the wp-admin user experience by grouping notices and cleaning up clutter.
 */

(function() {
  'use strict';

  document.addEventListener('DOMContentLoaded', function() {
    initThemeSwitcher();
    initNoticeGrouper();
  });

  /**
   * Theme switcher: handles light / dark mode toggling, syncing with
   * documentElement, localStorage, and saving preference via AJAX.
   */
  function initThemeSwitcher() {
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
  }

  /**
   * Group all system notices into a clean, slide-out notification drawer
   * to keep the main interface clutter-free.
   */
  function initNoticeGrouper() {
    const notices = document.querySelectorAll(
      '.notice:not(.inline):not(.wicket-keep-notice), ' +
      '.update-nag:not(.inline):not(.wicket-keep-notice), ' +
      '.updated:not(.inline):not(.wicket-keep-notice), ' +
      '.error-message:not(.inline):not(.wicket-keep-notice)'
    );

    if (notices.length === 0) {
      return;
    }

    // Create notices drawer and backdrop
    const backdrop = document.createElement('div');
    backdrop.id = 'wicket-notices-backdrop';
    backdrop.className = 'wicket-notices-backdrop';

    const drawer = document.createElement('div');
    drawer.id = 'wicket-notices-drawer';
    drawer.className = 'wicket-notices-drawer';
    drawer.setAttribute('role', 'dialog');
    drawer.setAttribute('aria-modal', 'true');
    drawer.setAttribute('aria-label', 'System notifications');
    drawer.innerHTML =
      '<div class="wicket-drawer-header">' +
      '<h3>System Notifications</h3>' +
      '<button type="button" class="wicket-drawer-close" aria-label="Close notifications">&times;</button>' +
      '</div>' +
      '<div class="wicket-drawer-body"></div>';

    // Create trigger button in top admin bar
    const menuItem = document.createElement('li');
    menuItem.id = 'wp-admin-bar-wicket-notices';
    menuItem.className = 'menupop';
    menuItem.innerHTML =
      '<a class="ab-item" href="#" aria-haspopup="true" aria-label="System notifications">' +
      '<span class="ab-icon dashicons dashicons-bell"></span>' +
      '<span class="wicket-notices-badge">' + notices.length + '</span>' +
      '</a>';

    // Append trigger to admin bar top-secondary
    const topSecondary = document.getElementById('wp-admin-bar-top-secondary');
    if (topSecondary) {
      topSecondary.prepend(menuItem);
    }
    document.body.append(backdrop);
    document.body.append(drawer);

    const drawerBody = drawer.querySelector('.wicket-drawer-body');

    // Move notices into the drawer body
    notices.forEach(function(notice) {
      notice.style.margin = '10px 0';
      notice.style.display = 'block';
      drawerBody.append(notice);
    });

    function openDrawer() {
      drawer.classList.add('is-open');
      backdrop.classList.add('is-open');
    }

    function closeDrawer() {
      drawer.classList.remove('is-open');
      backdrop.classList.remove('is-open');
    }

    // Toggle drawer events
    menuItem.addEventListener('click', function(e) {
      e.preventDefault();
      if (drawer.classList.contains('is-open')) {
        closeDrawer();
      } else {
        openDrawer();
      }
    });

    drawer.querySelector('.wicket-drawer-close').addEventListener('click', function() {
      closeDrawer();
    });

    backdrop.addEventListener('click', function() {
      closeDrawer();
    });

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
        closeDrawer();
      }
    });
  }
})();

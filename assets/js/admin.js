/**
 * Wicket Admin Hub - Main Admin Script Orchestrator
 * Bootstraps modular UI components and actions.
 */
(function() {
  'use strict';

  document.addEventListener('DOMContentLoaded', function() {
    if (window.WicketAdminHub) {
      if (typeof window.WicketAdminHub.initThemeSwitcher === 'function') {
        window.WicketAdminHub.initThemeSwitcher();
      }
      if (typeof window.WicketAdminHub.initNoticeDrawer === 'function') {
        window.WicketAdminHub.initNoticeDrawer();
      }
      if (typeof window.WicketAdminHub.initDashboard === 'function') {
        window.WicketAdminHub.initDashboard();
      }
    }

    if (/Macintosh|Mac OS X|Mac_PowerPC/i.test(navigator.userAgent)) {
      var kbd = document.querySelector('.wicket-adminbar-search-kbd');
      if (kbd) {
        kbd.textContent = '⌘K';
      }
    }
  });
})();

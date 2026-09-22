/**
 * Wicket Admin Hub - Main Admin Script Orchestrator
 * Bootstraps modular UI components and actions.
 */
(function() {
  'use strict';

  // Fix cmdk scroll bug: typing triggers scrollIntoView before nodes re-sort,
  // leaving stale scrollTop that clips the top results under the header.
  function resetTopIfFirstSelected(list) {
    if (!list) return;
    var sel = list.querySelector('[cmdk-item][aria-selected="true"]');
    if (!sel || (sel.parentElement && sel.parentElement.firstElementChild === sel)) {
      if (list.scrollTop !== 0) {
        list.scrollTop = 0;
      }
    }
  }

  function attachCmdkObserver(list) {
    if (!list || list._wkScrollObserved) return;
    list._wkScrollObserved = true;
    var observer = new MutationObserver(function() {
      resetTopIfFirstSelected(list);
    });
    observer.observe(list, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['aria-selected']
    });
  }

  document.addEventListener('input', function(e) {
    if (e.target && e.target.matches('.commands-command-menu [cmdk-input], [cmdk-input]')) {
      var root = e.target.closest('[cmdk-root]');
      var list = (root && root.querySelector('[cmdk-list]')) || document.querySelector('.commands-command-menu [cmdk-list]');
      if (list) {
        attachCmdkObserver(list);
        resetTopIfFirstSelected(list);
        setTimeout(function() { resetTopIfFirstSelected(list); }, 0);
        setTimeout(function() { resetTopIfFirstSelected(list); }, 50);
        setTimeout(function() { resetTopIfFirstSelected(list); }, 150);
      }
    }
  }, true);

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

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
      // Drawer first: notices.css hides page notices until it collects them,
      // and one failing module must not leave them hidden forever.
      [window.WicketAdminHub.initNoticeDrawer, window.WicketAdminHub.initThemeSwitcher, window.WicketAdminHub.initDashboard]
        .forEach(function(init) {
          if (typeof init === 'function') {
            try {
              init();
            } catch (err) {
              if (window.console && console.error) {
                console.error('Wicket Admin Hub module failed:', err);
              }
            }
          }
        });
    }

    if (/Macintosh|Mac OS X|Mac_PowerPC/i.test(navigator.userAgent)) {
      var kbd = document.querySelector('.wicket-adminbar-search-kbd');
      if (kbd) {
        kbd.textContent = '⌘K';
      }
    }

    dockTecNotificationsBell();
  });

  // The Events Calendar injects its notifications bell (.ian-client) into the
  // page title row, where it lands under the Hub's top-right Screen Options.
  // Dock it into #screen-meta-links instead (third-party.css styles it there).
  // TEC builds the bell on DOMContentLoaded and handles clicks by delegation
  // on the data attribute, so moving the node keeps it working; the load
  // pass catches the case where TEC's handler runs after ours.
  function dockTecNotificationsBell() {
    var links = document.getElementById('screen-meta-links');
    var bell = document.querySelector('.ian-client[data-tec-ian-trigger="iconIan"]');
    if (links && bell && bell.parentElement !== links) {
      links.insertBefore(bell, links.firstChild);
    }
  }

  window.addEventListener('load', dockTecNotificationsBell);
})();

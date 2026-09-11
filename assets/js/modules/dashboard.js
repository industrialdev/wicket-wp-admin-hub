/**
 * Wicket Admin Hub - Dashboard Module
 * Handles dashboard widget interactions such as Quick Launchpad toggle.
 */
(function() {
  'use strict';

  window.WicketAdminHub = window.WicketAdminHub || {};

  function initDashboard() {
    var toggleBtn = document.querySelector('.wicket-mdp-launchpad__toggle');
    var grid = document.querySelector('.wicket-mdp-launchpad__grid');
    if (!toggleBtn || !grid) {
      return;
    }

    toggleBtn.addEventListener('click', function() {
      var isExpanded = toggleBtn.getAttribute('aria-expanded') !== 'false';
      var nextExpanded = !isExpanded;

      toggleBtn.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
      grid.style.display = nextExpanded ? '' : 'none';

      var iconSpan = toggleBtn.querySelector('.wicket-mdp-launchpad__toggle-icon');
      if (iconSpan) {
        iconSpan.style.transform = nextExpanded ? 'none' : 'rotate(-90deg)';
        iconSpan.style.transition = 'transform 0.15s ease';
      }
    });
  }

  window.WicketAdminHub.initDashboard = initDashboard;
})();

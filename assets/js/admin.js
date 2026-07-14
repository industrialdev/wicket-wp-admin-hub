/**
 * Wicket Rejeffined Admin - Admin Actions
 * Enhances the wp-admin user experience by grouping notices and cleaning up clutter.
 */

(function() {
  'use strict';

  document.addEventListener('DOMContentLoaded', function() {
    initNoticeGrouper();
  });

  /**
   * Group all system notices into a clean, slide-out notification drawer
   * to keep the main interface clutter-free.
   */
  function initNoticeGrouper() {
    const notices = document.querySelectorAll('.notice:not(.inline):not(.wicket-keep-notice), .update-nag:not(.inline):not(.wicket-keep-notice), .updated:not(.inline):not(.wicket-keep-notice), .error-message:not(.inline):not(.wicket-keep-notice)');

    if (notices.length === 0) {
      return;
    }

    // Create notices drawer container
    const drawer = document.createElement('div');
    drawer.id = 'wicket-notices-drawer';
    drawer.className = 'wicket-notices-drawer';
    drawer.innerHTML =
      '<div class="wicket-drawer-header">' +
      '<h3>System Notifications</h3>' +
      '<button type="button" class="wicket-drawer-close">&times;</button>' +
      '</div>' +
      '<div class="wicket-drawer-body"></div>';

    // Create trigger button in top admin bar
    const menuItem = document.createElement('li');
    menuItem.id = 'wp-admin-bar-wicket-notices';
    menuItem.className = 'menupop';
    menuItem.innerHTML =
      '<a class="ab-item" href="#" aria-haspopup="true">' +
      '<span class="ab-icon dashicons dashicons-bell"></span>' +
      '<span class="ab-label">Notifications (' + notices.length + ')</span>' +
      '</a>';

    // Append trigger to admin bar
    const topSecondary = document.getElementById('wp-admin-bar-top-secondary');
    if (topSecondary) {
      topSecondary.prepend(menuItem);
    }
    document.body.append(drawer);

    const drawerBody = drawer.querySelector('.wicket-drawer-body');

    // Move notices into the drawer body
    notices.forEach((notice) => {
      // Style adjustment for notices inside drawer
      Object.assign(notice.style, {
        margin: '10px 0',
        display: 'block'
      });
      drawerBody.append(notice);
    });

    // Toggle drawer events
    menuItem.addEventListener('click', (e) => {
      e.preventDefault();
      drawer.classList.toggle('is-open');
    });

    drawer.querySelector('.wicket-drawer-close').addEventListener('click', () => {
      drawer.classList.remove('is-open');
    });

    // Close on click outside
    document.addEventListener('click', (e) => {
      if (e.target instanceof Element && !e.target.closest('#wicket-notices-drawer, #wp-admin-bar-wicket-notices')) {
        drawer.classList.remove('is-open');
      }
    });
  }
})();

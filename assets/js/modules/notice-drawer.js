/**
 * Wicket Admin Hub - Notice Drawer Module
 * Groups system notices into a slide-out drawer in the admin bar.
 */
(function() {
  'use strict';

  window.WicketAdminHub = window.WicketAdminHub || {};

  window.WicketAdminHub.initNoticeDrawer = function() {
    const notices = document.querySelectorAll(
      '.notice:not(.inline):not(.wicket-keep-notice), ' +
      '.update-nag:not(.inline):not(.wicket-keep-notice), ' +
      '.updated:not(.inline):not(.wicket-keep-notice), ' +
      '.error-message:not(.inline):not(.wicket-keep-notice)'
    );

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

    // Hook existing trigger in admin bar or create fallback
    let menuItem = document.getElementById('wp-admin-bar-wicket-notices');
    if (!menuItem) {
      menuItem = document.createElement('li');
      menuItem.id = 'wp-admin-bar-wicket-notices';
      menuItem.className = 'menupop';
      menuItem.innerHTML =
        '<a class="ab-item" href="#" aria-haspopup="true" aria-label="System notifications">' +
        '<span class="ab-icon dashicons dashicons-bell"></span>' +
        '<span class="wicket-notices-badge"></span>' +
        '</a>';

      const topSecondary = document.getElementById('wp-admin-bar-top-secondary');
      if (topSecondary) {
        topSecondary.prepend(menuItem);
      }
    }

    const badge = menuItem.querySelector('.wicket-notices-badge');
    if (badge) {
      if (notices.length > 0) {
        badge.textContent = notices.length;
        badge.style.display = 'inline-flex';
      } else {
        badge.style.display = 'none';
      }
    }

    document.body.append(backdrop);
    document.body.append(drawer);

    const drawerBody = drawer.querySelector('.wicket-drawer-body');

    if (notices.length > 0) {
      // Move notices into the drawer body
      notices.forEach(function(notice) {
        notice.style.margin = '10px 0';
        notice.style.display = 'block';
        drawerBody.append(notice);
      });
    } else {
      const emptyMsg = document.createElement('div');
      emptyMsg.className = 'wicket-notices-empty';
      emptyMsg.style.cssText = 'padding: 20px; color: var(--text-secondary); font-size: 13px;';
      emptyMsg.textContent = 'No new notifications';
      drawerBody.append(emptyMsg);
    }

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
  };
})();

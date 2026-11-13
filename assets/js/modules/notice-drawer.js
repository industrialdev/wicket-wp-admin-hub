/**
 * Wicket Admin Hub - Notice Drawer Module
 * Groups system notices into a slide-out drawer in the admin bar.
 */
(function() {
  'use strict';

  window.WicketAdminHub = window.WicketAdminHub || {};

  window.WicketAdminHub.initNoticeDrawer = function() {
    // Keep this list in sync with the four selector lists in notices.css
    // (first-paint hide, display override, card styling, button cap).
    const NOTICE_SELECTOR =
      '.notice:not(.inline):not(.wicket-keep-notice), ' +
      '.update-nag:not(.wicket-keep-notice), ' +
      '.updated:not(.inline):not(.wicket-keep-notice), ' +
      'div.error:not(.inline):not(.wicket-keep-notice), ' +
      '.error-message:not(.inline):not(.wicket-keep-notice), ' +
      'section.wpml-banner:not(.wicket-keep-notice), ' +
      '.woocommerce-store-alerts:not(.wicket-keep-notice)';

    const notices = document.querySelectorAll(NOTICE_SELECTOR);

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

    document.body.append(backdrop);
    document.body.append(drawer);

    const drawerBody = drawer.querySelector('.wicket-drawer-body');

    // Post-init (AJAX) notices move in via the observer below; count the
    // drawer body so the badge stays truthful after every move.
    function updateBadge() {
      if (!badge) return;
      const count = Array.from(drawerBody.children).filter(
        function(node) { return !node.classList.contains('wicket-notices-empty'); }
      ).length;
      badge.textContent = count;
      badge.style.display = count > 0 ? 'inline-flex' : 'none';
    }

    function moveNoticeIntoDrawer(notice) {
      // Core's common.js ready handler re-inserts any div.notice after the
      // first .wrap h1/h2, which pulls notices back out of this drawer; core
      // skips .below-h2, a class with no CSS anywhere (WWID-2986).
      notice.classList.add('below-h2');
      notice.style.margin = '10px 0';
      notice.style.display = 'block';
      drawerBody.append(notice);
      updateBadge();
    }

    function cloneNoticeIntoDrawer(notice) {
      const clone = notice.cloneNode(true);
      clone.style.margin = '10px 0';
      clone.style.display = 'block';
      clone.__wicketSource = notice;
      drawerBody.append(clone);
      updateBadge();
    }

    // Woo store alerts are React-managed (wc-admin owns #woocommerce-layout__primary);
    // moving the live node lets React wipe it on its next render, and at init the
    // SSR card is emptied while wc-admin re-fetches alerts. Hide the originals via
    // notices.css and clone once a filled copy appears; button clicks are
    // forwarded to the real node so Dismiss keeps working (WWID-2986).
    const clonedStoreAlerts = new Set();

    function tryCloneStoreAlert(node) {
      const title = node.querySelector('.woocommerce-store-alerts__title');
      const key = (title ? title.textContent : node.textContent).trim();
      if (!key || clonedStoreAlerts.has(key)) return;
      clonedStoreAlerts.add(key);
      node.style.display = 'none';
      cloneNoticeIntoDrawer(node);
    }

    if (notices.length > 0) {
      notices.forEach(function(notice) {
        // Store alerts arrive empty and get re-created with content by wc-admin;
        // the observer and the delayed sweep below collect them once filled.
        if (notice.classList.contains('woocommerce-store-alerts')) return;
        moveNoticeIntoDrawer(notice);
      });
    } else {
      const emptyMsg = document.createElement('div');
      emptyMsg.className = 'wicket-notices-empty';
      emptyMsg.style.cssText = 'padding: 20px; color: var(--text-secondary); font-size: 13px;';
      emptyMsg.textContent = 'No new notifications';
      drawerBody.append(emptyMsg);
    }
    updateBadge();

    // notices.css hides page notices from first paint; notices injected later
    // (AJAX) must move into the drawer too, or they stay hidden (WWID-2986).
    const noticeObserver = new MutationObserver(function(mutationList) {
      mutationList.forEach(function(mutation) {
        [].forEach.call(mutation.addedNodes, function(node) {
          if (
            node.nodeType === Node.ELEMENT_NODE &&
            node.matches(NOTICE_SELECTOR) &&
            !node.closest('.wicket-notices-drawer')
          ) {
            if (node.classList.contains('woocommerce-store-alerts')) {
              tryCloneStoreAlert(node);
            } else {
              moveNoticeIntoDrawer(node);
            }
          }
        });
      });
    });
    noticeObserver.observe(document.body, { childList: true, subtree: true });

    // Forward clicks on cloned store-alert actions (Dismiss, X close) to the
    // real React-controlled node so the action still fires. Anchors with real
    // hrefs navigate natively from the clone and are left alone.
    drawerBody.addEventListener('click', function(e) {
      const clone = e.target.closest('.woocommerce-store-alerts');
      if (!clone || !clone.__wicketSource) return;
      const act = e.target.closest('button, a');
      if (!act) return;
      const href = act.getAttribute('href');
      if (act.tagName === 'A' && href && href !== '#' && !/#$/.test(href)) return;
      const actions = clone.querySelectorAll(act.tagName.toLowerCase());
      const idx = Array.prototype.indexOf.call(actions, act);
      const source = clone.__wicketSource;
      const sourceActions = source.isConnected ? source.querySelectorAll(act.tagName.toLowerCase()) : [];
      if (idx > -1 && sourceActions[idx]) {
        // The clone's dead href would jump the page on its own click.
        if (act.tagName === 'A') e.preventDefault();
        sourceActions[idx].click();
        act.style.pointerEvents = 'none';
      }
    });

    // In-place refills (wc-admin re-filling the SSR card instead of replacing
    // it) fire no addedNode; sweep once after wc-admin settles.
    setTimeout(function() {
      document.querySelectorAll('.woocommerce-store-alerts').forEach(tryCloneStoreAlert);
    }, 2000);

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

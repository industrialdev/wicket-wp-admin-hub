/**
 * Wicket Rejeffined Admin - Advanced landing page filter.
 *
 * Vanilla, no dependencies. Filters cards by the search box against each
 * card's data-search (label + description + owner). Hides emptied sections
 * and shows the empty-state when nothing matches.
 */
(function () {
  'use strict';

  function init() {
    var search = document.getElementById('wicket-advanced-index-search');
    var sectionsWrap = document.getElementById('wicket-advanced-index-sections');
    var emptyNote = document.getElementById('wicket-advanced-index-empty');
    if (!search || !sectionsWrap) {
      return;
    }

    var sections = sectionsWrap.querySelectorAll('.wicket-advanced-index__section');

    function filter() {
      var q = (search.value || '').trim().toLowerCase();
      var totalVisible = 0;

      sections.forEach(function (section) {
        var cards = section.querySelectorAll('.wicket-advanced-index__card');
        var visible = 0;

        cards.forEach(function (card) {
          var haystack = card.getAttribute('data-search') || '';
          var show = q === '' || haystack.indexOf(q) !== -1;
          card.toggleAttribute('hidden', !show);
          if (show) {
            visible++;
          }
        });

        section.toggleAttribute('hidden', visible === 0);
        totalVisible += visible;
      });

      if (emptyNote) {
        emptyNote.toggleAttribute('hidden', totalVisible !== 0);
      }
    }

    search.addEventListener('input', filter);

    search.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        search.value = '';
        filter();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

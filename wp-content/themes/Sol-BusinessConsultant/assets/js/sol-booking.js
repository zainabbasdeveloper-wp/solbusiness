/* Online booking (inc/booking.php): the time picker in the consultation form.
   Free times load fresh from the site each time (never from a cached page). If they can't load, or there are none,
   the form keeps its "preferred date and time" fields instead. */
(function () {
  'use strict';
  if (!window.fetch || !window.SOLBOOK) { return; }

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text) { e.textContent = text; }
    return e;
  }

  function setup(box) {
    var form = box.closest('form');
    var pref = form && form.querySelector('[data-sol-pref]');
    var daysEl = box.querySelector('.sol-book__days');
    var timesEl = box.querySelector('.sol-book__times');
    var picked = box.querySelector('.sol-book__picked');
    var input = box.querySelector('input[name="slot"]');
    var btn = form && form.querySelector('button[type="submit"]');
    var btnLabel = btn ? btn.innerHTML : '';
    var data = null;
    var day = 0;
    var other = false;

    function useFallback() {
      box.hidden = true;
      input.value = '';
      if (pref) { pref.hidden = false; }
      if (btn) { btn.innerHTML = btnLabel; }
    }

    function choose(slot, d) {
      input.value = String(slot.t);
      picked.textContent = d.label + ' at ' + slot.label + ' (' + data.tz + ')';
      Array.prototype.forEach.call(timesEl.children, function (b) {
        var on = b.getAttribute('data-t') === String(slot.t);
        b.classList.toggle('is-on', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      if (btn) { btn.textContent = 'Book this time'; }
    }

    function showDay(i) {
      day = i;
      var d = data.days[i];
      Array.prototype.forEach.call(daysEl.children, function (b, j) {
        b.classList.toggle('is-on', j === i);
        b.setAttribute('aria-selected', j === i ? 'true' : 'false');
      });
      timesEl.innerHTML = '';
      d.slots.forEach(function (s) {
        var b = el('button', 'sol-book__time', s.label);
        b.type = 'button';
        b.setAttribute('role', 'radio');
        b.setAttribute('aria-checked', 'false');
        b.setAttribute('data-t', String(s.t));
        b.addEventListener('click', function () { choose(s, d); });
        timesEl.appendChild(b);
      });
      if (input.value) {
        var keep = d.slots.filter(function (s) { return String(s.t) === input.value; })[0];
        if (keep) { choose(keep, d); }
      }
    }

    function render() {
      daysEl.innerHTML = '';
      data.days.forEach(function (d, i) {
        var b = el('button', 'sol-book__day');
        b.type = 'button';
        b.setAttribute('role', 'tab');
        b.appendChild(el('span', 'sol-book__dow', d.day));
        b.appendChild(el('span', 'sol-book__num', d.num));
        b.setAttribute('aria-label', d.label);
        b.addEventListener('click', function () { showDay(i); });
        daysEl.appendChild(b);
      });
      box.querySelector('.sol-book__tz').textContent = '(' + data.tz + ')';
      showDay(Math.min(day, data.days.length - 1));
    }

    function load(clear) {
      if (clear) { input.value = ''; picked.textContent = ''; if (btn) { btn.innerHTML = btnLabel; } }
      return fetch(SOLBOOK.api, { cache: 'no-store', credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (res) {
          if (!res || !res.on || !res.days || !res.days.length) { useFallback(); return; }
          data = res;
          if (!other) {
            box.hidden = false;
            if (pref) { pref.hidden = true; }
          }
          render();
        })
        .catch(function (err) {
          if (window.console && console.warn) { console.warn('Booking times could not be shown:', err); }
          useFallback();
        });
    }

    // A time must be picked, unless the visitor chose "None of these times suit me".
    form.addEventListener('submit', function (e) {
      if (box.hidden || other || input.value) { return; }
      e.preventDefault();
      e.stopImmediatePropagation();
      picked.textContent = 'Please pick a time, or choose “None of these times suit me”.';
      picked.classList.add('is-error');
      daysEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }, true);
    timesEl.addEventListener('click', function () { picked.classList.remove('is-error'); });

    box.querySelector('[data-sol-book-other]').addEventListener('click', function () {
      other = true;
      useFallback();
      var date = pref && pref.querySelector('input[type="date"]');
      if (date) { date.focus(); }
    });

    form.addEventListener('sol:sent', function () { other = false; load(true); });
    form.addEventListener('sol:slot-taken', function () { load(true); });
    load(false);
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-sol-book]'), setup);
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();

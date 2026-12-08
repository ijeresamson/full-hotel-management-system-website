// Aurum Grand template scripts: navigation, booking form, validation, gallery filter, admin helpers.
(function () {
  'use strict';

  // Mobile menu
  var toggle = document.querySelector('.menu-toggle');
  var nav = document.querySelector('.nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', nav.classList.contains('open'));
    });
  }

  // Date limits: check-in cannot be past, check-out after check-in
  var checkIn = document.querySelector('input[name="check_in"]');
  var checkOut = document.querySelector('input[name="check_out"]');
  var today = new Date().toISOString().split('T')[0];
  if (checkIn) {
    checkIn.min = today;
    checkIn.addEventListener('change', function () {
      if (checkOut) {
        var next = new Date(checkIn.value || today);
        next.setDate(next.getDate() + 1);
        checkOut.min = next.toISOString().split('T')[0];
        if (checkOut.value && checkOut.value < checkOut.min) checkOut.value = '';
      }
      updateSummary();
    });
  }
  if (checkOut) checkOut.addEventListener('change', updateSummary);

  // Live booking summary (nights and total)
  var summary = document.getElementById('summary');
  function updateSummary() {
    if (!summary) return;
    var rate = parseFloat(summary.getAttribute('data-rate') || '0');
    var sym = summary.getAttribute('data-symbol') || '';
    var roomSelect = document.querySelector('select[name="room_type"]');
    if (roomSelect && roomSelect.selectedOptions[0]) {
      rate = parseFloat(roomSelect.selectedOptions[0].getAttribute('data-rate') || '0');
      document.getElementById('sum-room').textContent = roomSelect.selectedOptions[0].textContent.split(' — ')[0];
      document.getElementById('sum-rate').textContent = sym + rate.toLocaleString();
    }
    if (checkIn && checkOut && checkIn.value && checkOut.value) {
      var nights = Math.round((new Date(checkOut.value) - new Date(checkIn.value)) / 86400000);
      if (nights > 0) {
        document.getElementById('sum-nights').textContent = nights;
        document.getElementById('sum-total').textContent = sym + (nights * rate).toLocaleString();
      }
    }
  }
  var roomSel = document.querySelector('select[name="room_type"]');
  if (roomSel) roomSel.addEventListener('change', updateSummary);
  updateSummary();

  // Form validation with inline messages
  document.querySelectorAll('form[data-validate]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      var ok = true;
      form.querySelectorAll('[required]').forEach(function (field) {
        var valid = field.value.trim() !== '' && (field.type !== 'email' || /^\S+@\S+\.\S+$/.test(field.value));
        field.classList.toggle('invalid', !valid);
        if (!valid) ok = false;
      });
      if (!ok) { ev.preventDefault(); var bad = form.querySelector('.invalid'); if (bad) bad.focus(); }
    });
  });

  // Payment option: show note for online payment
  document.querySelectorAll('input[name="payment_method"]').forEach(function (r) {
    r.addEventListener('change', function () {
      var btn = document.getElementById('submit-btn');
      if (btn) btn.textContent = r.value === 'online' ? 'Continue to Secure Payment' : 'Confirm Reservation';
    });
  });

  // Gallery filter
  var filters = document.querySelectorAll('.filters button');
  filters.forEach(function (btn) {
    btn.addEventListener('click', function () {
      filters.forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      var cat = btn.getAttribute('data-filter');
      document.querySelectorAll('.gallery figure').forEach(function (f) {
        f.classList.toggle('hidden', cat !== 'all' && f.getAttribute('data-cat') !== cat);
      });
    });
  });

  // Admin: sidebar active link and simple status confirmation
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      if (!window.confirm(el.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });
})();


// Make every table scroll sideways on small screens.
document.querySelectorAll('table').forEach(function (t) {
  if (t.parentElement && t.parentElement.classList.contains('table-wrap')) return;
  var wrap = document.createElement('div');
  wrap.className = 'table-wrap';
  t.parentNode.insertBefore(wrap, t);
  wrap.appendChild(t);
});

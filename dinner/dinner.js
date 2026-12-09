// Your Lodge Name: Dinner Board.
// Loads board state from api.php, renders upcoming dinners, and handles
// claim / release / add-item posts. All brother-supplied text is rendered
// with textContent, never as HTML.
(function () {
  'use strict';

  var statusEl = document.getElementById('board-status');
  var nextEl = document.getElementById('next-dinner');
  var boardEl = document.getElementById('board');
  var NAME_KEY = 'lodge-dinner-name';

  function setStatus(msg) {
    statusEl.textContent = msg || '';
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function todayStr() {
    var d = new Date();
    var m = String(d.getMonth() + 1);
    var day = String(d.getDate());
    if (m.length < 2) m = '0' + m;
    if (day.length < 2) day = '0' + day;
    return d.getFullYear() + '-' + m + '-' + day;
  }

  function fmtDate(ymd) {
    var parts = String(ymd).split('-');
    var d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    return d.toLocaleDateString('en-US', {
      weekday: 'long', month: 'long', day: 'numeric', year: 'numeric'
    });
  }

  function savedName() {
    try { return localStorage.getItem(NAME_KEY) || ''; } catch (e) { return ''; }
  }
  function saveName(name) {
    try { localStorage.setItem(NAME_KEY, name); } catch (e) { /* private mode */ }
  }

  function post(action, payload) {
    return fetch('api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok || (data && data.error)) {
          throw new Error((data && data.error) || 'Something went wrong. Please try again.');
        }
        return data;
      });
    });
  }

  function honeypotField() {
    var wrap = el('span', 'hp');
    wrap.setAttribute('aria-hidden', 'true');
    var input = document.createElement('input');
    input.type = 'text';
    input.name = 'website';
    input.tabIndex = -1;
    input.autocomplete = 'off';
    wrap.appendChild(input);
    return wrap;
  }

  function refresh() {
    return fetch('api.php?action=state')
      .then(function (res) {
        if (!res.ok) throw new Error('load');
        return res.json();
      })
      .then(function (state) {
        setStatus('');
        render(state);
      })
      .catch(function () {
        nextEl.hidden = true;
        boardEl.innerHTML = '';
        var card = el('div', 'card');
        card.appendChild(el('h2', null, 'The board could not be loaded'));
        card.appendChild(el('p', null, 'Check your connection, then try again.'));
        var btn = el('button', 'btn', 'Try again');
        btn.type = 'button';
        btn.addEventListener('click', refresh);
        card.appendChild(btn);
        boardEl.appendChild(card);
      });
  }

  function render(state) {
    var today = todayStr();
    var dinners = (state.dinners || []).filter(function (d) { return d.date >= today; });
    boardEl.innerHTML = '';
    if (!dinners.length) {
      nextEl.hidden = true;
      var card = el('div', 'card');
      card.appendChild(el('h2', null, 'No dinners on the board'));
      card.appendChild(el('p', null, 'No upcoming dinners are listed right now. New dinner nights are added as stated meetings are scheduled.'));
      boardEl.appendChild(card);
      return;
    }
    renderNext(dinners[0]);
    dinners.forEach(function (dinner, idx) {
      boardEl.appendChild(dinnerCard(dinner, idx === 0));
    });
  }

  function renderNext(dinner) {
    nextEl.innerHTML = '';
    nextEl.hidden = false;
    nextEl.appendChild(el('h2', null, 'Next dinner'));
    nextEl.appendChild(el('p', 'next-date', fmtDate(dinner.date)));
    if (dinner.note) nextEl.appendChild(el('p', 'next-note', dinner.note));
    var needed = dinner.slots.filter(function (s) { return !s.claimed_by; });
    if (!needed.length) {
      nextEl.appendChild(el('p', null, 'Everything for this dinner is covered. Thank you, brothers.'));
      return;
    }
    nextEl.appendChild(el('h3', null, 'Still needed'));
    var list = el('ul', 'needed-list');
    needed.forEach(function (s) { list.appendChild(el('li', null, s.label)); });
    nextEl.appendChild(list);
    nextEl.appendChild(el('p', 'small', 'Claim an item in the list below by entering your name next to it.'));
  }

  function dinnerCard(dinner, isNext) {
    var card = el('section', 'card dinner-card');
    var head = el('h2', null, fmtDate(dinner.date));
    if (isNext) {
      head.appendChild(document.createTextNode(' '));
      head.appendChild(el('span', 'verdict', 'Next dinner'));
    }
    card.appendChild(head);
    if (dinner.note) card.appendChild(el('p', 'dinner-note', dinner.note));

    var list = el('div', 'slot-list');
    dinner.slots.forEach(function (slot) { list.appendChild(slotRow(slot)); });
    card.appendChild(list);
    card.appendChild(addSlotForm(dinner));
    return card;
  }

  function slotRow(slot) {
    var row = el('div', 'slot' + (slot.claimed_by ? ' claimed' : ''));
    row.appendChild(el('span', 'slot-label', slot.label));
    if (slot.claimed_by) {
      row.appendChild(el('span', 'slot-who', 'Claimed by ' + slot.claimed_by));
      var rel = el('button', 'btn outline-dark btn-small', 'Release');
      rel.type = 'button';
      rel.addEventListener('click', function () {
        if (!window.confirm('Release "' + slot.label + '"? It will show as still needed.')) return;
        rel.disabled = true;
        post('release', { slot_id: slot.id, website: '' })
          .then(refresh)
          .catch(function (err) { setStatus(err.message); rel.disabled = false; refresh(); });
      });
      row.appendChild(rel);
      return row;
    }
    row.appendChild(el('span', 'slot-needed', 'Still needed'));
    var form = el('form', 'claim-form');
    form.appendChild(honeypotField());
    var input = document.createElement('input');
    input.type = 'text';
    input.name = 'name';
    input.placeholder = 'Your name';
    input.setAttribute('aria-label', 'Your name, to claim ' + slot.label);
    input.maxLength = 80;
    input.value = savedName();
    form.appendChild(input);
    var btn = el('button', 'btn btn-small', 'Claim');
    btn.type = 'submit';
    form.appendChild(btn);
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var name = input.value.trim();
      if (!name) {
        setStatus('Please enter your name to claim an item.');
        input.focus();
        return;
      }
      btn.disabled = true;
      var hp = form.querySelector('input[name="website"]');
      post('claim', { slot_id: slot.id, name: name, website: hp ? hp.value : '' })
        .then(function () { saveName(name); refresh(); })
        .catch(function (err) { setStatus(err.message); btn.disabled = false; refresh(); });
    });
    row.appendChild(form);
    return row;
  }

  function addSlotForm(dinner) {
    var form = el('form', 'add-form');
    form.appendChild(honeypotField());
    var input = document.createElement('input');
    input.type = 'text';
    input.name = 'label';
    input.placeholder = 'Add an item, e.g. Green beans';
    input.setAttribute('aria-label', 'Name of an item to add to this dinner');
    input.maxLength = 80;
    form.appendChild(input);
    var btn = el('button', 'btn outline-dark btn-small', 'Add item');
    btn.type = 'submit';
    form.appendChild(btn);
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var label = input.value.trim();
      if (!label) {
        setStatus('Please type the item to add.');
        input.focus();
        return;
      }
      btn.disabled = true;
      var hp = form.querySelector('input[name="website"]');
      post('add_slot', { dinner_id: dinner.id, label: label, website: hp ? hp.value : '' })
        .then(refresh)
        .catch(function (err) { setStatus(err.message); btn.disabled = false; });
    });
    return form;
  }

  refresh();
})();

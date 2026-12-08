/*
 * HappyAlmere typing practice (/typen, /typing).
 * Runs fully in the browser: nothing is sent to the server and nothing is stored.
 *
 * How the numbers are calculated:
 *   words per minute (net) = (characters currently typed correctly / 5) / minutes elapsed
 *   accuracy               = key presses that were right first time / all key presses (corrections do not undo a mistake)
 */
(function () {
  'use strict';

  var app = document.getElementById('typing-app');
  var dataEl = document.getElementById('typing-data');
  if (!app || !dataEl) return;

  var data = JSON.parse(dataEl.textContent);
  var ui = data.ui;
  var form = document.getElementById('typing-settings');
  var textEl = document.getElementById('typing-text');
  var input = document.getElementById('typing-input');
  var timeEl = document.getElementById('typing-time');
  var wpmEl = document.getElementById('typing-wpm');
  var accEl = document.getElementById('typing-accuracy');
  var errEl = document.getElementById('typing-errors');
  var barEl = document.getElementById('typing-progress-bar');
  var resultEl = document.getElementById('typing-result');
  var announceEl = document.getElementById('typing-announce');
  var badges = document.querySelectorAll('#typing-badges [data-wpm]');

  // Kids corner: mark every badge whose words-per-minute goal was reached in this round.
  function markBadges(wpm) {
    for (var i = 0; i < badges.length; i++) {
      var earned = wpm !== null && wpm >= parseInt(badges[i].getAttribute('data-wpm'), 10);
      badges[i].classList.toggle('is-earned', earned);
      badges[i].querySelector('.kid-badge-earned').hidden = !earned;
    }
  }

  var target = '';
  var spans = [];
  var prevValue = '';
  var keystrokes = 0;
  var correctStrokes = 0;
  var mistakes = 0;
  var missed = {};
  var duration = 60;
  var startedAt = 0;
  var timer = null;
  var finished = false;
  var order = [];

  function setting(name) {
    var checked = form.querySelector('input[name="' + name + '"]:checked');
    return checked ? checked.value : '';
  }

  function shuffle(list) {
    var a = list.slice();
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = a[i]; a[i] = a[j]; a[j] = t;
    }
    return a;
  }

  // Builds one long passage from all texts of the chosen language and level, in random order,
  // so even the 2-minute round rarely runs out of text.
  function buildPassage(newOrder) {
    var lang = setting('lang') || data.defaultLang;
    var pool = (data.texts[lang] || data.texts.nl)[setting('level')] || [];
    if (newOrder || order.length !== pool.length) {
      order = shuffle(pool.map(function (_, i) { return i; }));
    }
    textEl.setAttribute('lang', lang);
    return order.map(function (i) { return pool[i]; }).join(' ');
  }

  function renderText() {
    textEl.textContent = '';
    spans = [];
    var frag = document.createDocumentFragment();
    for (var i = 0; i < target.length; i++) {
      var span = document.createElement('span');
      span.textContent = target[i];
      span.className = 'tc';
      spans.push(span);
      frag.appendChild(span);
    }
    textEl.appendChild(frag);
    markCurrent(0);
  }

  function markCurrent(pos) {
    var old = textEl.querySelector('.tc-current');
    if (old) old.classList.remove('tc-current');
    if (pos < spans.length) {
      spans[pos].classList.add('tc-current');
      // Keep the current line in view inside the text box (without scrolling the page).
      var top = spans[pos].offsetTop - textEl.offsetTop;
      if (top < textEl.scrollTop || top > textEl.scrollTop + textEl.clientHeight - 40) {
        textEl.scrollTop = Math.max(0, top - 40);
      }
    }
  }

  function reset(newText) {
    clearInterval(timer);
    timer = null;
    finished = false;
    startedAt = 0;
    keystrokes = 0;
    correctStrokes = 0;
    mistakes = 0;
    missed = {};
    prevValue = '';
    duration = parseInt(setting('duration'), 10) || 60;
    target = buildPassage(newText);
    input.value = '';
    input.disabled = false;
    input.setAttribute('maxlength', String(target.length));
    resultEl.hidden = true;
    resultEl.textContent = '';
    announceEl.textContent = '';
    renderText();
    updateStats();
    markBadges(null);
  }

  function elapsedSeconds() {
    if (!startedAt) return 0;
    return Math.min(duration, (Date.now() - startedAt) / 1000);
  }

  function correctChars() {
    var n = 0;
    var v = input.value;
    for (var i = 0; i < v.length; i++) if (v[i] === target[i]) n++;
    return n;
  }

  function netWpm() {
    var minutes = elapsedSeconds() / 60;
    if (minutes < 3 / 60) return 0; // avoid misleading spikes in the first three seconds
    return Math.round(correctChars() / 5 / minutes);
  }

  function accuracy() {
    return keystrokes === 0 ? 100 : Math.round((correctStrokes / keystrokes) * 100);
  }

  function updateStats() {
    var left = Math.max(0, Math.ceil(duration - elapsedSeconds()));
    timeEl.textContent = String(left);
    wpmEl.textContent = String(netWpm());
    accEl.textContent = accuracy() + '%';
    errEl.textContent = String(mistakes);
    barEl.style.width = (startedAt ? (elapsedSeconds() / duration) * 100 : 0) + '%';
  }

  function start() {
    startedAt = Date.now();
    timer = setInterval(function () {
      updateStats();
      if (elapsedSeconds() >= duration) finish(false);
    }, 200);
  }

  // Updates only the characters that changed between the previous and the new input value.
  function onInput() {
    if (finished) return;
    var v = input.value;
    if (v.length > target.length) {
      v = v.slice(0, target.length);
      input.value = v;
    }
    if (!startedAt && v.length > 0) start();

    var common = 0;
    while (common < v.length && common < prevValue.length && v[common] === prevValue[common]) common++;

    // Every newly typed character is one key press for the accuracy score.
    for (var i = common; i < v.length; i++) {
      keystrokes++;
      if (v[i] === target[i]) {
        correctStrokes++;
      } else {
        mistakes++;
        missed[target[i]] = (missed[target[i]] || 0) + 1;
      }
    }

    var end = Math.max(v.length, prevValue.length);
    for (var k = common; k < end && k < spans.length; k++) {
      var cls = 'tc';
      if (k < v.length) cls += v[k] === target[k] ? ' tc-ok' : ' tc-bad';
      spans[k].className = cls;
    }
    prevValue = v;
    markCurrent(v.length);
    updateStats();

    if (v.length >= target.length) finish(true);
  }

  function tierMessage(wpm, acc) {
    if (wpm >= 50 && acc >= 95) return ui.tierPro;
    if (wpm >= 30) return ui.tierGood;
    if (wpm >= 15) return ui.tierGrow;
    return ui.tierStart;
  }

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function finish(completedText) {
    if (finished) return;
    finished = true;
    clearInterval(timer);
    timer = null;
    // When the whole text was typed early, the speed is measured over the time actually used.
    if (completedText && startedAt) duration = Math.max(1, (Date.now() - startedAt) / 1000);
    updateStats();
    input.disabled = true;
    var wpm = netWpm();
    var acc = accuracy();

    resultEl.textContent = '';
    var title = el('h2', '', ui.resultTitle);
    title.id = 'typing-result-title';
    title.tabIndex = -1;
    resultEl.appendChild(title);

    var grid = el('dl', 'typing-result-grid');
    [[wpm, ui.wpm], [acc + '%', ui.accuracy], [mistakes, ui.errors], [correctChars(), ui.chars]].forEach(function (pair) {
      var box = el('div');
      box.appendChild(el('dt', '', pair[1]));
      box.appendChild(el('dd', '', String(pair[0])));
      grid.appendChild(box);
    });
    resultEl.appendChild(grid);

    if (completedText) resultEl.appendChild(el('p', '', ui.finishedText));
    resultEl.appendChild(el('p', 'typing-tier', tierMessage(wpm, acc)));
    if (acc < 95) resultEl.appendChild(el('p', 'muted', ui.accuracyTip));

    resultEl.appendChild(el('h3', '', ui.missedTitle));
    var keys = Object.keys(missed).sort(function (a, b) { return missed[b] - missed[a]; }).slice(0, 6);
    if (keys.length === 0) {
      resultEl.appendChild(el('p', '', ui.missedNone));
    } else {
      var list = el('ul', 'typing-keys');
      keys.forEach(function (key) {
        var item = el('li');
        item.appendChild(el('kbd', '', key === ' ' ? ui.space : key));
        item.appendChild(document.createTextNode(' ×' + missed[key]));
        list.appendChild(item);
      });
      resultEl.appendChild(list);
    }

    markBadges(wpm);
    resultEl.hidden = false;
    title.focus();
    announceEl.textContent = ui.announce.replace('{wpm}', wpm).replace('{acc}', acc).replace('{err}', mistakes);
  }

  input.addEventListener('input', onInput);
  // Practice means typing: block paste and drop so the score stays honest.
  input.addEventListener('paste', function (e) { e.preventDefault(); });
  input.addEventListener('drop', function (e) { e.preventDefault(); });
  form.addEventListener('change', function () { reset(true); });
  form.addEventListener('submit', function (e) { e.preventDefault(); });
  document.getElementById('typing-restart').addEventListener('click', function () { reset(false); input.focus(); });
  document.getElementById('typing-new').addEventListener('click', function () { reset(true); input.focus(); });
  textEl.addEventListener('click', function () { input.focus(); });

  app.hidden = false;
  reset(true);
})();

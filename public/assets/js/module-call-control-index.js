function _slicedToArray(r, e) { return _iterableToArrayLimit(r, e) || _unsupportedIterableToArray(r, e) || _nonIterableRest(); }
function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }
function _unsupportedIterableToArray(r, a) { if (r) { if ("string" == typeof r) return _arrayLikeToArray(r, a); var t = {}.toString.call(r).slice(8, -1); return "Object" === t && r.constructor && (t = r.constructor.name), "Map" === t || "Set" === t ? Array.from(r) : "Arguments" === t || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(t) ? _arrayLikeToArray(r, a) : void 0; } }
function _arrayLikeToArray(r, a) { (null == a || a > r.length) && (a = r.length); for (var e = 0, n = Array(a); e < a; e++) n[e] = r[e]; return n; }
function _iterableToArrayLimit(r, l) { var t = null == r ? null : "undefined" != typeof Symbol && r[Symbol.iterator] || r["@@iterator"]; if (Array.isArray(r) && (null == t || t === ("undefined" != typeof Symbol && [][Symbol.iterator]) || t === []["@@iterator"])) return r; if (null != t) { var e, n, i, a, o = [], u = !0, f = !1; try { if (i = (t = t.call(r)).next, 0 === l) { if (Object(t) !== t) return; u = !1; } else for (; !(u = (e = i.call(t)).done) && (o.push(e.value), o.length !== l); u = !0); } catch (r) { f = !0, n = r; } finally { try { if (!u && null != (a = t["return"]) && (a = a.call(t), Object(a) !== a)) return; } finally { if (f) throw n; } } return o; } }
/* global $, globalTranslate */

/**
 * The switchboard: polls live calls, draws them and sends listen, join and transfer requests.
 *
 * Names and numbers come from callers, so they are only ever written with textContent.
 */
var moduleCallControl = {
  apiUrl: '/pbxcore/api/v3/module-call-control/calls',
  pollInterval: 2000,
  storageKey: 'moduleCallControlPhone',
  board: {
    calls: [],
    extensions: [],
    destinations: []
  },
  /** Call id => local time (ms) when the current state of the call started */
  startedAt: {},
  /** What is on the screen now, to redraw only on a real change */
  drawn: {
    calls: null,
    phones: null,
    myPhone: null
  },
  /** {callId, party} while a person is being dragged */
  dragged: null,
  /** Id of the call in the transfer window */
  transferCallId: null,
  isLoading: false,
  isReady: false,
  /** Call ids with a listen or join request in flight */
  pending: {},
  t: function t(key) {
    var values = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : {};
    var text = globalTranslate["module_call_control_".concat(key)] || key;
    Object.keys(values).forEach(function (name) {
      text = text.split("%".concat(name, "%")).join(values[name]);
    });
    return text;
  },
  el: function el(tag) {
    var className = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : '';
    var text = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : '';
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text) {
      node.textContent = text;
    }
    return node;
  },
  icon: function icon(name) {
    var node = moduleCallControl.el('i', "".concat(name, " icon"));
    node.setAttribute('aria-hidden', 'true');
    return node;
  },
  initialize: function initialize() {
    var self = moduleCallControl;
    self.$myPhone = $('#cc-my-phone');
    self.$modal = $('#cc-transfer-modal');
    self.$number = $('#cc-transfer-number');
    self.$myPhone.dropdown({
      fullTextSearch: true,
      onChange: function onChange(value) {
        // Fomantic also calls this while the list is being filled.
        if (value) {
          localStorage.setItem(self.storageKey, value);
        }
        self.drawCalls();
      }
    });
    self.$number.on('input', self.updateTransferEffect);
    self.$modal.modal({
      autofocus: false,
      onHidden: function onHidden() {
        self.transferCallId = null;
      }
    });
    self.$modal.find('input[name=party]').on('change', self.updateTransferEffect);
    $('#cc-transfer-submit').on('click', self.submitTransfer);
    $('#cc-transfer-form').on('submit', function (event) {
      event.preventDefault();
      self.submitTransfer();
    });
    $('#cc-filter').on('input', self.drawPhones);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) {
        self.load();
      }
    });
    self.load();
    setInterval(function () {
      if (!document.hidden) {
        self.load();
      }
    }, self.pollInterval);
    setInterval(self.updateTimers, 1000);
  },
  // ---------- Data ----------
  load: function load() {
    var self = moduleCallControl;
    if (self.isLoading) {
      return;
    }
    self.isLoading = true;
    $.ajax({
      url: self.apiUrl,
      method: 'GET',
      dataType: 'json'
    }).done(function (response) {
      if (response && response.result && response.data && response.data.calls) {
        self.setConnected(true);
        self.board = response.data;
        self.isReady = true;
        self.rememberStartTimes();
        self.draw();
      } else {
        self.setConnected(false);
      }
    }).fail(function () {
      return self.setConnected(false);
    }).always(function () {
      self.isLoading = false;
    });
  },
  setConnected: function setConnected(isConnected) {
    $('#cc-connection').toggleClass('hidden', isConnected).toggleClass('visible', !isConnected);
  },
  rememberStartTimes: function rememberStartTimes() {
    var self = moduleCallControl;
    var known = self.startedAt;
    self.startedAt = {};
    self.board.calls.forEach(function (call) {
      var key = "".concat(call.id, "|").concat(call.state);
      var reported = Date.now() - call.seconds * 1000;
      var previous = known[key];
      // Keep the known value while it agrees with the PBX, so the timer does not jump by a second.
      self.startedAt[key] = previous && Math.abs(previous - reported) < 2000 ? previous : reported;
    });
  },
  send: function send(callId, action, data) {
    var self = moduleCallControl;
    return $.ajax({
      url: "".concat(self.apiUrl, "/").concat(encodeURIComponent(callId), ":").concat(action),
      method: 'POST',
      dataType: 'json',
      data: data
    }).then(function (response) {
      return response && response.result ? response : $.Deferred().reject({
        responseJSON: response
      });
    });
  },
  errorText: function errorText(xhr) {
    var messages = xhr && xhr.responseJSON && xhr.responseJSON.messages;
    var errors = messages && messages.error ? [].concat(messages.error) : [];
    var known = errors.map(function (key) {
      return globalTranslate[key];
    }).filter(Boolean);
    return known.length ? known.join(' ') : moduleCallControl.t('ErrorRequest');
  },
  toast: function toast(kind, text) {
    // Only own translations and digits get here, never a caller name.
    $('body').toast({
      "class": kind,
      message: text,
      displayTime: 6000,
      position: 'bottom right'
    });
  },
  findCall: function findCall(callId) {
    return moduleCallControl.board.calls.filter(function (call) {
      return call.id === callId;
    })[0];
  },
  label: function label(party) {
    return party.name || party.number || '—';
  },
  myPhone: function myPhone() {
    return moduleCallControl.$myPhone.dropdown('get value') || '';
  },
  // ---------- Actions ----------
  monitor: function monitor(callId, mode) {
    var self = moduleCallControl;
    var extension = self.myPhone();
    if (!extension) {
      self.toast('warning', self.t('ErrorSelectPhone'));
      self.$myPhone.dropdown('show');
      return;
    }
    self.pending[callId] = true;
    self.drawCalls();
    self.send(callId, mode, {
      extension: extension
    }).done(function (response) {
      self.toast('success', response.data.status === 'switched' ? self.t('Switched') : self.t('PickUp', {
        number: extension
      }));
    }).fail(function (xhr) {
      return self.toast('error', self.errorText(xhr));
    }).always(function () {
      delete self.pending[callId];
      self.drawCalls();
      self.load();
    });
  },
  openTransfer: function openTransfer(callId) {
    var party = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : '';
    var number = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : '';
    var self = moduleCallControl;
    var call = self.findCall(callId);
    if (!call) {
      self.toast('warning', self.t('ErrorCallEnded'));
      return;
    }
    self.transferCallId = callId;
    // Names stay as they were when the window opened, even if the call ends meanwhile.
    self.transferParties = {
      src: self.label(call.src),
      dst: self.label(call.dst)
    };
    var moved = party || (call.src.internal && !call.dst.internal ? 'dst' : 'src');
    self.$modal.find('input[name=party]').each(function (index, input) {
      var person = call[input.value];
      var text = person.name && person.name !== person.number ? "".concat(person.name, " (").concat(person.number, ")") : self.label(person);
      input.checked = input.value === moved;
      input.nextElementSibling.textContent = text;
    });
    var taken = [call.src.number, call.dst.number];
    var suggestions = document.getElementById('cc-transfer-suggestions');
    suggestions.textContent = '';
    self.board.extensions.concat(self.board.destinations).filter(function (item) {
      return taken.indexOf(item.number) === -1;
    }).forEach(function (item) {
      var option = self.el('option', '', "".concat(item.number, " \xB7 ").concat(item.name));
      option.value = item.number;
      suggestions.appendChild(option);
    });
    self.$number.val(number);
    self.showTransferError('');
    self.updateTransferEffect();
    self.$modal.modal('show');
    self.$number.trigger('focus');
  },
  transferForm: function transferForm() {
    var self = moduleCallControl;
    return {
      party: self.$modal.find('input[name=party]:checked').val(),
      number: String(self.$number.val() || '').replace(/[\s()-]/g, '')
    };
  },
  updateTransferEffect: function updateTransferEffect() {
    var self = moduleCallControl;
    var _self$transferForm = self.transferForm(),
      party = _self$transferForm.party,
      number = _self$transferForm.number;
    var parties = self.transferParties;
    var target = self.board.extensions.concat(self.board.destinations).filter(function (item) {
      return item.number === number;
    })[0];
    $('#cc-transfer-effect').text(parties && number ? self.t('TransferEffect', {
      number: target && target.name ? "".concat(target.name, " (").concat(number, ")") : number,
      moved: parties[party],
      dropped: parties[party === 'src' ? 'dst' : 'src']
    }) : '');
  },
  showTransferError: function showTransferError(text) {
    $('#cc-transfer-error').text(text).toggleClass('hidden', !text).toggleClass('visible', !!text);
  },
  submitTransfer: function submitTransfer() {
    var self = moduleCallControl;
    var form = self.transferForm();
    var $button = $('#cc-transfer-submit');
    if (!self.transferCallId || $button.hasClass('loading')) {
      return;
    }
    if (!/^[0-9*#+]{1,32}$/.test(form.number)) {
      self.showTransferError(self.t('ErrorBadNumber'));
      return;
    }
    self.showTransferError('');
    $button.addClass('loading disabled');
    self.send(self.transferCallId, 'transfer', form).done(function () {
      self.$modal.modal('hide');
      self.toast('success', self.t('Transferred', {
        number: form.number
      }));
    }).fail(function (xhr) {
      return self.showTransferError(self.errorText(xhr));
    }).always(function () {
      $button.removeClass('loading disabled');
      self.load();
    });
  },
  // ---------- Drawing ----------
  draw: function draw() {
    var self = moduleCallControl;
    self.fillMyPhone();
    // Redrawing removes the dragged element and would cancel the drag.
    if (self.dragged) {
      return;
    }
    self.drawCalls();
    self.drawPhones();
  },
  fillMyPhone: function fillMyPhone() {
    var self = moduleCallControl;
    var signature = JSON.stringify(self.board.extensions.map(function (item) {
      return [item.number, item.name];
    }));
    if (self.drawn.myPhone === signature) {
      return;
    }
    self.drawn.myPhone = signature;
    var saved = localStorage.getItem(self.storageKey);
    self.$myPhone.dropdown('change values', self.board.extensions.map(function (item) {
      var text = $('<i>').text("".concat(item.number, " \xB7 ").concat(item.name)).html();
      return {
        value: item.number,
        text: text,
        name: text
      };
    }));
    if (self.board.extensions.some(function (item) {
      return item.number === saved;
    })) {
      self.$myPhone.dropdown('set selected', saved);
    }
  },
  drawCalls: function drawCalls() {
    var self = moduleCallControl;
    var calls = self.board.calls;
    var phone = self.myPhone();
    var signature = JSON.stringify([calls.map(function (call) {
      return $.extend({}, call, {
        seconds: 0
      });
    }), phone, self.pending]);
    // Before the first answer of the PBX the page says "loading", not "no calls".
    if (self.drawn.calls === signature || !self.isReady) {
      return;
    }
    self.drawn.calls = signature;
    var container = document.getElementById('cc-calls');
    var focused = document.activeElement && document.activeElement.getAttribute('data-focus');
    container.textContent = '';
    document.getElementById('cc-count').textContent = String(calls.length);
    if (calls.length === 0) {
      var empty = self.el('div', 'cc-empty');
      empty.appendChild(self.el('strong', '', self.t('NoCalls')));
      empty.appendChild(self.el('span', '', self.t('NoCallsHint')));
      container.appendChild(empty);
      return;
    }
    calls.forEach(function (call) {
      return container.appendChild(self.callCard(call, phone));
    });
    self.updateTimers();
    if (focused) {
      var again = [].filter.call(container.querySelectorAll('[data-focus]'), function (node) {
        return node.getAttribute('data-focus') === focused;
      })[0];
      if (again) {
        again.focus();
      }
    }
  },
  callCard: function callCard(call, phone) {
    var self = moduleCallControl;
    var isTalking = call.state === 'talking';
    var card = self.el('article', "cc-call cc-".concat(call.state));
    var line = self.el('div', 'cc-line');
    line.appendChild(self.partyNode(call, 'src', isTalking));
    var cable = self.el('div', 'cc-cable');
    var state = {
      talking: 'StateTalking',
      ringing: 'StateRinging',
      waiting: 'StateWaiting'
    }[call.state];
    cable.appendChild(self.el('span', 'cc-state', self.t(state)));
    var timer = self.el('span', 'cc-timer');
    timer.setAttribute('data-started', self.startedAt["".concat(call.id, "|").concat(call.state)]);
    cable.appendChild(timer);
    line.appendChild(cable);
    line.appendChild(self.partyNode(call, 'dst', isTalking));
    card.appendChild(line);
    call.supervisors.forEach(function (supervisor) {
      var isMe = supervisor.extension === phone;
      var name = isMe ? self.t('You') : supervisor.name || supervisor.extension;
      var node = self.el('div', "cc-supervisor cc-".concat(supervisor.mode));
      var chip = self.el('span', 'cc-chip');
      chip.appendChild(self.icon(supervisor.mode === 'join' ? 'microphone' : 'headphones'));
      chip.appendChild(document.createTextNode("".concat(name, " \xB7 ").concat(self.t(supervisor.mode === 'join' ? 'IsJoined' : 'IsListening'))));
      node.appendChild(chip);
      card.appendChild(node);
    });
    if (isTalking) {
      card.appendChild(self.actionsNode(call, phone));
    }
    return card;
  },
  partyNode: function partyNode(call, side, isMovable) {
    var self = moduleCallControl;
    var person = call[side];
    var node = self.el('div', "cc-party ".concat(person.internal ? 'cc-internal' : 'cc-external'));
    var isService = side === 'dst' && call.state === 'waiting';
    var picture = isService ? 'sitemap' : 'user';
    node.appendChild(self.icon(person.internal || isService ? picture : 'phone'));
    var text = self.el('div', 'cc-party-text');
    var more = side === 'dst' && call.ringing.length > 1 ? " +".concat(call.ringing.length - 1) : '';
    text.appendChild(self.el('strong', '', self.label(person) + more));
    if (person.name && person.name !== person.number) {
      text.appendChild(self.el('span', '', person.number));
    }
    node.appendChild(text);
    if (isMovable) {
      node.draggable = true;
      node.addEventListener('dragstart', function (event) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', person.number);
        self.dragged = {
          callId: call.id,
          party: side,
          taken: [call.src.number, call.dst.number]
        };
        node.classList.add('cc-dragging');
        $('#call-control').addClass('cc-drag-active');
      });
      node.addEventListener('dragend', function () {
        self.dragged = null;
        node.classList.remove('cc-dragging');
        $('#call-control').removeClass('cc-drag-active');
        self.draw();
      });
    }
    return node;
  },
  actionsNode: function actionsNode(call, phone) {
    var self = moduleCallControl;
    var node = self.el('div', 'cc-actions');
    var mine = call.supervisors.filter(function (supervisor) {
      return supervisor.extension === phone;
    })[0];
    [['listen', 'headphones', 'Listen'], ['join', 'microphone', 'Join']].forEach(function (_ref) {
      var _ref2 = _slicedToArray(_ref, 3),
        mode = _ref2[0],
        icon = _ref2[1],
        key = _ref2[2];
      var isActive = !!mine && mine.mode === mode;
      var button = self.button(icon, key, "".concat(call.id, "|").concat(mode), function () {
        return self.monitor(call.id, mode);
      });
      button.title = self.t("".concat(key, "Hint"));
      button.disabled = isActive || !!self.pending[call.id];
      button.classList.toggle('cc-active', isActive);
      button.setAttribute('aria-pressed', String(isActive));
      node.appendChild(button);
    });
    node.appendChild(self.button('share', 'Transfer', "".concat(call.id, "|transfer"), function () {
      return self.openTransfer(call.id);
    }));
    return node;
  },
  button: function button(icon, key, focusKey, onClick) {
    var self = moduleCallControl;
    var node = self.el('button', 'ui small basic button');
    node.type = 'button';
    node.setAttribute('data-focus', focusKey);
    node.appendChild(self.icon(icon));
    node.appendChild(document.createTextNode(self.t(key)));
    node.addEventListener('click', onClick);
    return node;
  },
  drawPhones: function drawPhones() {
    var self = moduleCallControl;
    var query = String($('#cc-filter').val() || '').trim().toLowerCase();
    var _self$board = self.board,
      extensions = _self$board.extensions,
      destinations = _self$board.destinations;
    var signature = JSON.stringify([extensions, destinations, query]);
    if (self.drawn.phones === signature) {
      return;
    }
    self.drawn.phones = signature;
    var statusKeys = {
      idle: 'StatusIdle',
      ringing: 'StatusRinging',
      busy: 'StatusBusy',
      offline: 'StatusOffline'
    };
    var typeKeys = {
      queue: 'TypeQueue',
      ivr: 'TypeIvr',
      conference: 'TypeConference'
    };
    var matches = function matches(item) {
      return "".concat(item.number, " ").concat(item.name).toLowerCase().indexOf(query) !== -1;
    };
    var phones = document.getElementById('cc-phones');
    phones.textContent = '';
    extensions.filter(matches).forEach(function (item) {
      phones.appendChild(self.tile(item, "cc-is-".concat(item.status), self.t(statusKeys[item.status])));
    });
    var others = document.getElementById('cc-destinations');
    others.textContent = '';
    var shown = destinations.filter(matches);
    shown.forEach(function (item) {
      others.appendChild(self.tile(item, 'cc-is-service', self.t(typeKeys[item.type] || 'TypeQueue')));
    });
    document.getElementById('cc-destinations-section').hidden = shown.length === 0;
  },
  tile: function tile(item, className, status) {
    var self = moduleCallControl;
    var node = self.el('div', "cc-tile ".concat(className));
    node.appendChild(self.el('strong', '', item.name || item.number));
    node.appendChild(self.el('span', 'cc-tile-info', "".concat(item.number, " \xB7 ").concat(status)));
    var canDrop = function canDrop() {
      return self.dragged && self.dragged.taken.indexOf(item.number) === -1 && item.status !== 'offline';
    };
    node.addEventListener('dragover', function (event) {
      if (canDrop()) {
        event.preventDefault();
        node.classList.add('cc-drop');
      }
    });
    node.addEventListener('dragleave', function () {
      return node.classList.remove('cc-drop');
    });
    node.addEventListener('drop', function (event) {
      event.preventDefault();
      node.classList.remove('cc-drop');
      if (canDrop()) {
        self.openTransfer(self.dragged.callId, self.dragged.party, item.number);
      }
    });
    return node;
  },
  updateTimers: function updateTimers() {
    var pad = function pad(value) {
      return String(value).padStart(2, '0');
    };
    document.querySelectorAll('#cc-calls .cc-timer').forEach(function (node) {
      var started = Number(node.getAttribute('data-started'));
      var total = Math.max(0, Math.floor((Date.now() - started) / 1000));
      var hours = Math.floor(total / 3600);
      var rest = "".concat(pad(Math.floor(total / 60) % 60), ":").concat(pad(total % 60));
      node.textContent = hours ? "".concat(hours, ":").concat(rest) : rest;
    });
  }
};
$(document).ready(function () {
  moduleCallControl.initialize();
});

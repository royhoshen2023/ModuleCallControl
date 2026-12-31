/* global $, globalTranslate */

/**
 * The switchboard: polls live calls, draws them and sends listen, join and transfer requests.
 *
 * Names and numbers come from callers, so they are only ever written with textContent.
 */
const moduleCallControl = {
    apiUrl: '/pbxcore/api/v3/module-call-control/calls',
    pollInterval: 2000,
    storageKey: 'moduleCallControlPhone',

    board: { calls: [], extensions: [], destinations: [] },
    /** Call id => local time (ms) when the current state of the call started */
    startedAt: {},
    /** What is on the screen now, to redraw only on a real change */
    drawn: { calls: null, phones: null, myPhone: null },
    /** {callId, party} while a person is being dragged */
    dragged: null,
    /** Id of the call in the transfer window */
    transferCallId: null,
    isLoading: false,
    isReady: false,
    /** Call ids with a listen or join request in flight */
    pending: {},

    t(key, values = {}) {
        let text = globalTranslate[`module_call_control_${key}`] || key;
        Object.keys(values).forEach((name) => {
            text = text.split(`%${name}%`).join(values[name]);
        });
        return text;
    },

    el(tag, className = '', text = '') {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    },

    icon(name) {
        const node = moduleCallControl.el('i', `${name} icon`);
        node.setAttribute('aria-hidden', 'true');
        return node;
    },

    initialize() {
        const self = moduleCallControl;
        self.$myPhone = $('#cc-my-phone');
        self.$modal = $('#cc-transfer-modal');
        self.$number = $('#cc-transfer-number');

        self.$myPhone.dropdown({
            fullTextSearch: true,
            onChange: (value) => {
                // Fomantic also calls this while the list is being filled.
                if (value) {
                    localStorage.setItem(self.storageKey, value);
                }
                self.drawCalls();
            },
        });
        self.$number.on('input', self.updateTransferEffect);
        self.$modal.modal({ autofocus: false, onHidden: () => { self.transferCallId = null; } });
        self.$modal.find('input[name=party]').on('change', self.updateTransferEffect);
        $('#cc-transfer-submit').on('click', self.submitTransfer);
        $('#cc-transfer-form').on('submit', (event) => {
            event.preventDefault();
            self.submitTransfer();
        });
        $('#cc-filter').on('input', self.drawPhones);

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                self.load();
            }
        });
        self.load();
        setInterval(() => {
            if (!document.hidden) {
                self.load();
            }
        }, self.pollInterval);
        setInterval(self.updateTimers, 1000);
    },

    // ---------- Data ----------

    load() {
        const self = moduleCallControl;
        if (self.isLoading) {
            return;
        }
        self.isLoading = true;
        $.ajax({ url: self.apiUrl, method: 'GET', dataType: 'json' })
            .done((response) => {
                if (response && response.result && response.data && response.data.calls) {
                    self.setConnected(true);
                    self.board = response.data;
                    self.isReady = true;
                    self.rememberStartTimes();
                    self.draw();
                } else {
                    self.setConnected(false);
                }
            })
            .fail(() => self.setConnected(false))
            .always(() => {
                self.isLoading = false;
            });
    },

    setConnected(isConnected) {
        $('#cc-connection').toggleClass('hidden', isConnected).toggleClass('visible', !isConnected);
    },

    rememberStartTimes() {
        const self = moduleCallControl;
        const known = self.startedAt;
        self.startedAt = {};
        self.board.calls.forEach((call) => {
            const key = `${call.id}|${call.state}`;
            const reported = Date.now() - call.seconds * 1000;
            const previous = known[key];
            // Keep the known value while it agrees with the PBX, so the timer does not jump by a second.
            self.startedAt[key] = previous && Math.abs(previous - reported) < 2000 ? previous : reported;
        });
    },

    send(callId, action, data) {
        const self = moduleCallControl;
        return $.ajax({
            url: `${self.apiUrl}/${encodeURIComponent(callId)}:${action}`,
            method: 'POST',
            dataType: 'json',
            data,
        }).then((response) => (
            response && response.result ? response : $.Deferred().reject({ responseJSON: response })
        ));
    },

    errorText(xhr) {
        const messages = xhr && xhr.responseJSON && xhr.responseJSON.messages;
        const errors = messages && messages.error ? [].concat(messages.error) : [];
        const known = errors.map((key) => globalTranslate[key]).filter(Boolean);
        return known.length ? known.join(' ') : moduleCallControl.t('ErrorRequest');
    },

    toast(kind, text) {
        // Only own translations and digits get here, never a caller name.
        $('body').toast({ class: kind, message: text, displayTime: 6000, position: 'bottom right' });
    },

    findCall(callId) {
        return moduleCallControl.board.calls.filter((call) => call.id === callId)[0];
    },

    label(party) {
        return party.name || party.number || '—';
    },

    myPhone() {
        return moduleCallControl.$myPhone.dropdown('get value') || '';
    },

    // ---------- Actions ----------

    monitor(callId, mode) {
        const self = moduleCallControl;
        const extension = self.myPhone();
        if (!extension) {
            self.toast('warning', self.t('ErrorSelectPhone'));
            self.$myPhone.dropdown('show');
            return;
        }
        self.pending[callId] = true;
        self.drawCalls();
        self.send(callId, mode, { extension })
            .done((response) => {
                self.toast('success', response.data.status === 'switched'
                    ? self.t('Switched')
                    : self.t('PickUp', { number: extension }));
            })
            .fail((xhr) => self.toast('error', self.errorText(xhr)))
            .always(() => {
                delete self.pending[callId];
                self.drawCalls();
                self.load();
            });
    },

    openTransfer(callId, party = '', number = '') {
        const self = moduleCallControl;
        const call = self.findCall(callId);
        if (!call) {
            self.toast('warning', self.t('ErrorCallEnded'));
            return;
        }
        self.transferCallId = callId;
        // Names stay as they were when the window opened, even if the call ends meanwhile.
        self.transferParties = { src: self.label(call.src), dst: self.label(call.dst) };

        const moved = party || (call.src.internal && !call.dst.internal ? 'dst' : 'src');
        self.$modal.find('input[name=party]').each((index, input) => {
            const person = call[input.value];
            const text = person.name && person.name !== person.number
                ? `${person.name} (${person.number})`
                : self.label(person);
            input.checked = input.value === moved;
            input.nextElementSibling.textContent = text;
        });

        const taken = [call.src.number, call.dst.number];
        const suggestions = document.getElementById('cc-transfer-suggestions');
        suggestions.textContent = '';
        self.board.extensions.concat(self.board.destinations)
            .filter((item) => taken.indexOf(item.number) === -1)
            .forEach((item) => {
                const option = self.el('option', '', `${item.number} · ${item.name}`);
                option.value = item.number;
                suggestions.appendChild(option);
            });
        self.$number.val(number);
        self.showTransferError('');
        self.updateTransferEffect();
        self.$modal.modal('show');
        self.$number.trigger('focus');
    },

    transferForm() {
        const self = moduleCallControl;
        return {
            party: self.$modal.find('input[name=party]:checked').val(),
            number: String(self.$number.val() || '').replace(/[\s()-]/g, ''),
        };
    },

    updateTransferEffect() {
        const self = moduleCallControl;
        const { party, number } = self.transferForm();
        const parties = self.transferParties;
        const target = self.board.extensions.concat(self.board.destinations)
            .filter((item) => item.number === number)[0];
        $('#cc-transfer-effect').text(parties && number ? self.t('TransferEffect', {
            number: target && target.name ? `${target.name} (${number})` : number,
            moved: parties[party],
            dropped: parties[party === 'src' ? 'dst' : 'src'],
        }) : '');
    },

    showTransferError(text) {
        $('#cc-transfer-error').text(text).toggleClass('hidden', !text).toggleClass('visible', !!text);
    },

    submitTransfer() {
        const self = moduleCallControl;
        const form = self.transferForm();
        const $button = $('#cc-transfer-submit');
        if (!self.transferCallId || $button.hasClass('loading')) {
            return;
        }
        if (!/^[0-9*#+]{1,32}$/.test(form.number)) {
            self.showTransferError(self.t('ErrorBadNumber'));
            return;
        }
        self.showTransferError('');
        $button.addClass('loading disabled');
        self.send(self.transferCallId, 'transfer', form)
            .done(() => {
                self.$modal.modal('hide');
                self.toast('success', self.t('Transferred', { number: form.number }));
            })
            .fail((xhr) => self.showTransferError(self.errorText(xhr)))
            .always(() => {
                $button.removeClass('loading disabled');
                self.load();
            });
    },

    // ---------- Drawing ----------

    draw() {
        const self = moduleCallControl;
        self.fillMyPhone();
        // Redrawing removes the dragged element and would cancel the drag.
        if (self.dragged) {
            return;
        }
        self.drawCalls();
        self.drawPhones();
    },

    fillMyPhone() {
        const self = moduleCallControl;
        const signature = JSON.stringify(self.board.extensions.map((item) => [item.number, item.name]));
        if (self.drawn.myPhone === signature) {
            return;
        }
        self.drawn.myPhone = signature;
        const saved = localStorage.getItem(self.storageKey);
        self.$myPhone.dropdown('change values', self.board.extensions.map((item) => {
            const text = $('<i>').text(`${item.number} · ${item.name}`).html();
            return { value: item.number, text, name: text };
        }));
        if (self.board.extensions.some((item) => item.number === saved)) {
            self.$myPhone.dropdown('set selected', saved);
        }
    },

    drawCalls() {
        const self = moduleCallControl;
        const { calls } = self.board;
        const phone = self.myPhone();
        const signature = JSON.stringify([
            calls.map((call) => $.extend({}, call, { seconds: 0 })), phone, self.pending,
        ]);
        // Before the first answer of the PBX the page says "loading", not "no calls".
        if (self.drawn.calls === signature || !self.isReady) {
            return;
        }
        self.drawn.calls = signature;

        const container = document.getElementById('cc-calls');
        const focused = document.activeElement && document.activeElement.getAttribute('data-focus');
        container.textContent = '';
        document.getElementById('cc-count').textContent = String(calls.length);
        if (calls.length === 0) {
            const empty = self.el('div', 'cc-empty');
            empty.appendChild(self.el('strong', '', self.t('NoCalls')));
            empty.appendChild(self.el('span', '', self.t('NoCallsHint')));
            container.appendChild(empty);
            return;
        }
        calls.forEach((call) => container.appendChild(self.callCard(call, phone)));
        self.updateTimers();
        if (focused) {
            const again = [].filter.call(
                container.querySelectorAll('[data-focus]'),
                (node) => node.getAttribute('data-focus') === focused,
            )[0];
            if (again) {
                again.focus();
            }
        }
    },

    callCard(call, phone) {
        const self = moduleCallControl;
        const isTalking = call.state === 'talking';
        const card = self.el('article', `cc-call cc-${call.state}`);

        const line = self.el('div', 'cc-line');
        line.appendChild(self.partyNode(call, 'src', isTalking));
        const cable = self.el('div', 'cc-cable');
        const state = { talking: 'StateTalking', ringing: 'StateRinging', waiting: 'StateWaiting' }[call.state];
        cable.appendChild(self.el('span', 'cc-state', self.t(state)));
        const timer = self.el('span', 'cc-timer');
        timer.setAttribute('data-started', self.startedAt[`${call.id}|${call.state}`]);
        cable.appendChild(timer);
        line.appendChild(cable);
        line.appendChild(self.partyNode(call, 'dst', isTalking));
        card.appendChild(line);

        call.supervisors.forEach((supervisor) => {
            const isMe = supervisor.extension === phone;
            const name = isMe ? self.t('You') : supervisor.name || supervisor.extension;
            const node = self.el('div', `cc-supervisor cc-${supervisor.mode}`);
            const chip = self.el('span', 'cc-chip');
            chip.appendChild(self.icon(supervisor.mode === 'join' ? 'microphone' : 'headphones'));
            chip.appendChild(document.createTextNode(
                `${name} · ${self.t(supervisor.mode === 'join' ? 'IsJoined' : 'IsListening')}`,
            ));
            node.appendChild(chip);
            card.appendChild(node);
        });

        if (isTalking) {
            card.appendChild(self.actionsNode(call, phone));
        }
        return card;
    },

    partyNode(call, side, isMovable) {
        const self = moduleCallControl;
        const person = call[side];
        const node = self.el('div', `cc-party ${person.internal ? 'cc-internal' : 'cc-external'}`);
        const isService = side === 'dst' && call.state === 'waiting';
        const picture = isService ? 'sitemap' : 'user';
        node.appendChild(self.icon(person.internal || isService ? picture : 'phone'));
        const text = self.el('div', 'cc-party-text');
        const more = side === 'dst' && call.ringing.length > 1 ? ` +${call.ringing.length - 1}` : '';
        text.appendChild(self.el('strong', '', self.label(person) + more));
        if (person.name && person.name !== person.number) {
            text.appendChild(self.el('span', '', person.number));
        }
        node.appendChild(text);

        if (isMovable) {
            node.draggable = true;
            node.addEventListener('dragstart', (event) => {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', person.number);
                self.dragged = { callId: call.id, party: side, taken: [call.src.number, call.dst.number] };
                node.classList.add('cc-dragging');
                $('#call-control').addClass('cc-drag-active');
            });
            node.addEventListener('dragend', () => {
                self.dragged = null;
                node.classList.remove('cc-dragging');
                $('#call-control').removeClass('cc-drag-active');
                self.draw();
            });
        }
        return node;
    },

    actionsNode(call, phone) {
        const self = moduleCallControl;
        const node = self.el('div', 'cc-actions');
        const mine = call.supervisors.filter((supervisor) => supervisor.extension === phone)[0];
        [['listen', 'headphones', 'Listen'], ['join', 'microphone', 'Join']].forEach(([mode, icon, key]) => {
            const isActive = !!mine && mine.mode === mode;
            const button = self.button(icon, key, `${call.id}|${mode}`, () => self.monitor(call.id, mode));
            button.title = self.t(`${key}Hint`);
            button.disabled = isActive || !!self.pending[call.id];
            button.classList.toggle('cc-active', isActive);
            button.setAttribute('aria-pressed', String(isActive));
            node.appendChild(button);
        });
        node.appendChild(self.button('share', 'Transfer', `${call.id}|transfer`, () => self.openTransfer(call.id)));
        return node;
    },

    button(icon, key, focusKey, onClick) {
        const self = moduleCallControl;
        const node = self.el('button', 'ui small basic button');
        node.type = 'button';
        node.setAttribute('data-focus', focusKey);
        node.appendChild(self.icon(icon));
        node.appendChild(document.createTextNode(self.t(key)));
        node.addEventListener('click', onClick);
        return node;
    },

    drawPhones() {
        const self = moduleCallControl;
        const query = String($('#cc-filter').val() || '').trim().toLowerCase();
        const { extensions, destinations } = self.board;
        const signature = JSON.stringify([extensions, destinations, query]);
        if (self.drawn.phones === signature) {
            return;
        }
        self.drawn.phones = signature;

        const statusKeys = {
            idle: 'StatusIdle', ringing: 'StatusRinging', busy: 'StatusBusy', offline: 'StatusOffline',
        };
        const typeKeys = { queue: 'TypeQueue', ivr: 'TypeIvr', conference: 'TypeConference' };
        const matches = (item) => `${item.number} ${item.name}`.toLowerCase().indexOf(query) !== -1;

        const phones = document.getElementById('cc-phones');
        phones.textContent = '';
        extensions.filter(matches).forEach((item) => {
            phones.appendChild(self.tile(item, `cc-is-${item.status}`, self.t(statusKeys[item.status])));
        });
        const others = document.getElementById('cc-destinations');
        others.textContent = '';
        const shown = destinations.filter(matches);
        shown.forEach((item) => {
            others.appendChild(self.tile(item, 'cc-is-service', self.t(typeKeys[item.type] || 'TypeQueue')));
        });
        document.getElementById('cc-destinations-section').hidden = shown.length === 0;
    },

    tile(item, className, status) {
        const self = moduleCallControl;
        const node = self.el('div', `cc-tile ${className}`);
        node.appendChild(self.el('strong', '', item.name || item.number));
        node.appendChild(self.el('span', 'cc-tile-info', `${item.number} · ${status}`));

        const canDrop = () => self.dragged && self.dragged.taken.indexOf(item.number) === -1
            && item.status !== 'offline';
        node.addEventListener('dragover', (event) => {
            if (canDrop()) {
                event.preventDefault();
                node.classList.add('cc-drop');
            }
        });
        node.addEventListener('dragleave', () => node.classList.remove('cc-drop'));
        node.addEventListener('drop', (event) => {
            event.preventDefault();
            node.classList.remove('cc-drop');
            if (canDrop()) {
                self.openTransfer(self.dragged.callId, self.dragged.party, item.number);
            }
        });
        return node;
    },

    updateTimers() {
        const pad = (value) => String(value).padStart(2, '0');
        document.querySelectorAll('#cc-calls .cc-timer').forEach((node) => {
            const started = Number(node.getAttribute('data-started'));
            const total = Math.max(0, Math.floor((Date.now() - started) / 1000));
            const hours = Math.floor(total / 3600);
            const rest = `${pad(Math.floor(total / 60) % 60)}:${pad(total % 60)}`;
            node.textContent = hours ? `${hours}:${rest}` : rest;
        });
    },
};

$(document).ready(() => {
    moduleCallControl.initialize();
});

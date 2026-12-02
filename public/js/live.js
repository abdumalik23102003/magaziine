/*
 * Jonli yangilanish mijozi (Laravel Reverb, Pusher protokoli). Hech qanday bog'liqlik va build kerak emas.
 * window.MAG_LIVE (partials/live.blade.php) bo'lmasa hech narsa qilmaydi: sahifa avvalgi poll bilan ishlayveradi.
 *
 *   var stop = MagLive.private('orders.staff', { 'order.status': function (data) { ... } });
 *   MagLive.onStatus(function (s) { ... });   // idle | connecting | online | offline
 *
 * Har hodisa window da "maglive:event" (detail: channel, event, data), holat "maglive:status" sifatida ham keladi.
 */
(function () {
    'use strict';

    var cfg = window.MAG_LIVE;
    if (!cfg || !cfg.key || !('WebSocket' in window) || !window.fetch) {
        return;
    }

    var channels = {}; // nom -> { handlers: { hodisa: [fn] }, subscribed, pending }
    var statusListeners = [];
    var socket = null;
    var socketId = null;
    var status = 'idle';
    var attempts = 0;
    var timer = null;

    function parse(text) {
        try {
            return JSON.parse(text);
        } catch (e) {
            return null;
        }
    }

    function setStatus(next) {
        if (status === next) {
            return;
        }
        status = next;
        statusListeners.slice().forEach(function (fn) {
            try { fn(next); } catch (e) { /* tinglovchi xatosi boshqalarga to'sqinlik qilmasin */ }
        });
        window.dispatchEvent(new CustomEvent('maglive:status', { detail: { status: next } }));
    }

    function url() {
        var host = cfg.host || window.location.hostname;

        return cfg.scheme + '://' + host + ':' + cfg.port + '/app/' + encodeURIComponent(cfg.key)
            + '?protocol=7&client=mag-live&version=1.0.0';
    }

    function send(event, data) {
        if (socket && socket.readyState === 1) {
            socket.send(JSON.stringify({ event: event, data: data }));
        }
    }

    function schedule() {
        clearTimeout(timer);
        var delay = Math.min(30000, 1000 * Math.pow(2, attempts));
        attempts += 1;
        timer = setTimeout(connect, delay + Math.random() * 500);
    }

    function connect() {
        if (socket && (socket.readyState === 0 || socket.readyState === 1)) {
            return;
        }

        setStatus('connecting');

        try {
            socket = new WebSocket(url());
        } catch (e) {
            setStatus('offline');
            schedule();

            return;
        }

        socket.onmessage = function (message) { handle(message.data); };
        socket.onerror = function () {
            try { socket.close(); } catch (e) { /* yopilgan */ }
        };
        socket.onclose = function () {
            socketId = null;
            Object.keys(channels).forEach(function (name) {
                channels[name].subscribed = false;
                channels[name].pending = false;
            });
            setStatus('offline');
            schedule();
        };
    }

    function subscribe(name) {
        var channel = channels[name];
        var sid = socketId;
        if (!channel || !sid || channel.subscribed || channel.pending) {
            return;
        }

        var guarded = name.indexOf('private-') === 0 || name.indexOf('presence-') === 0;
        if (!guarded) {
            send('pusher:subscribe', { channel: name });
            channel.subscribed = true;

            return;
        }

        channel.pending = true;

        fetch(cfg.authEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': cfg.csrf || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ socket_id: sid, channel_name: name }).toString()
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('auth ' + response.status);
            }

            return response.json();
        }).then(function (body) {
            // Auth paytida ulanish almashgan bo'lsa, eskirgan imzo yuborilmaydi.
            if (socketId === sid && channels[name]) {
                send('pusher:subscribe', { auth: body.auth, channel: name });
                channel.subscribed = true;
            }
        }).catch(function () {
            // Ruxsat yo'q yoki tarmoq xatosi: sahifa poll bilan ishlayveradi.
        }).then(function () {
            channel.pending = false;
        });
    }

    function handle(raw) {
        var message = parse(raw);
        if (!message) {
            return;
        }

        var data = typeof message.data === 'string' ? parse(message.data) : message.data;

        if (message.event === 'pusher:connection_established') {
            socketId = data && data.socket_id;
            attempts = 0;
            setStatus('online');
            Object.keys(channels).forEach(subscribe);

            return;
        }

        if (message.event === 'pusher:ping') {
            send('pusher:pong', {});

            return;
        }

        var channel = message.channel && channels[message.channel];
        if (!channel || message.event.indexOf('pusher') === 0) {
            return;
        }

        (channel.handlers[message.event] || []).concat(channel.handlers['*'] || []).forEach(function (fn) {
            try { fn(data, message.event); } catch (e) { /* tinglovchi xatosi boshqalarga to'sqinlik qilmasin */ }
        });

        window.dispatchEvent(new CustomEvent('maglive:event', {
            detail: { channel: message.channel, event: message.event, data: data }
        }));
    }

    function listen(name, events) {
        var channel = channels[name] || (channels[name] = { handlers: {}, subscribed: false, pending: false });
        var added = [];

        Object.keys(events || {}).forEach(function (event) {
            (channel.handlers[event] = channel.handlers[event] || []).push(events[event]);
            added.push([event, events[event]]);
        });

        connect();
        subscribe(name);

        return function stop() {
            var current = channels[name];
            if (!current) {
                return;
            }

            added.forEach(function (pair) {
                var list = current.handlers[pair[0]] || [];
                var index = list.indexOf(pair[1]);
                if (index !== -1) {
                    list.splice(index, 1);
                }
            });

            var left = Object.keys(current.handlers).some(function (event) { return current.handlers[event].length > 0; });
            if (!left) {
                send('pusher:unsubscribe', { channel: name });
                delete channels[name];
            }
        };
    }

    // Tab qaytganda uzilgan ulanish kutmasdan tiklanadi.
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && Object.keys(channels).length > 0 && status === 'offline') {
            clearTimeout(timer);
            attempts = 0;
            connect();
        }
    });

    window.MagLive = {
        private: function (name, events) { return listen('private-' + name, events); },
        public: function (name, events) { return listen(name, events); },
        status: function () { return status; },
        onStatus: function (fn) {
            statusListeners.push(fn);
            fn(status);
        }
    };
})();

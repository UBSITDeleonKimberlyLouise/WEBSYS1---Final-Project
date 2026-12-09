(function () {
    'use strict';

    var modal = document.querySelector('[data-print-modal]');
    var frame = document.querySelector('[data-print-frame]');

    function closePrintModal() {
        if (!modal) {
            return;
        }
        modal.hidden = true;
        frame.removeAttribute('src');
        document.body.classList.remove('modal-open-lock');
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-print-preview]');
        if (!link || !modal) {
            return;
        }
        event.preventDefault();
        var url = new URL(link.getAttribute('href'), window.location.href);
        url.searchParams.set('print_frame', '1');
        frame.src = url.toString();
        modal.hidden = false;
        document.body.classList.add('modal-open-lock');
    });

    if (modal) {
        modal.querySelector('[data-print-now]').addEventListener('click', function () {
            if (frame.contentWindow) {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            }
        });
        modal.querySelector('[data-print-close]').addEventListener('click', closePrintModal);
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closePrintModal();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closePrintModal();
            }
        });
    }

    var notify = document.querySelector('[data-notify]');
    if (!notify) {
        return;
    }

    var endpoint = notify.getAttribute('data-url');
    var csrf = notify.getAttribute('data-csrf');
    var toggle = notify.querySelector('.notify-toggle');
    var panel = notify.querySelector('[data-notify-panel]');
    var list = notify.querySelector('[data-notify-list]');
    var countBadge = notify.querySelector('[data-notify-count]');
    var markAll = notify.querySelector('[data-notify-mark-all]');

    function setCount(count) {
        countBadge.textContent = count;
        countBadge.classList.toggle('text-bg-danger', count > 0);
        countBadge.classList.toggle('text-bg-light', count === 0);
        markAll.hidden = count === 0;
    }

    function fetchJson(url, options) {
        return fetch(url, options || { credentials: 'same-origin' }).then(function (response) {
            var type = response.headers.get('Content-Type') || '';
            if (!response.ok || type.indexOf('application/json') === -1) {
                throw new Error('Unavailable');
            }
            return response.json();
        });
    }

    function post(fields) {
        var body = new URLSearchParams(fields);
        body.set('csrf_token', csrf);
        body.set('format', 'json');
        return fetchJson(endpoint, { method: 'POST', credentials: 'same-origin', body: body });
    }

    function renderItems(items) {
        list.textContent = '';
        if (!items.length) {
            var empty = document.createElement('div');
            empty.className = 'notify-empty';
            empty.textContent = 'No notifications yet.';
            list.appendChild(empty);
            return;
        }
        items.forEach(function (item) {
            var row = document.createElement('a');
            row.className = 'notify-item' + (item.unread ? ' is-unread' : '');
            row.href = item.url || endpoint;

            var title = document.createElement('strong');
            title.textContent = item.title;
            var message = document.createElement('span');
            message.textContent = item.message;
            var time = document.createElement('small');
            time.textContent = item.time;

            row.appendChild(title);
            row.appendChild(message);
            row.appendChild(time);

            row.addEventListener('click', function (event) {
                if (!item.unread) {
                    return;
                }
                event.preventDefault();
                var target = row.href;
                post({ read_id: item.id }).then(function (data) {
                    setCount(data.count);
                }).catch(function () {}).then(function () {
                    window.location.href = target;
                });
            });

            list.appendChild(row);
        });
    }

    function loadItems() {
        fetchJson(endpoint + '?format=json&items=1').then(function (data) {
            setCount(data.count);
            renderItems(data.items);
        }).catch(function () {
            list.textContent = '';
            var failed = document.createElement('div');
            failed.className = 'notify-empty';
            failed.textContent = 'Could not load notifications.';
            list.appendChild(failed);
        });
    }

    function refreshCount() {
        fetchJson(endpoint + '?format=json').then(function (data) {
            setCount(data.count);
            if (!panel.hidden) {
                loadItems();
            }
        }).catch(function () {});
    }

    function closePanel() {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function (event) {
        event.preventDefault();
        if (panel.hidden) {
            panel.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            loadItems();
        } else {
            closePanel();
        }
    });

    markAll.addEventListener('click', function () {
        post({ mark_all: '1' }).then(function (data) {
            setCount(data.count);
            loadItems();
        }).catch(function () {});
    });

    document.addEventListener('click', function (event) {
        if (!panel.hidden && !notify.contains(event.target)) {
            closePanel();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) {
            closePanel();
        }
    });

    setCount(parseInt(countBadge.textContent, 10) || 0);
    setInterval(function () {
        if (!document.hidden) {
            refreshCount();
        }
    }, 30000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshCount();
        }
    });
})();

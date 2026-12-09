(function () {
    'use strict';

    var STORE_KEY = 'eltnhs-form-memory';
    var MAX_AGE = 120000;
    var SKIP_TYPES = ['hidden', 'password', 'file', 'submit', 'button', 'reset', 'image'];

    function signature(form) {
        var action = new URL(form.getAttribute('action') || window.location.pathname, window.location.href).pathname;
        var hidden = Array.prototype.filter.call(form.elements, function (el) {
            return el.type === 'hidden' && el.name && el.name !== 'csrf_token';
        }).map(function (el) {
            return el.name + '=' + el.value;
        }).sort();
        return action + '|' + hidden.join('&');
    }

    function rememberForm(form) {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
            return;
        }
        var values = {};
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.disabled || SKIP_TYPES.indexOf(el.type) !== -1) {
                return;
            }
            values[el.name] = values[el.name] || [];
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (el.checked) {
                    values[el.name].push(el.value);
                }
            } else if (el.multiple) {
                Array.prototype.forEach.call(el.selectedOptions, function (option) {
                    values[el.name].push(option.value);
                });
            } else {
                values[el.name].push(el.value);
            }
        });
        try {
            sessionStorage.setItem(STORE_KEY, JSON.stringify({
                page: window.location.pathname,
                signature: signature(form),
                values: values,
                at: Date.now()
            }));
        } catch (error) {}
    }

    function pageHasError() {
        return !!document.querySelector('.main-content .alert-danger, body > .container .alert-danger, .alert-danger');
    }

    function fireChange(el) {
        if (!el.hasAttribute('onchange')) {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function restoreForm(saved) {
        var forms = Array.prototype.filter.call(document.forms, function (form) {
            return signature(form) === saved.signature;
        });
        if (!forms.length) {
            return;
        }
        var form = forms[0];
        var pending = [];
        var seen = {};

        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || SKIP_TYPES.indexOf(el.type) !== -1 || !(el.name in saved.values)) {
                return;
            }
            var values = saved.values[el.name];
            if (el.type === 'checkbox' || el.type === 'radio') {
                var checked = values.indexOf(el.value) !== -1;
                if (el.checked !== checked) {
                    el.checked = checked;
                    fireChange(el);
                }
            } else if (el.multiple) {
                Array.prototype.forEach.call(el.options, function (option) {
                    option.selected = values.indexOf(option.value) !== -1;
                });
            } else {
                var index = seen[el.name] || 0;
                seen[el.name] = index + 1;
                var value = values[index] !== undefined ? values[index] : '';
                if (el.tagName === 'SELECT') {
                    pending.push({ el: el, value: value });
                } else {
                    el.value = value;
                }
            }
        });

        var attempts = 0;
        (function applySelects() {
            pending = pending.filter(function (item) {
                var exists = Array.prototype.some.call(item.el.options, function (option) {
                    return option.value === item.value;
                });
                if (!exists) {
                    return true;
                }
                if (item.el.value !== item.value) {
                    item.el.value = item.value;
                    fireChange(item.el);
                }
                return false;
            });
            if (pending.length && attempts++ < 40) {
                setTimeout(applySelects, 150);
            }
        })();

        var parent = form.parentElement;
        while (parent) {
            if (parent.tagName === 'DETAILS') {
                parent.open = true;
            }
            parent = parent.parentElement;
        }

        setTimeout(function () {
            Array.prototype.forEach.call(form.querySelectorAll('[required]'), function (field) {
                if (!field.disabled && SKIP_TYPES.indexOf(field.type) === -1 && !field.checkValidity()) {
                    field.classList.add('is-invalid');
                    field.addEventListener('input', function () { field.classList.remove('is-invalid'); }, { once: true });
                    field.addEventListener('change', function () { field.classList.remove('is-invalid'); }, { once: true });
                }
            });
        }, 700);
    }

    function colorTextMarks(root) {
        Array.prototype.forEach.call(root.querySelectorAll('label, .form-label'), function (label) {
            if (label.querySelector('.required-mark')) {
                return;
            }
            var walker = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
            var last = null;
            while (walker.nextNode()) {
                if (walker.currentNode.nodeValue.trim() !== '') {
                    last = walker.currentNode;
                }
            }
            if (!last || !/\*\s*$/.test(last.nodeValue)) {
                return;
            }
            last.nodeValue = last.nodeValue.replace(/\s*\*\s*$/, '');
            var mark = document.createElement('span');
            mark.className = 'required-mark';
            mark.setAttribute('aria-hidden', 'true');
            mark.textContent = ' *';
            last.parentNode.insertBefore(mark, last.nextSibling);
        });
    }

    function markRequired(root) {
        Array.prototype.forEach.call(root.querySelectorAll('input[required], select[required], textarea[required]'), function (field) {
            if (field.type === 'hidden') {
                return;
            }
            var label = null;
            if (field.id) {
                label = document.querySelector('label[for="' + CSS.escape(field.id) + '"]');
            }
            if (!label) {
                label = field.closest('label');
            }
            if (!label && field.parentElement) {
                label = field.parentElement.querySelector('.form-label, label');
                if (label && label.compareDocumentPosition(field) & Node.DOCUMENT_POSITION_PRECEDING) {
                    label = null;
                }
            }
            if (!label || label.querySelector('.required-mark') || /\*\s*$/.test(label.textContent)) {
                return;
            }
            var mark = document.createElement('span');
            mark.className = 'required-mark';
            mark.setAttribute('aria-hidden', 'true');
            mark.textContent = ' *';
            label.appendChild(mark);
        });
    }

    document.addEventListener('submit', function (event) {
        if (event.target.tagName === 'FORM') {
            rememberForm(event.target);
        }
    }, true);

    var saved = null;
    try {
        saved = JSON.parse(sessionStorage.getItem(STORE_KEY) || 'null');
        sessionStorage.removeItem(STORE_KEY);
    } catch (error) {}

    colorTextMarks(document);
    markRequired(document);

    if (saved && saved.page === window.location.pathname && Date.now() - saved.at < MAX_AGE && pageHasError()) {
        restoreForm(saved);
    }
})();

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

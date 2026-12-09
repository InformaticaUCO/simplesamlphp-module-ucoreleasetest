/* ucoreleasetest admin UI. No dependencies, event delegation only (CSP: no inline handlers). */
(function () {
    'use strict';

    var doc = document;

    function all(selector, root) {
        return Array.prototype.slice.call((root || doc).querySelectorAll(selector));
    }

    function one(selector, root) {
        return (root || doc).querySelector(selector);
    }

    function app() {
        return one('.urt-app');
    }

    function show(el, on) {
        if (el) {
            el.hidden = !on;
        }
    }

    /* ---- Tabs (main and result) ---- */

    function tabsOf(tab) {
        return all('[role="tab"]', tab.closest('[role="tablist"]'));
    }

    function activateTab(tab, focus) {
        tabsOf(tab).forEach(function (other) {
            var selected = other === tab;
            other.setAttribute('aria-selected', selected ? 'true' : 'false');
            other.tabIndex = selected ? 0 : -1;
            show(doc.getElementById(other.getAttribute('aria-controls')), selected);
        });
        if (focus) {
            tab.focus();
        }
    }

    function onTabKey(event, tab) {
        var tabs = tabsOf(tab);
        var index = tabs.indexOf(tab);
        var next = {
            ArrowRight: tabs[(index + 1) % tabs.length],
            ArrowLeft: tabs[(index - 1 + tabs.length) % tabs.length],
            Home: tabs[0],
            End: tabs[tabs.length - 1]
        }[event.key];
        if (next) {
            event.preventDefault();
            activateTab(next, true);
        }
    }

    /* ---- SP context ---- */

    function filterSpOptions(input) {
        var terms = input.value.toLowerCase().split(/\s+/).filter(Boolean);
        all('.urt-sp-opt', input.closest('.urt-sp')).forEach(function (option) {
            var text = option.textContent.toLowerCase();
            show(option.parentNode, terms.every(function (term) {
                return text.indexOf(term) !== -1;
            }));
        });
    }

    function closeSp() {
        all('.urt-sp[open]').forEach(function (picker) {
            picker.removeAttribute('open');
        });
    }

    /* ---- Rules: chips, instant search, counters ---- */

    function pressed(group) {
        var chip = one('[' + group + '][aria-pressed="true"]');
        return chip ? chip.getAttribute(group) : '';
    }

    function applyRules() {
        var cards = all('.urt-card');
        var origin = pressed('data-urt-origin');
        var flag = pressed('data-urt-flag');
        var search = one('#urt-q');
        var terms = (search ? search.value : '').toLowerCase().split(/\s+/).filter(Boolean);
        var shown = 0;

        cards.forEach(function (card) {
            var flags = (card.getAttribute('data-urt-flags') || '').split(' ');
            var text = card.textContent.toLowerCase();
            var on = (origin === '' || card.getAttribute('data-urt-card-origin') === origin)
                && (flag === '' || flags.indexOf(flag) !== -1)
                && terms.every(function (term) {
                    return text.indexOf(term) !== -1;
                });
            show(card, on);
            shown += on ? 1 : 0;
        });

        all('[data-urt-origin], [data-urt-flag]').forEach(function (chip) {
            var byOrigin = chip.getAttribute('data-urt-origin');
            var byFlag = chip.getAttribute('data-urt-flag');
            var count = cards.filter(function (card) {
                if (byOrigin !== null) {
                    return byOrigin === '' || card.getAttribute('data-urt-card-origin') === byOrigin;
                }
                return (card.getAttribute('data-urt-flags') || '').split(' ').indexOf(byFlag) !== -1;
            }).length;
            var counter = one('.urt-count', chip);
            if (counter) {
                counter.textContent = count;
            }
            if (count === 0) {
                chip.setAttribute('data-urt-zero', '');
            } else {
                chip.removeAttribute('data-urt-zero');
            }
        });

        all('[data-urt-bind="rules-shown"]').forEach(function (el) {
            el.textContent = shown + '/' + cards.length;
        });
        show(one('#urt-rules-empty'), shown === 0);
    }

    /* Keeps the toolbar's hidden state in step with the chips, so Enter in the search box submits them. */
    function syncHidden(chip, name, value) {
        var form = chip.closest('form');
        var input = form && one('input[type="hidden"][name="' + name + '"]', form);
        if (!form) {
            return;
        }
        if (value === '') {
            if (input) {
                input.parentNode.removeChild(input);
            }
            return;
        }
        if (!input) {
            input = doc.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.insertBefore(input, form.firstChild);
        }
        input.value = value;
    }

    function pressChip(chip, group, toggle) {
        var was = chip.getAttribute('aria-pressed') === 'true';
        all('[' + group + ']').forEach(function (other) {
            other.setAttribute('aria-pressed', 'false');
        });
        chip.setAttribute('aria-pressed', toggle && was ? 'false' : 'true');
        syncHidden(chip, group.replace('data-urt-', ''), toggle && was ? '' : chip.getAttribute(group));
        applyRules();
    }

    /* ---- Attribute rows ---- */

    function fit(textarea) {
        textarea.rows = Math.max(1, textarea.value.split('\n').length);
    }

    function renumber(list) {
        var prefix = list.getAttribute('data-urt-rows');
        all('.urt-row', list).forEach(function (row, index) {
            var name = one('[data-urt-name]', row);
            var values = one('[data-urt-values]', row);
            name.id = prefix + '-' + index + '-name';
            name.name = 'attributes[' + index + '][name]';
            values.id = prefix + '-' + index + '-values';
            values.name = 'attributes[' + index + '][values]';
        });
    }

    function clearRow(row) {
        one('[data-urt-name]', row).value = '';
        one('[data-urt-values]', row).value = '';
        fit(one('[data-urt-values]', row));
    }

    function addRow(list) {
        var row = one('.urt-row', list).cloneNode(true);
        clearRow(row);
        list.appendChild(row);
        renumber(list);
        return row;
    }

    function fillRows(list, attributes) {
        var names = Object.keys(attributes);
        var rows = all('.urt-row', list);
        while (rows.length < Math.max(1, names.length)) {
            rows.push(addRow(list));
        }
        rows.forEach(function (row, index) {
            if (index >= Math.max(1, names.length)) {
                row.parentNode.removeChild(row);
            } else if (index < names.length) {
                one('[data-urt-name]', row).value = names[index];
                one('[data-urt-values]', row).value = attributes[names[index]].join('\n');
                fit(one('[data-urt-values]', row));
            } else {
                clearRow(row);
            }
        });
        renumber(list);
    }

    function stale(from) {
        var sim = from.closest('.urt-sim');
        var result = sim && one('.urt-result', sim);
        if (result) {
            result.setAttribute('data-urt-stale', '');
        }
    }

    /*
     * JSON of string lists, or flat YAML of plain words: "name: [a, b]", "name: a" or "name:" followed by "- a" lines.
     * Anything else returns null, so the form posts it to the server parser.
     */
    function parseAttributes(text) {
        var out = {};
        var bare = [];
        var current = null;
        var ok = true;
        var parsed;

        /* No quotes, comments, flow or YAML indicators, nor values YAML would type as bool, null or number. */
        function word(value) {
            value = value.trim();
            if (!/^[^\s\-?:,\[\]{}#&*!|>'"%@`]/.test(value)
                || /["'{}\[\],]|: | #|:$/.test(value)
                || /^(true|false|null|yes|no|on|off|y|n|~)$/i.test(value)
                || /^[-+.]?\d/.test(value)) {
                ok = false;
            }
            return value;
        }

        try {
            parsed = JSON.parse(text);
        } catch (e) {
            text.split('\n').forEach(function (line) {
                var item = line.match(/^\s*-\s+(.*)$/);
                var pair = line.match(/^([^\s:]+):(?:\s+(.*))?$/);
                var value;
                if (!ok || line.trim() === '') {
                    return;
                }
                if (item && current !== null) {
                    out[current].push(word(item[1]));
                } else if (pair && !Object.prototype.hasOwnProperty.call(out, word(pair[1]))) {
                    current = pair[1];
                    value = (pair[2] || '').trim();
                    if (value === '') {
                        bare.push(current);
                        out[current] = [];
                    } else if (/^\[.*\]$/.test(value)) {
                        value = value.slice(1, -1).trim();
                        out[current] = value === '' ? [] : value.split(',').map(word);
                    } else {
                        out[current] = [word(value)];
                    }
                } else {
                    ok = false;
                }
            });
            if (bare.some(function (name) {
                return out[name].length === 0;
            })) {
                ok = false;
            }
            return ok && Object.keys(out).length > 0 ? out : null;
        }

        if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
            return null;
        }
        Object.keys(parsed).forEach(function (name) {
            if (!Array.isArray(parsed[name]) || parsed[name].some(function (value) {
                return typeof value !== 'string';
            })) {
                ok = false;
            }
            out[name] = parsed[name];
        });
        return ok ? out : null;
    }

    /* The rows no longer are the picked user's. */
    function unpickFixture(form) {
        all('[data-urt-fixtures]', form).forEach(function (select) {
            select.value = '';
        });
    }

    function fillFromFixture(select) {
        var option = select.options[select.selectedIndex];
        if (option && option.hasAttribute('data-urt-fixture')) {
            fillRows(one('[data-urt-rows]', select.closest('form')), JSON.parse(option.getAttribute('data-urt-fixture')));
        }
    }

    /* False when the text is left to the server's fill=paste. */
    function pasteFill(button) {
        var form = button.closest('form');
        var attributes = parseAttributes(one('[data-urt-paste]', form).value);
        if (attributes === null) {
            return false;
        }
        fillRows(one('[data-urt-rows]', form), attributes);
        show(one('[data-urt-paste-error]', form), false);
        unpickFixture(form);
        button.closest('details').removeAttribute('open');
        stale(button);
        return true;
    }

    /* ---- Trace ---- */

    function traceMode(button) {
        var panel = button.closest('[data-urt-tracebox]');
        all('[data-urt-trace-mode]', panel).forEach(function (other) {
            other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
        });
        one('.urt-trace', panel).classList.toggle('urt-trace--all', button.getAttribute('data-urt-trace-mode') === 'all');
    }

    function gotoStep(link) {
        var scope = link.closest('[data-urt-result]');
        var step = one('[data-urt-step-id="' + link.getAttribute('data-urt-step') + '"]', scope);
        var tab = one('[role="tab"][data-urt-tab="trace"]', scope);
        if (!step) {
            return;
        }
        if (tab) {
            activateTab(tab, false);
        }
        if (step.hasAttribute('data-urt-quiet')) {
            traceMode(one('[data-urt-trace-mode="all"]', scope));
        }
        all('.urt-step--hit', scope).forEach(function (other) {
            other.classList.remove('urt-step--hit');
        });
        step.classList.add('urt-step--hit');
        step.scrollIntoView({block: 'center'});
    }

    function diffFilter(button) {
        var scope = button.closest('[data-urt-result]');
        var kind = button.getAttribute('data-urt-diff-filter');
        var tab = one('[role="tab"][data-urt-tab="released"]', scope);
        all('[data-urt-diff-filter]', scope).forEach(function (other) {
            other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
        });
        all('.urt-diff, .urt-diff-group', doc.getElementById(tab.getAttribute('aria-controls'))).forEach(function (row) {
            show(row, kind === '' || row.classList.contains('urt-diff--' + kind));
        });
        activateTab(tab, false);
    }

    function showSkipped(button) {
        var scope = button.closest('[data-urt-result]');
        var steps = all('[data-urt-skipped]', scope);
        activateTab(one('[role="tab"][data-urt-tab="trace"]', scope), false);
        traceMode(one('[data-urt-trace-mode="all"]', scope));
        all('.urt-step--hit', scope).forEach(function (other) {
            other.classList.remove('urt-step--hit');
        });
        steps.forEach(function (step) {
            step.classList.add('urt-step--hit');
        });
        if (steps.length) {
            steps[0].scrollIntoView({block: 'center'});
        }
    }

    /* ---- Wiring ---- */

    doc.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target : event.target.parentNode;
        var el;

        if (!target || !target.closest) {
            return;
        }
        if (!target.closest('.urt-sp')) {
            closeSp();
        }
        if ((el = target.closest('.urt-app [role="tab"]'))) {
            event.preventDefault();
            activateTab(el, false);
        } else if ((el = target.closest('[data-urt-origin]'))) {
            event.preventDefault();
            pressChip(el, 'data-urt-origin', false);
        } else if ((el = target.closest('[data-urt-flag]'))) {
            event.preventDefault();
            pressChip(el, 'data-urt-flag', true);
        } else if ((el = target.closest('[data-urt-add-row]'))) {
            one('[data-urt-name]', addRow(one('[data-urt-rows]', el.closest('form')))).focus();
            stale(el);
        } else if ((el = target.closest('[data-urt-remove-row]'))) {
            var list = el.closest('[data-urt-rows]');
            stale(el);
            unpickFixture(el.closest('form'));
            if (all('.urt-row', list).length > 1) {
                list.removeChild(el.closest('.urt-row'));
                renumber(list);
            } else {
                clearRow(el.closest('.urt-row'));
            }
        } else if ((el = target.closest('[data-urt-paste-fill]'))) {
            if (pasteFill(el)) {
                event.preventDefault();
            }
        } else if ((el = target.closest('[data-urt-diff-filter]'))) {
            diffFilter(el);
        } else if ((el = target.closest('[data-urt-show-skipped]'))) {
            showSkipped(el);
        } else if ((el = target.closest('[data-urt-trace-mode]'))) {
            traceMode(el);
        } else if ((el = target.closest('[data-urt-step]'))) {
            event.preventDefault();
            gotoStep(el);
        }
    });

    doc.addEventListener('input', function (event) {
        var target = event.target;
        if (!target.closest) {
            return;
        }
        if (target.id === 'urt-q') {
            applyRules();
        } else if (target.classList.contains('urt-sp-search')) {
            filterSpOptions(target);
        } else if (target.hasAttribute('data-urt-fixtures')) {
            fillFromFixture(target);
            stale(target);
        } else if (target.closest('.urt-sim form')) {
            if (target.hasAttribute('data-urt-values')) {
                fit(target);
            }
            if (target.closest('[data-urt-rows]')) {
                unpickFixture(target.closest('form'));
            }
            stale(target);
        }
    });

    doc.addEventListener('keydown', function (event) {
        var target = event.target;
        if (!target.closest) {
            return;
        }
        if (target.getAttribute('role') === 'tab' && target.closest('.urt-app')) {
            onTabKey(event, target);
        } else if (event.key === 'Escape' && target.closest('.urt-sp')) {
            closeSp();
            one('.urt-sp-current').focus();
        }
    });

    doc.addEventListener('toggle', function (event) {
        if (event.target.classList && event.target.classList.contains('urt-sp') && event.target.open) {
            one('.urt-sp-search', event.target).focus();
        }
    }, true);

    /* Runs once per rendered root, also when a host re-renders the markup. */
    function init() {
        var root = app();

        if (!root || root.classList.contains('urt-js')) {
            return;
        }
        root.classList.add('urt-js');

        all('[role="tablist"]', root).forEach(function (list) {
            all('[role="tab"]', list).forEach(function (tab) {
                tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1;
            });
        });
        all('[data-urt-rows]', root).forEach(function (list) {
            var picker = one('[data-urt-fixtures]', list.closest('form'));
            var empty = all('[data-urt-name]', list).every(function (input) {
                return input.value === '';
            });
            if (picker && empty) {
                fillFromFixture(picker);
            }
            all('.urt-row', list).slice(1).forEach(function (row) {
                if (one('[data-urt-name]', row).value === '' && one('[data-urt-values]', row).value === '') {
                    list.removeChild(row);
                }
            });
            renumber(list);
            all('[data-urt-values]', list).forEach(fit);
        });
        applyRules();
        all('.urt-result', root).forEach(function (result) {
            result.removeAttribute('data-urt-stale');
        });

    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    if (window.MutationObserver) {
        new MutationObserver(init).observe(doc.documentElement, {childList: true, subtree: true});
    }
}());

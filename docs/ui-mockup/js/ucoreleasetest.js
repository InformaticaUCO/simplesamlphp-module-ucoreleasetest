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

    function gotoTab(name) {
        var tab = doc.getElementById('urt-tab-' + name);
        if (tab) {
            activateTab(tab, false);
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

    function currentSp() {
        return app().getAttribute('data-urt-sp') || '';
    }

    function setSp(option) {
        var root = app();
        var id = option.getAttribute('data-urt-sp-id') || '';
        root.setAttribute('data-urt-sp', id);
        all('.urt-sp-opt', root).forEach(function (other) {
            if (other === option) {
                other.setAttribute('aria-current', 'true');
            } else {
                other.removeAttribute('aria-current');
            }
        });
        all('[data-urt-bind="sp-name"]', root).forEach(function (el) {
            el.textContent = one('.urt-sp-name', option).textContent;
        });
        all('[data-urt-bind="sp-entity"]', root).forEach(function (el) {
            el.textContent = one('.urt-sp-entity', option).textContent;
        });
        all('[data-urt-demo-sp]').forEach(function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-urt-demo-sp') === id ? 'true' : 'false');
        });
        applySp();
        all('.urt-result', root).forEach(function (result) {
            result.setAttribute('data-urt-stale', '');
        });
    }

    function applySp() {
        var sp = currentSp();
        all('[data-urt-sp-only]').forEach(function (el) {
            var wanted = el.getAttribute('data-urt-sp-only').split(' ');
            var on = wanted.indexOf(sp || 'none') !== -1 || (sp !== '' && wanted.indexOf('*') !== -1);
            if (on) {
                el.removeAttribute('data-urt-off');
            } else {
                el.setAttribute('data-urt-off', 'sp');
            }
        });
        applyRules();
    }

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
        var cards = all('.urt-card').filter(function (card) {
            return !card.hasAttribute('data-urt-off');
        });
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

        all('[data-urt-bind="rules-total"]').forEach(function (el) {
            el.textContent = cards.length;
        });
        all('[data-urt-bind="rules-shown"]').forEach(function (el) {
            el.textContent = shown + '/' + cards.length;
        });
        show(one('#urt-rules-empty'), shown === 0);
    }

    function pressChip(chip, group, toggle) {
        var was = chip.getAttribute('aria-pressed') === 'true';
        all('[' + group + ']').forEach(function (other) {
            other.setAttribute('aria-pressed', 'false');
        });
        chip.setAttribute('aria-pressed', toggle && was ? 'false' : 'true');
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

    /* Accepts JSON or the flat YAML shape "name: [a, b]", "name: a" or "name:" followed by "- a" lines. */
    function parseAttributes(text) {
        var out = {};
        var current = null;
        var parsed;

        function clean(value) {
            return value.trim().replace(/^(["'])(.*)\1$/, '$2');
        }

        try {
            parsed = JSON.parse(text);
        } catch (e) {
            parsed = null;
            text.split('\n').forEach(function (line) {
                var item = line.match(/^\s*-\s+(.*)$/);
                var pair = line.match(/^(\S.*?):(?:\s+(.*))?$/);
                if (line.trim() === '' || /^\s*#/.test(line)) {
                    return;
                }
                if (item && current !== null) {
                    out[current].push(clean(item[1]));
                } else if (pair) {
                    current = clean(pair[1]);
                    var value = (pair[2] || '').trim();
                    if (value === '') {
                        out[current] = [];
                    } else if (/^\[.*\]$/.test(value)) {
                        out[current] = value.slice(1, -1).split(',').map(clean).filter(Boolean);
                    } else {
                        out[current] = [clean(value)];
                    }
                } else {
                    throw new Error('shape');
                }
            });
            if (Object.keys(out).length === 0) {
                throw new Error('shape');
            }
            return out;
        }

        if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
            throw new Error('shape');
        }
        Object.keys(parsed).forEach(function (name) {
            out[name] = (Array.isArray(parsed[name]) ? parsed[name] : [parsed[name]]).map(String);
        });
        return out;
    }

    function useFixture(chip) {
        var form = chip.closest('form');
        all('[data-urt-fixture]', form).forEach(function (other) {
            other.setAttribute('aria-pressed', other === chip ? 'true' : 'false');
        });
        fillRows(one('[data-urt-rows]', form), JSON.parse(chip.getAttribute('data-urt-fixture')));
        if (chip.hasAttribute('data-urt-demo-state')) {
            app().setAttribute('data-urt-demo', chip.getAttribute('data-urt-demo-state'));
        }
        stale(chip);
    }

    function pasteFill(button) {
        var form = button.closest('form');
        var box = one('[data-urt-paste]', form);
        var error = one('[data-urt-paste-error]', form);
        try {
            fillRows(one('[data-urt-rows]', form), parseAttributes(box.value));
            show(error, false);
            all('[data-urt-fixture]', form).forEach(function (chip) {
                chip.setAttribute('aria-pressed', 'false');
            });
            button.closest('details').removeAttribute('open');
            stale(button);
        } catch (e) {
            show(error, true);
        }
    }

    /* ---- Results (static in the mockup; the server renders one of them) ---- */

    function showResult(state) {
        var result = one('#urt-sim-result');
        if (!result) {
            return;
        }
        all('[data-urt-result]', result).forEach(function (panel) {
            show(panel, panel.getAttribute('data-urt-result') === state);
        });
        result.removeAttribute('data-urt-stale');
        all('[data-urt-demo-result]').forEach(function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-urt-demo-result') === state ? 'true' : 'false');
        });
    }

    function simulate() {
        var unbuilt = (app().getAttribute('data-urt-unbuilt') || '').split(' ');
        showResult(unbuilt.indexOf(currentSp()) !== -1 ? 'unbuilt' : (app().getAttribute('data-urt-demo') || 'allowed'));
    }

    function showFilterResult(key) {
        var result = one('#urt-filter-result');
        var panels = all('[data-urt-fresult]', result);
        var found = panels.some(function (panel) {
            return panel.getAttribute('data-urt-fresult') === key;
        });
        panels.forEach(function (panel) {
            show(panel, panel.getAttribute('data-urt-fresult') === (found ? key : 'empty'));
        });
        result.removeAttribute('data-urt-stale');
    }

    function testFilter(id) {
        var select = one('#urt-filter');
        gotoTab('filter');
        if (select) {
            select.value = id;
        }
        showFilterResult(select && select.value === String(id) ? 'empty' : id);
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

    /* ---- Mockup-only state switcher ---- */

    function demo(button) {
        var sp = button.getAttribute('data-urt-demo-sp');
        var state = button.getAttribute('data-urt-demo-result');
        if (sp !== null) {
            gotoTab('rules');
            setSp(one('.urt-sp-opt[data-urt-sp-id="' + sp + '"]'));
        }
        if (state !== null) {
            if (currentSp() === '' || state === 'unbuilt' || currentSp() === 'biblioteca') {
                setSp(one('.urt-sp-opt[data-urt-sp-id="' + (state === 'unbuilt' ? 'biblioteca' : 'nominas') + '"]'));
            }
            gotoTab('sim');
            var chip = one('#urt-panel-sim [data-urt-demo-state="' + state + '"]');
            if (chip) {
                useFixture(chip);
            }
            showResult(state);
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
        if ((el = target.closest('.urt-demo button'))) {
            demo(el);
        } else if ((el = target.closest('.urt-app [role="tab"]'))) {
            event.preventDefault();
            activateTab(el, false);
        } else if ((el = target.closest('.urt-sp-opt'))) {
            event.preventDefault();
            setSp(el);
            closeSp();
        } else if ((el = target.closest('[data-urt-open-sp]'))) {
            event.preventDefault();
            one('.urt-sp').setAttribute('open', 'open');
            one('.urt-sp-search').focus();
        } else if ((el = target.closest('[data-urt-origin]'))) {
            pressChip(el, 'data-urt-origin', false);
        } else if ((el = target.closest('[data-urt-flag]'))) {
            pressChip(el, 'data-urt-flag', true);
        } else if ((el = target.closest('[data-urt-test]'))) {
            event.preventDefault();
            testFilter(el.getAttribute('data-urt-test'));
        } else if ((el = target.closest('[data-urt-add-row]'))) {
            one('[data-urt-name]', addRow(one('[data-urt-rows]', el.closest('form')))).focus();
            stale(el);
        } else if ((el = target.closest('[data-urt-remove-row]'))) {
            var list = el.closest('[data-urt-rows]');
            stale(el);
            if (all('.urt-row', list).length > 1) {
                list.removeChild(el.closest('.urt-row'));
                renumber(list);
            } else {
                clearRow(el.closest('.urt-row'));
            }
        } else if ((el = target.closest('[data-urt-fixture]'))) {
            useFixture(el);
        } else if ((el = target.closest('[data-urt-paste-fill]'))) {
            pasteFill(el);
        } else if ((el = target.closest('[data-urt-diff-filter]'))) {
            diffFilter(el);
        } else if ((el = target.closest('[data-urt-show-skipped]'))) {
            showSkipped(el);
        } else if ((el = target.closest('[data-urt-trace-mode]'))) {
            traceMode(el);
        } else if ((el = target.closest('[data-urt-step]'))) {
            event.preventDefault();
            gotoStep(el);
        } else if ((el = target.closest('[data-urt-goto]'))) {
            event.preventDefault();
            gotoTab(el.getAttribute('data-urt-goto'));
            var card = one(el.getAttribute('href'));
            if (card) {
                card.scrollIntoView({block: 'center'});
            }
        }
    });

    doc.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.closest || !form.closest('.urt-app')) {
            return;
        }
        event.preventDefault();
        if (form.id === 'urt-sim-form') {
            simulate();
        } else if (form.id === 'urt-filter-form') {
            showFilterResult(one('#urt-filter').value);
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
        } else if (target.closest('.urt-sim form')) {
            if (target.hasAttribute('data-urt-values')) {
                fit(target);
            }
            stale(target);
        }
    });

    doc.addEventListener('change', function (event) {
        if (event.target.id === 'urt-filter') {
            showFilterResult('empty');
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
        var initial;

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
            var chip = one('[data-urt-fixture][aria-pressed="true"]', list.closest('form'));
            var empty = all('[data-urt-name]', list).every(function (input) {
                return input.value === '';
            });
            if (chip && empty) {
                fillRows(list, JSON.parse(chip.getAttribute('data-urt-fixture')));
            }
            all('[data-urt-values]', list).forEach(fit);
        });
        all('select[data-urt-value]', root).forEach(function (select) {
            select.value = select.getAttribute('data-urt-value');
        });
        applySp();
        all('.urt-result', root).forEach(function (result) {
            result.removeAttribute('data-urt-stale');
        });

        initial = one('[data-urt-initial]');
        if (initial) {
            demo(initial);
        }
        if (root.hasAttribute('data-urt-start-tab')) {
            gotoTab(root.getAttribute('data-urt-start-tab'));
        }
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

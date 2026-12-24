'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const CSS = fs.readFileSync(path.join(__dirname, '../../assets/priority-icons.css'), 'utf8');
const SCRIPT = fs.readFileSync(path.join(__dirname, '../../assets/priority-icons.js'), 'utf8');

const entry = (name, level, color, textColor = '#000') => ({ name, level, color, textColor });
const CONFIG = {
    priorities: [
        entry('Emergency', 'emergency', '#dc3545'),
        entry('High', 'high', '#fd7e14'),
        entry('Normal', 'normal', '#ffc107'),
        entry('Low', 'low', '#28a745'),
    ],
    priorityColumns: [5],
    priorityLabel: 'Priority',
    iconStyle: 'circle',
    showTooltip: true,
    debug: false,
};

/** Load the script into a page and wait until it has initialized. */
const load = async (body, config = CONFIG, head = '') => {
    const dom = new JSDOM(
        `<!DOCTYPE html><html><head>${head}<script>window.PriorityIconsConfig=${JSON.stringify(config)};</script>` +
            `<script>${SCRIPT}</script></head><body><div id="pjax-container">${body}</div></body></html>`,
        { runScripts: 'dangerously' }
    );
    if (dom.window.document.readyState === 'loading') {
        await new Promise((resolve) => dom.window.document.addEventListener('DOMContentLoaded', resolve));
    }
    return dom.window.document;
};

const settle = () => new Promise((resolve) => setTimeout(resolve, 200));

const queue = (rows, { checkbox = true } = {}) => `
    <table class="list queue tickets">
        <thead><tr>${checkbox ? '<th></th>' : ''}
            <th data-id="4">Subject</th><th data-id="8">From</th><th data-id="5">Priority</th>
        </tr></thead>
        <tbody>${rows
            .map(
                ([subject, from, priority]) =>
                    `<tr>${checkbox ? '<td><input type="checkbox"></td>' : ''}` +
                    `<td><a href="#"><span class="truncate">${subject}</span></a></td><td>${from}</td>` +
                    `<td style="background-color:#fee"><div style="background-color:#fee">${priority}</div></td></tr>`
            )
            .join('')}</tbody>
        <tfoot><tr>${'<td>High</td>'.repeat(checkbox ? 4 : 3)}</tr></tfoot>
    </table>`;

const icons = (doc) => [...doc.querySelectorAll('.priority-wrapper')].map((el) => el.dataset.priorityIcon);

for (const checkbox of [true, false]) {
    test(`queue: replaces the priority column only (checkbox column: ${checkbox})`, async () => {
        const doc = await load(queue([['Emergency', 'High', 'Low'], ['Printer', 'Jane', 'Emergency']], { checkbox }));

        assert.deepEqual(icons(doc), ['Low', 'Emergency']);
        const cells = doc.querySelector('tbody tr').cells;
        assert.equal(cells[cells.length - 3].querySelector('.truncate').innerHTML, 'Emergency');
        assert.equal(cells[cells.length - 2].innerHTML, 'High');
        assert.deepEqual(
            [...doc.querySelectorAll('[data-priority-cell]')].map((td) => td.cellIndex),
            [cells.length - 1, cells.length - 1]
        );
    });
}

test('queue: stays text when no column shows the priority', async () => {
    const doc = await load(queue([['Emergency', 'High', 'Low']]), { ...CONFIG, priorityColumns: [] });
    assert.deepEqual(icons(doc), []);
});

test('ticket view: replaces the priority field, editable or not', async () => {
    for (const value of ['<a class="inline-edit" href="#"><span id="field_22">High</span></a>', 'High']) {
        const doc = await load(`
            <table class="ticket_info"><tr><td><table>
                <tr><th>Status:</th><td>Normal</td></tr>
                <tr><th>Priority reason:</th><td>Normal</td></tr>
                <tr><td>Priority:</td><td>Normal</td></tr>
                <tr><th>Priority:</th><td>${value}</td></tr>
            </table></td></tr></table>
            <table class="ticket_info custom-data"><tr><th>Priority:</th><td>Low</td></tr></table>`);
        assert.deepEqual(icons(doc), ['High']);
    }
});

test('ticket view: follows an inline edit', async () => {
    const doc = await load(
        '<table class="ticket_info"><tr><th>Priority:</th><td><span id="field_22">High</span></td></tr></table>'
    );
    doc.getElementById('field_22').innerHTML = 'Low';
    await settle();
    assert.deepEqual(icons(doc), ['Low']);
    assert.equal(doc.querySelector('td').style.getPropertyValue('--priority-color'), '#28a745');
});

test('ticket preview: replaces the priority in the ticket state only', async () => {
    const doc = await load('');
    const popup = doc.createElement('div');
    popup.innerHTML = `<div id="ticket-preview_container"><div id="preview">
        <table class="ticket_info">
            <tr><th>Ticket State:</th><td><span>High</span> &mdash; <span>Emergency</span></td></tr>
            <tr><th>Created:</th><td><span>x</span><span>Low</span></td></tr>
        </table>
        <table class="ticket_info"><tr><th>Priority:</th><td><span>a</span><span>Low</span></td></tr></table>
    </div></div>`;
    doc.body.appendChild(popup);
    await settle();
    assert.deepEqual(icons(doc), ['Emergency']);
});

test('dynamic content: a queue loaded later gets icons once', async () => {
    for (const iconStyle of ['circle', 'dot', 'badge']) {
        const doc = await load('', { ...CONFIG, iconStyle });
        doc.getElementById('pjax-container').innerHTML = queue([['Low', 'x', 'Normal']]);
        await settle();
        assert.deepEqual(icons(doc), ['Normal']);
        doc.body.appendChild(doc.createElement('p'));
        await settle();
        assert.deepEqual(icons(doc), ['Normal']);
        assert.equal(doc.querySelectorAll('[data-priority-cell]').length, 1);
    }
});

test('editors, dropdowns and other text stay unchanged', async () => {
    const body = `
        <p>Normal</p>
        <select><option value="1">Low</option><option value="2" selected>Normal</option></select>
        <div class="redactor-in" contenteditable="true"><p>Hello</p><p>High</p></div>`;
    const doc = await load(body);
    const before = doc.getElementById('pjax-container').innerHTML;
    doc.querySelector('.redactor-in').insertAdjacentHTML('beforeend', '<p>Normal</p>');
    await settle();
    assert.deepEqual(icons(doc), []);
    assert.equal(doc.getElementById('pjax-container').innerHTML, before.replace('<p>High</p>', '<p>High</p><p>Normal</p>'));
});

test('icon: has the configured colors', async () => {
    const doc = await load(queue([['x', 'y', 'High']]));
    const { style } = doc.querySelector('.priority-icon');
    assert.equal(style.getPropertyValue('--priority-color'), '#fd7e14');
    assert.equal(style.getPropertyValue('--priority-text-color'), '#000');
});

test('ticket view and lists: use the translated label', async () => {
    const config = {
        ...CONFIG,
        priorities: [entry('Hoch', 'high', '#fd7e14')],
        priorityLabel: 'Priorität',
    };
    const doc = await load(
        '<table class="ticket_info"><tr><th>Priorität:</th><td>Hoch</td></tr></table>' +
            '<table class="list"><thead><tr><th>Priorität</th></tr></thead><tbody><tr><td>Hoch</td></tr></tbody></table>',
        config
    );
    assert.deepEqual(icons(doc), ['Hoch', 'Hoch']);
});

test('ticket view: removes the tint when the new priority has no icon', async () => {
    const doc = await load(
        '<table class="ticket_info"><tr><th>Priority:</th><td><span id="field_22">High</span></td></tr></table>'
    );
    doc.getElementById('field_22').innerHTML = 'Urgent';
    await settle();
    const td = doc.querySelector('td');
    assert.equal(td.hasAttribute('data-priority-cell'), false);
    assert.equal(td.style.getPropertyValue('--priority-color'), '');
});

test('admin lists: replaces the column with the priority heading', async () => {
    const doc = await load(`
        <table class="list">
            <thead>
                <tr><td colspan="3">Sort</td></tr>
                <tr><th></th><th>Topic</th><th><a href="#">Priority</a></th></tr>
            </thead>
            <tbody><tr><td></td><td>High</td><td>Low</td></tr></tbody>
        </table>
        <table class="list">
            <thead><tr><th data-id="5">Task</th></tr></thead>
            <tbody><tr><td>High</td></tr></tbody>
        </table>
        <table><thead><tr><th>Priority</th></tr></thead><tbody><tr><td>High</td></tr></tbody></table>`);
    assert.deepEqual(icons(doc), ['Low']);
});

test('lists without a header do not stop the scan', async () => {
    const doc = await load(
        '<table class="list"><tbody><tr><td>x</td></tr></tbody></table>' + queue([['x', 'y', 'Normal']])
    );
    assert.deepEqual(icons(doc), ['Normal']);
});

test('PJAX: scans again when the navigation ends', async () => {
    const stub = '<script>window.jQuery=()=>({on:(name,handler)=>{window.handlers={[name]:handler}}});</script>';
    const doc = await load(queue([['x', 'y', 'Urgent']]), CONFIG, stub);
    // Changing the text of an existing node does not trigger the observer
    doc.querySelector('td div').firstChild.data = 'High';
    await settle();
    assert.deepEqual(icons(doc), []);
    doc.defaultView.handlers['pjax:end']();
    await settle();
    assert.deepEqual(icons(doc), ['High']);
});

test('names from osTicket: any text works, only the exact name matches', async () => {
    const names = ['Urgent (24/7)', 'A', 'constructor', 'Needs an answer today', '1'];
    const config = { ...CONFIG, priorities: names.map((name) => entry(name, 'high', '#fd7e14')) };
    const doc = await load(queue([...names, 'toString', 'High', 'urgent (24/7)'].map((name) => ['x', 'y', name])), config);
    assert.deepEqual(icons(doc), names);
});

test('without a configuration the page stays unchanged', async () => {
    const doc = await load(queue([['x', 'y', 'High']]), null);
    assert.deepEqual(icons(doc), []);
});

test('icon style: circle and dot show a mark, the badge shows the name', async () => {
    for (const [iconStyle, text] of [['circle', ''], ['dot', ''], ['badge', 'High']]) {
        const doc = await load(queue([['x', 'y', 'High']]), { ...CONFIG, iconStyle });
        const icon = doc.querySelector('.priority-icon');
        assert.ok(icon.classList.contains(`priority-icon--${iconStyle}`));
        assert.equal(icon.textContent, text);
    }
});

test('tooltip: follows the setting, the badge needs none', async () => {
    const tooltip = async (settings) => {
        const doc = await load(queue([['x', 'y', 'High']]), { ...CONFIG, ...settings });
        const icon = doc.querySelector('.priority-icon');
        assert.equal(icon.hasAttribute('title'), false);
        return icon.dataset.tooltip;
    };
    assert.equal(await tooltip({}), 'High');
    assert.equal(await tooltip({ iconStyle: 'dot' }), 'High');
    assert.equal(await tooltip({ showTooltip: false }), undefined);
    assert.equal(await tooltip({ iconStyle: 'badge' }), undefined);
});

const levels = (doc) => [...doc.querySelectorAll('.priority-icon')];
const allLevels = queue(['Emergency', 'High', 'Normal', 'Low'].map((name) => ['x', 'y', name]));

test('screen readers: get the name once', async () => {
    for (const iconStyle of ['circle', 'dot']) {
        const doc = await load(queue([['x', 'y', 'High']]), { ...CONFIG, iconStyle });
        const icon = doc.querySelector('.priority-icon');
        assert.equal(icon.getAttribute('role'), 'img');
        assert.equal(icon.getAttribute('aria-label'), 'High');
        assert.equal(doc.querySelector('.priority-wrapper').textContent, '');
    }

    const doc = await load(queue([['x', 'y', 'High']]), { ...CONFIG, iconStyle: 'badge' });
    const icon = doc.querySelector('.priority-icon');
    assert.equal(icon.hasAttribute('role'), false);
    assert.equal(icon.hasAttribute('aria-label'), false);
    assert.equal(doc.querySelector('.priority-wrapper').textContent, 'High');
});

test('icon: carries the level in every style', async () => {
    for (const iconStyle of ['circle', 'dot', 'badge']) {
        const doc = await load(allLevels, { ...CONFIG, iconStyle });
        assert.deepEqual(
            levels(doc).map((icon) => icon.className.match(/priority-(emergency|high|normal|low)$/)?.[1]),
            ['emergency', 'high', 'normal', 'low']
        );
    }
});

test('circle: every level has its own symbol, hidden from screen readers', async () => {
    const symbols = levels(await load(allLevels)).map((icon) => icon.querySelector('svg'));
    for (const svg of symbols) {
        assert.equal(svg.namespaceURI, 'http://www.w3.org/2000/svg');
        assert.equal(svg.getAttribute('aria-hidden'), 'true');
    }
    assert.deepEqual(
        symbols.map((svg) => svg.querySelector('path').getAttribute('d')),
        [
            'M8 3v6M8 12.5v.5', // exclamation mark
            'M8 13V3M4 7l4-4 4 4', // arrow up
            'M3.5 8h9', // line
            'M8 3v10M4 9l4 4 4-4', // arrow down
        ]
    );
});

test('keyboard: an icon with a tooltip can be focused, inside a link the link is enough', async () => {
    const focusable = async (body, settings) =>
        (await load(body, { ...CONFIG, ...settings })).querySelector('.priority-icon').getAttribute('tabindex');
    const link = '<table class="ticket_info"><tr><th>Priority:</th><td><a href="#"><span>High</span></a></td></tr></table>';

    assert.equal(await focusable(allLevels), '0');
    assert.equal(await focusable(allLevels, { showTooltip: false }), null);
    assert.equal(await focusable(allLevels, { iconStyle: 'badge' }), null);
    assert.equal(await focusable(link), null);
});

const press = (doc, key) => doc.dispatchEvent(new doc.defaultView.KeyboardEvent('keydown', { key }));
const dismissed = (icon) => icon.classList.contains('priority-icon--dismissed');

test('Escape: hides the tooltip of the focused icon until it loses the focus', async () => {
    const doc = await load(allLevels);
    const [icon, other] = levels(doc);

    icon.focus();
    press(doc, 'a');
    assert.equal(dismissed(icon), false);
    press(doc, 'Escape');
    assert.equal(dismissed(icon), true);
    assert.equal(dismissed(other), false);
    icon.blur();
    assert.equal(dismissed(icon), false);
});

test('Escape: hides the tooltip under the pointer until the pointer leaves', async () => {
    const doc = await load(allLevels);
    const [icon, other] = levels(doc);
    // jsdom has no pointer
    icon.matches = (selector) => selector === ':hover';

    press(doc, 'Escape');
    assert.equal(dismissed(icon), true);
    assert.equal(dismissed(other), false);
    icon.dispatchEvent(new doc.defaultView.MouseEvent('mouseout', { bubbles: true }));
    assert.equal(dismissed(icon), false);
});

test('Escape: works for an icon inside a focused link', async () => {
    const doc = await load(
        '<table class="ticket_info"><tr><th>Priority:</th><td><a href="#"><span>High</span></a></td></tr></table>'
    );
    const link = doc.querySelector('a');
    const [icon] = levels(doc);

    link.focus();
    press(doc, 'Escape');
    assert.equal(dismissed(icon), true);
    link.blur();
    assert.equal(dismissed(icon), false);
});

const styled = (iconStyle) => load(allLevels, { ...CONFIG, iconStyle }, `<style>${CSS}</style>`);

/** Style rules of the stylesheet by selector, also those inside media queries. */
const rules = (doc, media = null) => {
    const list = [...doc.styleSheets[0].cssRules];
    const scope = media ? list.filter((r) => r.media?.mediaText === media).flatMap((r) => [...r.cssRules]) : list;
    return scope
        .filter((rule) => rule.selectorText)
        .flatMap((rule) => rule.selectorText.split(',').map((selector) => [selector.trim(), rule.style]));
};
const declared = (doc, selector, property, media) =>
    rules(doc, media)
        .filter(([name]) => name === selector)
        .map(([, style]) => style.getPropertyValue(property))
        .filter(Boolean)
        .pop();

test('stylesheet: the styles differ and use the configured colors', async () => {
    const width = {};
    for (const iconStyle of ['circle', 'dot', 'badge']) {
        const doc = await styled(iconStyle);
        const style = doc.defaultView.getComputedStyle(levels(doc)[1]);
        width[iconStyle] = style.width;
        assert.equal(declared(doc, '.priority-icon', 'background-color'), 'var(--priority-color)');
        assert.equal(declared(doc, '.priority-icon', 'color'), 'var(--priority-text-color)');
    }
    assert.equal(width.badge, 'auto');
    assert.equal(width.dot, '10px');
    assert.notEqual(width.circle, width.dot);
});

test('stylesheet: every dot has its own look', async () => {
    const doc = await styled('dot');
    const looks = levels(doc).map((icon) => {
        const style = doc.defaultView.getComputedStyle(icon);
        return [style.background, style.backgroundImage, style.outline].join('|');
    });
    assert.equal(new Set(looks).size, 4, looks.join('\n'));
});

test('stylesheet: only the emergency icon pulses, not with reduced motion', async () => {
    const doc = await styled('circle');
    const pulse = levels(doc).map((icon) => /priority-pulse/.test(doc.defaultView.getComputedStyle(icon).animation));
    assert.deepEqual(pulse, [true, false, false, false]);
    const reduced = '(prefers-reduced-motion: reduce)';
    assert.equal(declared(doc, '.priority-icon.priority-emergency', 'animation', reduced), 'none');
});

test('stylesheet: the tooltip opens on hover and focus, Escape closes it', async () => {
    const doc = await styled('circle');
    for (const pseudo of ['::before', '::after']) {
        assert.equal(declared(doc, `.priority-icon[data-tooltip]${pseudo}`, 'visibility'), 'hidden');
        for (const state of [
            '.priority-icon[data-tooltip]:hover',
            '.priority-icon[data-tooltip]:focus-visible',
            'a:focus-visible .priority-icon[data-tooltip]',
        ]) {
            assert.equal(declared(doc, state + pseudo, 'visibility'), 'visible', state);
            assert.equal(declared(doc, state + pseudo, 'opacity'), '1', state);
        }
        assert.equal(
            declared(doc, `.priority-icon.priority-icon--dismissed[data-tooltip]${pseudo}`, 'display'),
            'none'
        );
    }
});

test('stylesheet: symbol, tooltip text and focus ring are drawn', async () => {
    const doc = await styled('circle');
    assert.equal(declared(doc, '.priority-icon svg', 'stroke').toLowerCase(), 'currentcolor');
    assert.match(declared(doc, '.priority-icon:focus-visible', 'outline'), /solid/);
    // jsdom does not keep attr()
    assert.match(CSS, /\.priority-icon\[data-tooltip\]::after \{\s*content: attr\(data-tooltip\);/);
});

test('stylesheet: shortened queue columns show the tooltip and shorten the badge', async () => {
    const doc = await styled('badge');
    assert.equal(declared(doc, '.truncate:has(.priority-icon[data-tooltip])', 'overflow'), 'visible');
    const badge = '.truncate .priority-icon.priority-icon--badge';
    assert.deepEqual(
        ['display', 'max-width', 'overflow', 'text-overflow'].map((property) => declared(doc, badge, property)),
        ['inline-block', '100%', 'hidden', 'ellipsis']
    );
});

test('stylesheet: the help cursor belongs to the tooltip', async () => {
    const doc = await styled('circle');
    assert.equal(declared(doc, '.priority-icon', 'cursor'), undefined);
    assert.equal(declared(doc, '.priority-icon[data-tooltip]', 'cursor'), 'help');
});

'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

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
    const doc = await load('');
    doc.getElementById('pjax-container').innerHTML = queue([['Low', 'x', 'Normal']]);
    await settle();
    assert.deepEqual(icons(doc), ['Normal']);
    doc.body.appendChild(doc.createElement('p'));
    await settle();
    assert.deepEqual(icons(doc), ['Normal']);
    assert.equal(doc.querySelectorAll('[data-priority-cell]').length, 1);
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

test('circle: every level has its own symbol', async () => {
    const symbols = levels(await load(allLevels)).map((icon) => icon.querySelector('svg path').getAttribute('d'));
    assert.equal(new Set(symbols).size, 4);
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

test('keyboard: Escape hides the tooltip until the icon is left', async () => {
    const doc = await load(allLevels);
    const { KeyboardEvent, FocusEvent } = doc.defaultView;
    const [icon] = levels(doc);
    const hidden = () => icon.classList.contains('priority-icon--dismissed');

    icon.focus();
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }));
    assert.equal(hidden(), false);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    assert.equal(hidden(), true);
    icon.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    assert.equal(hidden(), false);
});

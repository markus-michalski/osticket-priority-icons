'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const SCRIPT = fs.readFileSync(path.join(__dirname, '../../assets/priority-icons.js'), 'utf8');

const entry = (name, color) => ({ icon: 'minus', color, class: `priority-${name}` });
const CONFIG = {
    priorities: {
        Emergency: entry('emergency', '#dc3545'),
        High: entry('high', '#fd7e14'),
        Normal: entry('normal', '#ffc107'),
        Low: entry('low', '#28a745'),
    },
    priorityColumns: [5],
    priorityLabel: 'Priority',
    debug: false,
};

/** Load the script into a page and wait until it has initialized. */
const load = async (body, config = CONFIG) => {
    const dom = new JSDOM(
        `<!DOCTYPE html><html><head><script>window.PriorityIconsConfig=${JSON.stringify(config)};</script>` +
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
        <tfoot><tr><td colspan="4">Select</td></tr></tfoot>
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
    await settle();
    assert.deepEqual(icons(doc), ['Normal']);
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
